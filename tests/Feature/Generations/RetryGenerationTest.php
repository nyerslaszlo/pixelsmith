<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\ApplicationSetting;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an owned confirmed provider failure opens Generate prefilled without provider work', function () {
    Http::preventStrayRequests();
    Queue::fake([SubmitGeneration::class]);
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
        ->get(route('generations.retry.create', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generate')
            ->where('retryOf.uuid', $generation->uuid)
            ->where('retryOf.prompt', 'A fox beside a moonlit lake')
            ->where('retryOf.size', '1536x1024')
            ->where('retryOf.quality', 'high')
            ->where('retryOf.reference_images', ['https://example.com/fox.png'])
        );

    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('retry rejects nonterminal ambiguous and non-retryable failure states', function (GenerationStatus $status, bool $stalled, ?string $failureCode) {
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
        ->get(route('generations.retry.create', $generation))
        ->assertNotFound();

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
        ->get(route('generations.retry.create', $generation))
        ->assertOk();
})->with([
    'daily quota' => ['daily_limit_exceeded'],
    'request rate' => ['rate_limit_exceeded'],
    'concurrency' => ['concurrency_limit_exceeded'],
    'overload' => ['overloaded'],
    'provider response' => ['unexpected_provider_response'],
]);

test('only the owner can open retry including when an administrator views another user generation', function () {
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    $generation = Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'generation_failed',
    ]);

    actingAs(User::factory()->create())
        ->get(route('generations.retry.create', $generation))
        ->assertNotFound();

    actingAs(User::factory()->admin()->create())
        ->get(route('generations.retry.create', $generation))
        ->assertNotFound();

    $admin = User::factory()->admin()->create();
    $ownGeneration = Generation::factory()->for($admin)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'generation_failed',
    ]);

    actingAs($admin)
        ->get(route('generations.retry.create', $ownGeneration))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('retryOf.uuid', $ownGeneration->uuid)
        );

    Http::assertNothingSent();
});

/** @return array<string, mixed> */
function retryPricingPayload(): array
{
    return [
        'object' => 'pricing',
        'currency' => 'usd',
        'unit' => 'per_1m_tokens',
        'rates' => [
            'input_text_tokens' => '6.00',
            'input_image_tokens' => '11.00',
            'output_tokens' => '41.00',
            'reasoning_tokens' => '13.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ];
}

test('confirmation creates a freshly quoted linked generation and preserves the failed original', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(retryPricingPayload()),
    ]);
    Queue::fake([SubmitGeneration::class]);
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
    $event = WebhookEvent::create([
        'provider_event_id' => 'evt_original_failure',
        'type' => 'generation.failed',
        'generation_id' => $original->id,
        'payload' => ['data' => ['object' => ['status' => 'failed']]],
        'signature_timestamp' => now(),
        'delivery_attempt' => 1,
        'processing_state' => 'processed',
        'received_at' => now(),
        'processed_at' => now(),
    ]);
    $originalBefore = $original->fresh()->toArray();
    $eventBefore = $event->fresh()->toArray();

    actingAs($user)->post(route('generations.retry.store', $original), [
        'prompt' => $original->prompt,
        'size' => $original->size->value,
        'quality' => $original->quality->value,
        'reference_images' => $original->reference_images,
        'submission_uuid' => '00000000-0000-4000-8000-000000000002',
    ])->assertRedirect();

    $retry = Generation::query()->where('id', '!=', $original->id)->sole();
    expect($retry->user_id)->toBe($user->id)
        ->and($retry->retry_of_generation_id)->toBe($original->id)
        ->and($retry->submission_uuid)->toBe('00000000-0000-4000-8000-000000000002')
        ->and($retry->submission_uuid)->not->toBe($original->submission_uuid)
        ->and($retry->quote_rates)->toBe(retryPricingPayload()['rates'])
        ->and($retry->markup_percentage)->toBe('40.000000000')
        ->and($retry->nominal_provider_cost)->toBe('0.342630000')
        ->and($retry->nominal_user_charge)->toBe('0.479682000')
        ->and($retry->backgroundJobs)->toHaveCount(1)
        ->and($original->fresh()->toArray())->toEqual($originalBefore)
        ->and($event->fresh()->toArray())->toEqual($eventBefore)
        ->and($original->webhookEvents)->toHaveCount(1);

    Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->backgroundJobId === $retry->backgroundJobs->sole()->id);
    Http::assertSentCount(1);

    actingAs($user)->post(route('generations.retry.store', $original), [
        'prompt' => $original->prompt,
        'size' => $original->size->value,
        'quality' => $original->quality->value,
        'reference_images' => $original->reference_images,
        'submission_uuid' => $retry->submission_uuid,
    ])->assertRedirect(route('generations.show', $retry));

    expect(Generation::query()->count())->toBe(2)
        ->and(BackgroundJob::query()->count())->toBe(2);
    Queue::assertPushed(SubmitGeneration::class, 1);
    Http::assertSentCount(1);

    actingAs($user)
        ->get(route('generations.show', $retry))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('generation.uuid', $retry->uuid)
            ->where('generation.retry_of_uuid', $original->uuid)
        );
});

test('retry confirmation rejects reuse of the failed generation idempotency identity', function () {
    Http::preventStrayRequests();
    Queue::fake([SubmitGeneration::class]);
    $user = User::factory()->create();
    $original = Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'generation_failed',
    ]);

    actingAs($user)->from(route('generations.retry.create', $original))
        ->post(route('generations.retry.store', $original), [
            'prompt' => $original->prompt,
            'size' => $original->size->value,
            'quality' => $original->quality->value,
            'reference_images' => $original->reference_images,
            'submission_uuid' => $original->submission_uuid,
        ])
        ->assertRedirect(route('generations.retry.create', $original))
        ->assertSessionHasErrors('submission_uuid');

    expect(Generation::query()->count())->toBe(1)
        ->and(BackgroundJob::query()->count())->toBe(0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('retry confirmation enforces eligibility and ownership without creating provider work', function () {
    Http::preventStrayRequests();
    Queue::fake([SubmitGeneration::class]);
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

test('Generation Detail offers retry only to the owner of an eligible failure', function () {
    $owner = User::factory()->create();
    $eligible = Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => 'internal_error',
    ]);
    $ambiguous = Generation::factory()->for($owner)->create([
        'status' => GenerationStatus::Processing,
        'stalled' => true,
    ]);

    actingAs($owner)->get(route('generations.show', $eligible))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('generation.can_retry', true));
    actingAs($owner)->get(route('generations.show', $ambiguous))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('generation.can_retry', false));
    actingAs(User::factory()->admin()->create())->get(route('generations.show', $eligible))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('generation.can_retry', false));
});
