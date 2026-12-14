<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array<string, mixed> */
function validFinancialUsageReport(): array
{
    $day = [
        'generations' => 1,
        'input_text_tokens' => 10,
        'input_image_tokens' => 20,
        'output_tokens' => 30,
        'reasoning_tokens' => 40,
        'cost_usd' => '0.100000000',
    ];

    return [
        'object' => 'usage',
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-01',
        'data' => [['date' => '2026-11-01', ...$day]],
        'total' => $day,
    ];
}

function createLocalUsageReportGeneration(User $user): void
{
    Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_completed_at' => '2026-11-01T12:00:00Z',
        'completed_at' => '2026-11-01T12:00:00Z',
        'actual_user_charge' => '0.123456789',
        'actual_provider_cost' => '0.100000000',
        'usage' => [
            'input_text_tokens' => 10,
            'input_image_tokens' => 20,
            'output_tokens' => 30,
            'reasoning_tokens' => 40,
            'total_tokens' => 100,
        ],
    ]);
}

test('usage provider failures preserve local figures and show only a sanitized warning', function (int $status, array|string|null $body) {
    config()->set('pixelforge.api_key', 'usage-test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => $status === 0
            ? Http::failedConnection()
            : Http::response($body, $status),
    ]);
    $admin = User::factory()->admin()->create();
    createLocalUsageReportGeneration($admin);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.available', false)
            ->where('usage.warning', 'Pixelforge usage is unavailable, so reconciliation could not be refreshed. Local financial figures are unchanged.')
            ->where('totals.credit_spend', '0.123456789')
            ->where('totals.provider_cost', '0.100000000')
            ->where('daily.0.provider', null)
            ->where('reconciliation.status', 'unavailable')
        );
})->with([
    'authentication failure' => [401, ['error' => ['code' => 'invalid_api_key', 'message' => 'Secret provider detail']]],
    'validation failure' => [422, ['error' => ['code' => 'validation_failed', 'message' => 'Provider validation detail']]],
    'date range failure' => [422, ['error' => ['code' => 'date_range_too_long']]],
    'provider rate limit' => [429, ['error' => ['code' => 'rate_limit_exceeded']]],
    'overloaded provider' => [503, ['error' => ['code' => 'overloaded']]],
    'connection timeout' => [0, null],
    'malformed JSON' => [200, '{not-json'],
]);

test('malformed usage contracts make reconciliation unavailable without replacing local totals', function (string $path, mixed $value) {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $payload = validFinancialUsageReport();
    data_set($payload, $path, $value);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response($payload),
    ]);
    $admin = User::factory()->admin()->create();
    createLocalUsageReportGeneration($admin);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.available', false)
            ->where('totals.credit_spend', '0.123456789')
            ->where('totals.provider_cost', '0.100000000')
            ->where('daily.0.provider', null)
            ->where('reconciliation.status', 'unavailable')
        );
})->with([
    'wrong object' => ['object', 'generation'],
    'echoed start differs' => ['start_date', '2026-10-31'],
    'echoed end differs' => ['end_date', '2026-11-02'],
    'missing zero or billing day' => ['data', []],
    'unexpected daily date' => ['data.0.date', '2026-11-02'],
    'negative Generation count' => ['data.0.generations', -1],
    'negative token count' => ['data.0.input_text_tokens', -1],
    'eight decimal cost' => ['data.0.cost_usd', '0.10000000'],
    'float cost' => ['data.0.cost_usd', 0.1],
    'exponential cost' => ['data.0.cost_usd', '1e-1'],
    'provider total cost disagrees with daily sum' => ['total.cost_usd', '0.100000001'],
    'provider total count disagrees with daily sum' => ['total.generations', 2],
    'provider total tokens disagree with daily sum' => ['total.output_tokens', 31],
]);

test('usage responses are briefly cached by environment fingerprint and inclusive date range without exposing credentials', function () {
    config()->set('pixelforge.api_key', 'first-test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(validFinancialUsageReport()),
    ]);
    $admin = User::factory()->admin()->create();
    $query = ['start_date' => '2026-11-01', 'end_date' => '2026-11-01'];

    actingAs($admin)->get(route('admin.financial-report.index', $query))->assertOk();
    actingAs($admin)->get(route('admin.financial-report.index', $query))->assertOk();

    Http::assertSentCount(1);
    expect(RateLimiter::attempts('pixelforge:authenticated'))->toBe(1);

    config()->set('app.env', 'another-environment');
    actingAs($admin)->get(route('admin.financial-report.index', $query))->assertOk();
    config()->set('pixelforge.api_key', 'rotated-test-key');
    actingAs($admin)->get(route('admin.financial-report.index', $query))->assertOk();

    Http::assertSentCount(2);
    expect(RateLimiter::attempts('pixelforge:authenticated'))->toBe(2);
    expect(Cache::has('pixelforge:usage:'.hash('sha256', "https://pixelforge.promptedit.dev/v1\nrotated-test-key").':2026-11-01:2026-11-01'))->toBeTrue();
});

test('the inclusive ninety-two day provider boundary is accepted', function () {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $days = [];
    $date = CarbonImmutable::parse('2026-01-01');
    $endDate = CarbonImmutable::parse('2026-04-02');

    while ($date->lessThanOrEqualTo($endDate)) {
        $days[] = [
            'date' => $date->toDateString(),
            'generations' => 0,
            'input_text_tokens' => 0,
            'input_image_tokens' => 0,
            'output_tokens' => 0,
            'reasoning_tokens' => 0,
            'cost_usd' => '0.000000000',
        ];
        $date = $date->addDay();
    }

    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response([
            'object' => 'usage',
            'start_date' => '2026-01-01',
            'end_date' => '2026-04-02',
            'data' => $days,
            'total' => [
                'generations' => 0,
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'cost_usd' => '0.000000000',
            ],
        ]),
    ]);
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-01-01',
            'end_date' => '2026-04-02',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.available', true)
            ->count('daily', 92)
            ->where('daily.0.date', '2026-01-01')
            ->where('daily.91.date', '2026-04-02')
        );
});
