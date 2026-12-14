<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\GenerationStatus;
use App\Events\GenerationUpdatedEvent;
use App\Jobs\ReconcileGenerationJob;
use App\Jobs\SubmitGenerationJob;
use App\Models\ApplicationSetting;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\Generations\MergeProviderGeneration;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../../Fixtures/pixelforge.php';

/**
 * @return array{prompt: string, size: string, quality: string, reference_images: list<string>, submission_uuid: string}
 */
function submissionInput(): array
{
    return [
        'prompt' => str_repeat('a', 400),
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => [
            'https://example.com/first.png',
            'https://example.com/second.png',
        ],
        'submission_uuid' => '7d0bca1e-fc0f-4c0b-a75f-1f0eb4133ad7',
    ];
}

test('repeated submissions return one snapshotted generation and dispatch one job and broadcast after commit', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();
    $input = confirmFundedPixelforgeQuote($user, submissionInput());
    Event::fake([GenerationUpdatedEvent::class]);

    actingAs($user)->post(route('generations.store'), $input)
        ->assertRedirect();

    $generation = Generation::query()->sole();

    expect($generation->uuid)->toBeUuid()
        ->and($generation->submission_uuid)->toBe($input['submission_uuid'])
        ->and($generation->quote_rates)->toBe(pixelforgePricingPayload()['rates'])
        ->and($generation->markup_percentage)->toBe('25.00')
        ->and($generation->minimum_provider_cost)->toBe('0.286225000')
        ->and($generation->minimum_user_charge)->toBe('0.357781250')
        ->and($generation->nominal_provider_cost)->toBe('0.330050000')
        ->and($generation->nominal_user_charge)->toBe('0.412562500')
        ->and($generation->maximum_provider_cost)->toBe('0.373875000')
        ->and($generation->maximum_user_charge)->toBe('0.467343750')
        ->and($generation->backgroundJobs)->toHaveCount(1);
    Queue::assertPushed(SubmitGenerationJob::class, function (SubmitGenerationJob $job) use ($generation): bool {
        return $job->backgroundJobId === $generation->backgroundJobs->sole()->id;
    });

    actingAs($user)->post(route('generations.store'), $input)
        ->assertRedirect(route('generations.show', $generation));

    expect(Generation::query()->count())->toBe(1)
        ->and(BackgroundJob::query()->count())->toBe(1);
    Queue::assertPushed(SubmitGenerationJob::class, 1);
    Event::assertDispatchedTimes(GenerationUpdatedEvent::class, 1);
    Http::assertSentCount(1);
});

test('the submission job sends stable provider identity and records acceptance separately from its own state', function () {
    config()->set('pixelforge.api_key', 'test-key');
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => pixelforgePricingPayload()['rates'],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => null,
            'completed_at' => null,
        ], 202),
    ]);
    Queue::fake([SubmitGenerationJob::class, ReconcileGenerationJob::class]);
    $user = User::factory()->create();

    actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, submissionInput()));
    $generation = Generation::query()->sole();
    $backgroundJob = $generation->backgroundJobs()->sole();
    (new SubmitGenerationJob($backgroundJob->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    $generation->refresh();
    $backgroundJob->refresh();
    expect($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->locked_rates)->toBe(pixelforgePricingPayload()['rates'])
        ->and($generation->provider_created_at?->toIso8601ZuluString())->toBe('2026-11-04T14:03:11Z')
        ->and($generation->accepted_at)->not->toBeNull()
        ->and($backgroundJob->status)->toBe(BackgroundJobStatus::Completed)
        ->and($backgroundJob->attempts)->toBe(1)
        ->and($backgroundJob->started_at)->not->toBeNull()
        ->and($backgroundJob->finished_at)->not->toBeNull();
    Http::assertSent(function (Request $request) use ($generation): bool {
        return $request->url() === 'https://pixelforge.promptedit.dev/v1/generations'
            && $request->method() === 'POST'
            && $request->header('Authorization')[0] === 'Bearer test-key'
            && $request->header('Idempotency-Key')[0] === $generation->submission_uuid
            && $request['metadata']['pixelsmith_generation_uuid'] === $generation->uuid;
    });
});

test('an older idempotent replay cannot regress a terminal generation recorded by an early webhook', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => pixelforgePricingPayload()['rates'],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => null,
            'completed_at' => null,
        ], 202, ['Idempotent-Replayed' => 'true']),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();

    actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, submissionInput()));
    $generation = Generation::query()->sole();
    $generation->update([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Succeeded,
        'locked_rates' => pixelforgePricingPayload()['rates'],
        'image_url' => 'https://pixelforge.example/signed-result.png',
        'usage' => [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ],
        'actual_provider_cost' => '0.305510000',
        'actual_user_charge' => '0.381887500',
        'provider_completed_at' => '2026-11-04T14:03:29Z',
        'completed_at' => '2026-11-04T14:03:29Z',
    ]);
    $backgroundJob = $generation->backgroundJobs()->sole();

    (new SubmitGenerationJob($backgroundJob->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->image_url)->toBe('https://pixelforge.example/signed-result.png')
        ->and($generation->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->actual_user_charge)->toBe('0.381887500')
        ->and($generation->provider_completed_at?->toIso8601ZuluString())->toBe('2026-11-04T14:03:29Z')
        ->and($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Completed);
    Http::assertSent(function (Request $request) use ($generation): bool {
        return $request->url() === 'https://pixelforge.promptedit.dev/v1/generations'
            && $request->header('Idempotency-Key')[0] === $generation->submission_uuid;
    });
});

test('a terminal idempotent replay stores its result and exact charges', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            'object' => 'generation',
            'status' => 'succeeded',
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => 'https://pixelforge.example/signed-result.png',
            'image_url_expires_at' => '2026-11-05T14:03:29Z',
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'rates' => pixelforgePricingPayload()['rates'],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => '2026-11-04T14:03:13Z',
            'completed_at' => '2026-11-04T14:03:29Z',
        ], 202, ['Idempotent-Replayed' => 'true']),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();

    actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, submissionInput()));
    $generation = Generation::query()->sole();
    $backgroundJob = $generation->backgroundJobs()->sole();
    (new SubmitGenerationJob($backgroundJob->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->image_url)->toBe('https://pixelforge.example/signed-result.png')
        ->and($generation->image_url_expires_at?->toIso8601ZuluString())->toBe('2026-11-05T14:03:29Z')
        ->and($generation->usage['total_tokens'])->toBe(10411)
        ->and($generation->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->actual_user_charge)->toBe('0.381887500')
        ->and($generation->provider_started_at?->toIso8601ZuluString())->toBe('2026-11-04T14:03:13Z')
        ->and($generation->completed_at)->not->toBeNull();
});

test('provider work remains undispatched until the outer transaction commits', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();

    $input = confirmFundedPixelforgeQuote($user, submissionInput());
    DB::beginTransaction();
    actingAs($user)->post(route('generations.store'), $input)->assertRedirect();
    Queue::assertNothingPushed();
    DB::commit();

    Queue::assertPushed(SubmitGenerationJob::class, 1);
});

test('a pricing failure does not create or dispatch an unquoted generation', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response([], 503),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $input = submissionInput();

    actingAs($user)->postJson(route('generations.quote'), $input)->assertServiceUnavailable();
    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), $input)
        ->assertSessionHasErrors('quote_token');

    expect(Generation::query()->count())->toBe(0)
        ->and(BackgroundJob::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('submission requires the server issued quote confirmation', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();

    actingAs($user)->post(route('generations.store'), submissionInput())
        ->assertSessionHasErrors('quote_token');

    expect(Generation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('submission rejects expired mismatched and foreign quote confirmations', function (string $case) {
    $this->freezeTime();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $input = submissionInput();
    $quote = actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();

    if ($case === 'expired') {
        $this->travel(601)->seconds();
    }

    if ($case === 'mismatched') {
        $input['prompt'] = 'A different prompt';
    }

    $input['quote_token'] = $case === 'foreign'
        ? actingAs(User::factory()->create())->postJson(route('generations.quote'), submissionInput())->json('quote_token')
        : $quote->json('quote_token');

    actingAs($user)->post(route('generations.store'), $input)
        ->assertSessionHasErrors('quote_token');

    expect(Generation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['expired', 'mismatched', 'foreign']);

test('submission snapshots the confirmed quote even when current pricing changes', function () {
    $changedPricing = pixelforgePricingPayload();
    $changedPricing['rates']['output_tokens'] = '400.00';
    Http::fakeSequence('https://pixelforge.promptedit.dev/v1/pricing')
        ->push(pixelforgePricingPayload())
        ->push($changedPricing);
    Queue::fake([SubmitGenerationJob::class]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();
    $input = confirmFundedPixelforgeQuote($user, submissionInput());
    ApplicationSetting::current()->update(['markup_percentage' => '90']);
    Cache::forget('pixelforge:public-pricing');

    actingAs($user)->post(route('generations.store'), $input)->assertRedirect();

    $generation = Generation::query()->sole();
    expect($generation->quote_rates)->toBe(pixelforgePricingPayload()['rates'])
        ->and($generation->markup_percentage)->toBe('25.00')
        ->and($generation->nominal_provider_cost)->toBe('0.330050000')
        ->and($generation->nominal_user_charge)->toBe('0.412562500');
    Http::assertSentCount(1);
});

test('guests cannot submit generations', function () {
    Queue::fake([SubmitGenerationJob::class]);

    $this->post(route('generations.store'), submissionInput())
        ->assertRedirect(route('login'));

    expect(Generation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('submission requires a valid idempotency UUID', function (?string $uuid) {
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $input = submissionInput();

    if ($uuid === null) {
        unset($input['submission_uuid']);
    } else {
        $input['submission_uuid'] = $uuid;
    }

    actingAs($user)->post(route('generations.store'), $input)
        ->assertSessionHasErrors('submission_uuid');

    expect(Generation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'missing' => [null],
    'not a UUID' => ['not-a-uuid'],
]);

test('submission identity is constrained per user at the database boundary', function () {
    $uuid = 'f1e47491-2ba5-4c10-a46b-f49fa044be06';
    $user = User::factory()->create();
    Generation::factory()->for($user)->create(['submission_uuid' => $uuid]);
    Generation::factory()->create(['submission_uuid' => $uuid]);

    expect(Generation::query()->where('submission_uuid', $uuid)->count())->toBe(2);

    expect(fn () => Generation::factory()->for($user)->create(['submission_uuid' => $uuid]))
        ->toThrow(QueryException::class);
});
