<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationJob;
use App\Models\ApplicationSetting;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../../Fixtures/pixelforge.php';

test('an owned confirmed provider failure is retryable from the dashboard with its original inputs', function () {
    Http::preventStrayRequests();
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'prompt' => 'A fox beside a moonlit lake',
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/fox.png'],
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'internal_error',
        'actual_provider_cost' => '0.000000000',
        'actual_user_charge' => '0.000000000',
        'completed_at' => now(),
    ]);
    BackgroundJob::factory()->for($generation)->for($user)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => 'internal_error',
    ]);

    actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.can_retry', true)
            ->where('generations.data.0.uuid', $generation->uuid)
            ->where('generations.data.0.prompt', 'A fox beside a moonlit lake')
            ->where('generations.data.0.size', '1536x1024')
            ->where('generations.data.0.quality', 'high')
            ->where('generations.data.0.reference_images', ['https://example.com/fox.png'])
        );

    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('the dashboard disables retry for nonterminal ambiguous and non-retryable failure states', function (GenerationStatus $status, bool $stalled, ?string $failureCode) {
    Http::preventStrayRequests();
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'status' => $status,
        'stalled' => $stalled,
        'provider_error_code' => $failureCode,
    ]);
    BackgroundJob::factory()->for($generation)->for($user)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => $failureCode,
    ]);

    actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.can_retry', false)
        );

    Http::assertNothingSent();
})->with([
    'queued' => [GenerationStatus::Queued, false, null],
    'processing' => [GenerationStatus::Processing, false, null],
    'stalled' => [GenerationStatus::Processing, true, null],
    'succeeded' => [GenerationStatus::Succeeded, false, null],
    'ambiguous network outcome' => [GenerationStatus::Failed, false, 'network_outcome_unknown'],
    'unexpected submission outcome' => [GenerationStatus::Failed, false, 'unexpected_submission_error'],
    'invalid request' => [GenerationStatus::Failed, false, 'validation_failed'],
    'content policy' => [GenerationStatus::Failed, false, 'content_policy_violation'],
    'authentication' => [GenerationStatus::Failed, false, 'invalid_api_key'],
    'idempotency conflict' => [GenerationStatus::Failed, false, 'idempotency_key_reused'],
]);

test('daily quota and exhausted transient failures can be retried later', function (string $failureCode) {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => $failureCode,
    ]);
    BackgroundJob::factory()->for($generation)->for($user)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => $failureCode,
    ]);

    actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.can_retry', true)
        );
})->with([
    'daily quota' => ['daily_limit_exceeded'],
    'request rate' => ['rate_limit_exceeded'],
    'concurrency' => ['concurrency_limit_exceeded'],
    'overload' => ['overloaded'],
    'provider response' => ['unexpected_provider_response'],
]);

test('only the owner can retry including when an administrator views another user generation', function () {
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    $generation = Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'generation_failed',
    ]);

    actingAs($owner)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('generations.data.0.can_retry', true)
        );

    $admin = User::factory()->admin()->create();
    actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->count('generations.data', 0));

    $ownGeneration = Generation::factory()->for($admin)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'generation_failed',
    ]);

    actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('generations.data.0.uuid', $ownGeneration->uuid)
            ->where('generations.data.0.can_retry', true)
        );

    Http::assertNothingSent();
});

/** @return array{object: string, currency: string, unit: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, tokens: array{characters_per_text_token: int, text_token_variance: float, per_reference_image: int, output: array{low: array{'1024x1024': int, '1536x1024': int, '1024x1536': int}, medium: array{'1024x1024': int, '1536x1024': int, '1024x1536': int}, high: array{'1024x1024': int, '1536x1024': int, '1024x1536': int}}, reasoning: array{low: array{min: int, max: int}, medium: array{min: int, max: int}, high: array{min: int, max: int}}}} */
function retryPricingPayload(): array
{
    return [
        ...pixelforgePricingPayload(),
        'rates' => [
            'input_text_tokens' => '6.00',
            'input_image_tokens' => '11.00',
            'output_tokens' => '41.00',
            'reasoning_tokens' => '13.50',
        ],
    ];
}

test('confirmation creates a freshly quoted linked generation and preserves the failed original', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(retryPricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    ApplicationSetting::current()->update(['markup_percentage' => '40']);
    $user = User::factory()->create();
    $original = Generation::factory()->for($user)->create([
        'prompt' => str_repeat('a', 400),
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/first.png', 'https://example.com/second.png'],
        'submission_uuid' => '00000000-0000-4000-8000-000000000001',
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'internal_error',
        'actual_provider_cost' => '0.000000000',
        'actual_user_charge' => '0.000000000',
        'completed_at' => now(),
    ]);
    BackgroundJob::factory()->for($original)->for($user)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => 'internal_error',
        'failure_message' => 'Original sanitized failure',
    ]);
    $event = WebhookEvent::factory()->for($original)->create([
        'provider_event_id' => 'evt_original_failure',
        'type' => 'generation.failed',
        'payload' => ['data' => ['object' => ['status' => 'failed']]],
    ]);
    $originalBefore = $original->fresh()->toArray();
    $eventBefore = $event->fresh()->toArray();
    $confirmation = confirmFundedPixelforgeQuote($user, [
        'prompt' => $original->prompt,
        'size' => $original->size->value,
        'quality' => $original->quality->value,
        'reference_images' => $original->reference_images,
        'submission_uuid' => '00000000-0000-4000-8000-000000000002',
    ]);
    $freshConfirmation = confirmFundedPixelforgeQuote($user, $confirmation);

    expect($freshConfirmation['quote_token'])->not->toBe($confirmation['quote_token']);

    actingAs($user)->post(route('generations.retry.store', $original), $freshConfirmation)
        ->assertRedirect(route('dashboard'));

    $retry = Generation::query()->where('id', '!=', $original->id)->sole();
    expect($retry->user_id)->toBe($user->id)
        ->and($retry->retry_of_generation_id)->toBe($original->id)
        ->and($retry->submission_uuid)->toBe('00000000-0000-4000-8000-000000000002')
        ->and($retry->submission_uuid)->not->toBe($original->submission_uuid)
        ->and($retry->quote_rates)->toBe(retryPricingPayload()['rates'])
        ->and($retry->markup_percentage)->toBe('40.00')
        ->and($retry->nominal_provider_cost)->toBe('0.342630000')
        ->and($retry->nominal_user_charge)->toBe('0.479682000')
        ->and($retry->backgroundJobs)->toHaveCount(1)
        ->and($original->fresh()->toArray())->toEqual($originalBefore)
        ->and($event->fresh()->toArray())->toEqual($eventBefore)
        ->and($original->webhookEvents)->toHaveCount(1);

    Queue::assertPushed(SubmitGenerationJob::class, fn (SubmitGenerationJob $job): bool => $job->backgroundJobId === $retry->backgroundJobs->sole()->id);
    Http::assertSentCount(1);

    actingAs($user)->post(route('generations.retry.store', $original), $freshConfirmation)
        ->assertRedirect(route('dashboard'));

    expect(Generation::query()->count())->toBe(2)
        ->and(BackgroundJob::query()->count())->toBe(2);
    Queue::assertPushed(SubmitGenerationJob::class, 1);
    Http::assertSentCount(1);

    actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.uuid', $retry->uuid)
            ->where('generations.data.0.retry_of_uuid', $original->uuid)
        );
});

test('retry confirmation rejects reuse of the failed generation idempotency identity', function () {
    Http::preventStrayRequests();
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $original = Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'generation_failed',
    ]);

    actingAs($user)->from(route('dashboard'))
        ->post(route('generations.retry.store', $original), [
            'prompt' => $original->prompt,
            'size' => $original->size->value,
            'quality' => $original->quality->value,
            'reference_images' => $original->reference_images,
            'submission_uuid' => $original->submission_uuid,
            'quote_token' => '00000000-0000-4000-8000-000000000010',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('submission_uuid');

    expect(Generation::query()->count())->toBe(1)
        ->and(BackgroundJob::query()->count())->toBe(0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('retry confirmation enforces eligibility and ownership without creating provider work', function () {
    Http::preventStrayRequests();
    Queue::fake([SubmitGenerationJob::class]);
    $owner = User::factory()->create();
    $ineligible = Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Processing,
        'stalled' => true,
    ]);
    $otherUsersFailure = Generation::factory()->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'internal_error',
    ]);
    $payload = fn (Generation $generation): array => [
        'prompt' => $generation->prompt,
        'size' => $generation->size->value,
        'quality' => $generation->quality->value,
        'reference_images' => $generation->reference_images,
        'submission_uuid' => '00000000-0000-4000-8000-000000000003',
        'quote_token' => '00000000-0000-4000-8000-000000000010',
    ];

    actingAs($owner)->post(route('generations.retry.store', $ineligible), $payload($ineligible))
        ->assertNotFound();
    actingAs($owner)->post(route('generations.retry.store', $otherUsersFailure), $payload($otherUsersFailure))
        ->assertNotFound();
    actingAs(User::factory()->admin()->create())
        ->post(route('generations.retry.store', $otherUsersFailure), $payload($otherUsersFailure))
        ->assertNotFound();

    expect(Generation::query()->count())->toBe(2)
        ->and(BackgroundJob::query()->count())->toBe(0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('Dashboard offers retry only for an eligible owned failure', function () {
    $owner = User::factory()->create();
    $ambiguous = Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Processing,
        'stalled' => true,
    ]);
    $eligible = Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'internal_error',
    ]);

    actingAs($owner)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.uuid', $eligible->uuid)
            ->where('generations.data.0.can_retry', true)
            ->where('generations.data.1.uuid', $ambiguous->uuid)
            ->where('generations.data.1.can_retry', false)
        );
});
