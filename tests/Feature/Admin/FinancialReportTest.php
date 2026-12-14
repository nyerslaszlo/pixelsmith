<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int} */
function financialReportUsage(): array
{
    return [
        'input_text_tokens' => 10,
        'input_image_tokens' => 20,
        'output_tokens' => 30,
        'reasoning_tokens' => 40,
        'total_tokens' => 100,
    ];
}

function createFinancialReportGeneration(User $user, string $completedAt, string $spend, string $cost): Generation
{
    return Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_completed_at' => $completedAt,
        'completed_at' => $completedAt,
        'actual_user_charge' => $spend,
        'actual_provider_cost' => $cost,
        'usage' => financialReportUsage(),
    ]);
}

/** @param list<array<string, mixed>> $data
 * @param  array<string, mixed>  $total
 * @return array<string, mixed>
 */
function financialUsagePayload(string $startDate, string $endDate, array $data, array $total): array
{
    return [
        'object' => 'usage',
        'start_date' => $startDate,
        'end_date' => $endDate,
        'data' => $data,
        'total' => $total,
    ];
}

test('guests and normal users cannot access the financial report', function () {
    $user = User::factory()->create();

    $this->get(route('admin.financial-report.index'))->assertRedirect(route('login'));

    actingAs($user)
        ->get(route('admin.financial-report.index'))
        ->assertForbidden();
});

test('the report defaults to thirty inclusive UTC days and keeps local figures visible when usage fails', function () {
    $this->travelTo('2026-12-14 12:00:00 UTC');
    config()->set('pixelforge.api_key', 'usage-test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(['error' => ['code' => 'internal_error']], 503),
    ]);
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->get(route('admin.financial-report.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/FinancialReport')
            ->where('filters.start_date', '2026-11-15')
            ->where('filters.end_date', '2026-12-14')
            ->where('filters.user_id', null)
            ->where('usage.available', false)
            ->where('usage.warning', 'Pixelforge usage is unavailable, so reconciliation could not be refreshed. Local financial figures are unchanged.')
            ->where('usage.environment', 'testing')
            ->where('totals.generation_count', 0)
            ->where('totals.credit_spend', '0.000000000')
            ->where('totals.provider_cost', '0.000000000')
            ->where('totals.profit', '0.000000000')
            ->count('daily', 30)
            ->where('daily.0.date', '2026-11-15')
            ->where('daily.0.reconciliation.status', 'unavailable')
        );

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://pixelforge.promptedit.dev/v1/usage?start_date=2026-11-15&end_date=2026-12-14'
        && $request->hasHeader('Authorization', 'Bearer usage-test-key'));
});

test('the report calculates worked multi-user multi-day totals and reconciles exact provider figures', function () {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $admin = User::factory()->admin()->create();
    $alice = User::factory()->create(['name' => 'Alice']);
    $bob = User::factory()->create(['name' => 'Bob']);
    createFinancialReportGeneration($alice, '2026-11-01T23:59:59Z', '0.100000001', '0.060000000');
    createFinancialReportGeneration($alice, '2026-11-01T12:00:00Z', '0.200000002', '0.080000001');
    createFinancialReportGeneration($bob, '2026-11-01T08:00:00Z', '0.010000000', '0.020000000');
    createFinancialReportGeneration($alice, '2026-11-02T00:00:00Z', '0.500000000', '0.250000000');
    Generation::factory()->for($alice)->create([
        'status' => GenerationStatus::Failed,
        'provider_completed_at' => '2026-11-02T10:00:00Z',
        'completed_at' => '2026-11-02T10:00:00Z',
        'actual_user_charge' => '0.000000000',
        'actual_provider_cost' => '0.000000000',
    ]);
    createFinancialReportGeneration($alice, '2026-10-31T23:59:59Z', '9.000000000', '9.000000000');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(financialUsagePayload(
            '2026-11-01',
            '2026-11-03',
            [
                [
                    'date' => '2026-11-01',
                    'generations' => 3,
                    'input_text_tokens' => 30,
                    'input_image_tokens' => 60,
                    'output_tokens' => 90,
                    'reasoning_tokens' => 120,
                    'cost_usd' => '0.160000001',
                ],
                [
                    'date' => '2026-11-02',
                    'generations' => 1,
                    'input_text_tokens' => 10,
                    'input_image_tokens' => 20,
                    'output_tokens' => 30,
                    'reasoning_tokens' => 40,
                    'cost_usd' => '0.250000000',
                ],
                [
                    'date' => '2026-11-03',
                    'generations' => 0,
                    'input_text_tokens' => 0,
                    'input_image_tokens' => 0,
                    'output_tokens' => 0,
                    'reasoning_tokens' => 0,
                    'cost_usd' => '0.000000000',
                ],
            ],
            [
                'generations' => 4,
                'input_text_tokens' => 40,
                'input_image_tokens' => 80,
                'output_tokens' => 120,
                'reasoning_tokens' => 160,
                'cost_usd' => '0.410000001',
            ],
        )),
    ]);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-03',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.available', true)
            ->where('usage.warning', null)
            ->count('rows', 3)
            ->where('rows.0.date', '2026-11-01')
            ->where('rows.0.user.name', 'Alice')
            ->where('rows.0.generation_count', 2)
            ->where('rows.0.credit_spend', '0.300000003')
            ->where('rows.0.provider_cost', '0.140000001')
            ->where('rows.0.profit', '0.160000002')
            ->where('rows.1.user.name', 'Bob')
            ->where('rows.1.profit', '-0.010000000')
            ->where('rows.2.date', '2026-11-02')
            ->where('rows.2.generation_count', 1)
            ->where('totals.generation_count', 4)
            ->where('totals.credit_spend', '0.810000003')
            ->where('totals.provider_cost', '0.410000001')
            ->where('totals.profit', '0.400000002')
            ->count('daily', 3)
            ->where('daily.0.generation_count', 3)
            ->where('daily.0.credit_spend', '0.310000003')
            ->where('daily.0.provider_cost', '0.160000001')
            ->where('daily.0.profit', '0.150000002')
            ->where('daily.0.tokens.input_text_tokens', 30)
            ->where('daily.0.reconciliation.status', 'match')
            ->where('daily.0.reconciliation.provider_cost_difference', '0.000000000')
            ->where('daily.2.generation_count', 0)
            ->where('daily.2.provider.generations', 0)
            ->where('daily.2.reconciliation.status', 'match')
            ->where('reconciliation.status', 'match')
            ->where('reconciliation.local.credit_spend', '0.810000003')
            ->where('reconciliation.provider_total.cost_usd', '0.410000001')
            ->where('reconciliation.provider_daily_total.cost_usd', '0.410000001')
            ->where('reconciliation.provider_total_difference.provider_cost', '0.000000000')
        );
});

test('current-key reconciliation excludes rotated key other environment and legacy records without discarding local totals', function () {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    createFinancialReportGeneration($owner, '2026-11-01T12:00:00Z', '0.100000000', '0.050000000');
    createFinancialReportGeneration($owner, '2026-11-01T12:01:00Z', '0.200000000', '0.100000000')
        ->update(['provider_fingerprint' => hash('sha256', "https://pixelforge.promptedit.dev/v1\nrotated-usage-key")]);
    createFinancialReportGeneration($owner, '2026-11-01T12:02:00Z', '0.300000000', '0.150000000')
        ->update(['provider_fingerprint' => hash('sha256', "https://other.pixelforge.test/v1\nusage-test-key")]);
    createFinancialReportGeneration($owner, '2026-11-01T12:03:00Z', '0.400000000', '0.200000000')
        ->update(['provider_fingerprint' => null]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(financialUsagePayload(
            '2026-11-01',
            '2026-11-01',
            [[
                'date' => '2026-11-01',
                'generations' => 1,
                'input_text_tokens' => 10,
                'input_image_tokens' => 20,
                'output_tokens' => 30,
                'reasoning_tokens' => 40,
                'cost_usd' => '0.050000000',
            ]],
            [
                'generations' => 1,
                'input_text_tokens' => 10,
                'input_image_tokens' => 20,
                'output_tokens' => 30,
                'reasoning_tokens' => 40,
                'cost_usd' => '0.050000000',
            ],
        )),
    ]);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('attribution.fingerprint', hash('sha256', "https://pixelforge.promptedit.dev/v1\nusage-test-key"))
            ->where('attribution.included_generation_count', 1)
            ->where('attribution.excluded_generation_count', 3)
            ->where('attribution.different_fingerprint_count', 2)
            ->where('attribution.legacy_generation_count', 1)
            ->where('totals.generation_count', 4)
            ->where('totals.credit_spend', '1.000000000')
            ->where('totals.provider_cost', '0.500000000')
            ->where('daily.0.generation_count', 1)
            ->where('daily.0.credit_spend', '0.100000000')
            ->where('daily.0.provider_cost', '0.050000000')
            ->where('daily.0.discrepancy_count', 3)
            ->where('daily.0.reconciliation.status', 'match')
            ->where('reconciliation.local.generation_count', 1)
            ->where('reconciliation.local.credit_spend', '0.100000000')
            ->where('reconciliation.status', 'match')
            ->count('discrepancies', 3)
            ->where('discrepancies.0.type', 'provider_fingerprint_mismatch')
            ->where('discrepancies.1.type', 'provider_fingerprint_mismatch')
            ->where('discrepancies.2.type', 'missing_provider_fingerprint')
        );
});

test('user filtering limits per-user figures without filtering daily provider reconciliation', function () {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $admin = User::factory()->admin()->create();
    $alice = User::factory()->create(['name' => 'Alice']);
    $bob = User::factory()->create(['name' => 'Bob']);
    createFinancialReportGeneration($alice, '2026-11-01T12:00:00Z', '0.100000000', '0.050000000');
    createFinancialReportGeneration($bob, '2026-11-01T13:00:00Z', '0.200000000', '0.100000000');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(financialUsagePayload(
            '2026-11-01',
            '2026-11-01',
            [[
                'date' => '2026-11-01',
                'generations' => 2,
                'input_text_tokens' => 20,
                'input_image_tokens' => 40,
                'output_tokens' => 60,
                'reasoning_tokens' => 80,
                'cost_usd' => '0.150000000',
            ]],
            [
                'generations' => 2,
                'input_text_tokens' => 20,
                'input_image_tokens' => 40,
                'output_tokens' => 60,
                'reasoning_tokens' => 80,
                'cost_usd' => '0.150000000',
            ],
        )),
    ]);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
            'user_id' => $alice->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.user_id', $alice->id)
            ->count('rows', 1)
            ->where('rows.0.user.id', $alice->id)
            ->where('totals.generation_count', 1)
            ->where('totals.credit_spend', '0.100000000')
            ->where('totals.provider_cost', '0.050000000')
            ->where('daily.0.generation_count', 2)
            ->where('daily.0.provider_cost', '0.150000000')
            ->where('daily.0.reconciliation.status', 'match')
            ->where('reconciliation.local.generation_count', 2)
            ->where('reconciliation.status', 'match')
            ->count('users', 3)
        );
});

test('the report rejects invalid date ranges and user filters before contacting Pixelforge', function (array $query, string $field, string $message) {
    Http::preventStrayRequests();
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->from(route('admin.financial-report.index'))
        ->get(route('admin.financial-report.index', $query))
        ->assertRedirect(route('admin.financial-report.index'))
        ->assertSessionHasErrors([
            $field => $message,
        ]);
})->with([
    'invalid start date' => [
        ['start_date' => '01/01/2026', 'end_date' => '2026-01-02'],
        'start_date',
        'The start date field must match the format Y-m-d.',
    ],
    'reversed range' => [
        ['start_date' => '2026-01-03', 'end_date' => '2026-01-02'],
        'end_date',
        'The end date field must be a date after or equal to start date.',
    ],
    'ninety-three days' => [
        ['start_date' => '2026-01-01', 'end_date' => '2026-04-03'],
        'end_date',
        'The selected date range cannot exceed 92 inclusive UTC days.',
    ],
    'invalid user' => [
        ['user_id' => 'not-an-id'],
        'user_id',
        'The user id field must be an integer.',
    ],
    'unknown user' => [
        ['user_id' => 999999],
        'user_id',
        'The selected user id is invalid.',
    ],
]);

test('completion discrepancies are explicit and historical Generations remain in financial totals', function () {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    createFinancialReportGeneration($owner, '2026-11-01T01:00:00Z', '0.100000000', '0.050000000')
        ->update(['created_at' => '2020-01-01T00:00:00Z']);
    Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_completed_at' => '2026-11-01T02:00:00Z',
        'completed_at' => '2026-11-02T02:00:00Z',
        'actual_user_charge' => '0.120000000',
        'actual_provider_cost' => '0.060000000',
        'usage' => financialReportUsage(),
    ]);
    Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_completed_at' => null,
        'completed_at' => '2026-11-01T03:00:00Z',
        'actual_user_charge' => '0.140000000',
        'actual_provider_cost' => '0.070000000',
        'usage' => financialReportUsage(),
    ]);
    Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_completed_at' => '2026-11-01T04:00:00Z',
        'completed_at' => '2026-11-01T04:00:00Z',
        'actual_user_charge' => '0.160000000',
        'actual_provider_cost' => '0.080000000',
        'usage' => null,
    ]);
    Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_completed_at' => '2026-11-01T05:00:00Z',
        'completed_at' => '2026-11-01T05:00:00Z',
        'actual_user_charge' => null,
        'actual_provider_cost' => null,
        'usage' => null,
    ]);
    Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Succeeded,
        'provider_completed_at' => null,
        'completed_at' => null,
        'actual_user_charge' => '1.000000000',
        'actual_provider_cost' => '0.500000000',
        'usage' => financialReportUsage(),
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(financialUsagePayload(
            '2026-11-01',
            '2026-11-01',
            [[
                'date' => '2026-11-01',
                'generations' => 4,
                'input_text_tokens' => 40,
                'input_image_tokens' => 80,
                'output_tokens' => 120,
                'reasoning_tokens' => 160,
                'cost_usd' => '0.260000000',
            ]],
            [
                'generations' => 4,
                'input_text_tokens' => 40,
                'input_image_tokens' => 80,
                'output_tokens' => 120,
                'reasoning_tokens' => 160,
                'cost_usd' => '0.260000000',
            ],
        )),
    ]);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('totals.generation_count', 4)
            ->where('totals.credit_spend', '0.520000000')
            ->where('totals.provider_cost', '0.260000000')
            ->where('daily.0.discrepancy_count', 4)
            ->where('daily.0.tokens_complete', false)
            ->where('daily.0.reconciliation.status', 'match')
            ->where('daily.0.reconciliation.tokens_status', 'incomplete')
            ->where('daily.0.reconciliation.token_differences.input_text_tokens', -10)
            ->count('discrepancies', 5)
            ->where('discrepancies.0.type', 'conflicting_completion_timestamps')
            ->where('discrepancies.0.date', '2026-11-01')
            ->where('discrepancies.1.type', 'legacy_completion_fallback')
            ->where('discrepancies.2.type', 'missing_usage')
            ->where('discrepancies.3.type', 'missing_actual_charges')
            ->where('discrepancies.4.type', 'missing_completion_timestamp')
            ->where('discrepancies.4.date', null)
        );
});

test('completion timestamp differences only conflict across UTC billing days', function (string $localCompletedAt, int $discrepancyCount) {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $admin = User::factory()->admin()->create();
    createFinancialReportGeneration($admin, '2026-11-01T23:59:59Z', '0.100000000', '0.050000000')
        ->update(['completed_at' => $localCompletedAt]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(financialUsagePayload(
            '2026-11-01',
            '2026-11-01',
            [[
                'date' => '2026-11-01',
                'generations' => 1,
                'input_text_tokens' => 10,
                'input_image_tokens' => 20,
                'output_tokens' => 30,
                'reasoning_tokens' => 40,
                'cost_usd' => '0.050000000',
            ]],
            [
                'generations' => 1,
                'input_text_tokens' => 10,
                'input_image_tokens' => 20,
                'output_tokens' => 30,
                'reasoning_tokens' => 40,
                'cost_usd' => '0.050000000',
            ],
        )),
    ]);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('daily.0.discrepancy_count', $discrepancyCount)
            ->count('discrepancies', $discrepancyCount)
            ->where('reconciliation.status', 'match')
        );
})->with([
    'ordinary same-day processing delay' => ['2026-11-01T23:59:58Z', 0],
    'different UTC billing day' => ['2026-11-02T00:00:00Z', 1],
]);

test('daily and selected-range mismatches retain exact signed differences', function () {
    config()->set('pixelforge.api_key', 'usage-test-key');
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    createFinancialReportGeneration($owner, '2026-11-01T12:00:00Z', '0.100000000', '0.050000000');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response(financialUsagePayload(
            '2026-11-01',
            '2026-11-01',
            [[
                'date' => '2026-11-01',
                'generations' => 2,
                'input_text_tokens' => 20,
                'input_image_tokens' => 40,
                'output_tokens' => 60,
                'reasoning_tokens' => 80,
                'cost_usd' => '0.055000001',
            ]],
            [
                'generations' => 2,
                'input_text_tokens' => 20,
                'input_image_tokens' => 40,
                'output_tokens' => 60,
                'reasoning_tokens' => 80,
                'cost_usd' => '0.055000001',
            ],
        )),
    ]);

    actingAs($admin)
        ->get(route('admin.financial-report.index', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('totals.credit_spend', '0.100000000')
            ->where('daily.0.reconciliation.status', 'mismatch')
            ->where('daily.0.reconciliation.generation_count_difference', -1)
            ->where('daily.0.reconciliation.provider_cost_difference', '-0.005000001')
            ->where('daily.0.reconciliation.token_differences.input_text_tokens', -10)
            ->where('reconciliation.status', 'mismatch')
            ->where('reconciliation.provider_total_difference.generation_count', -1)
            ->where('reconciliation.provider_total_difference.provider_cost', '-0.005000001')
            ->where('reconciliation.provider_daily_difference.provider_cost', '-0.005000001')
        );
});
