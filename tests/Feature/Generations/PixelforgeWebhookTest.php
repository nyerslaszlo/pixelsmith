<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\BackgroundJobType;
use App\Enums\GenerationStatus;
use App\Enums\WebhookProcessingState;
use App\Events\GenerationUpdatedEvent;
use App\Jobs\ReconcileGenerationJob;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Generations\MergeProviderGeneration;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

use function Pest\Laravel\actingAs;

/**
 * @param  array{id?: string, status?: string, rates?: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, usage?: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int}|null, error?: array{code: string, message?: string}|null, image_url?: string|null, image_url_expires_at?: string|null, started_at?: string|null, completed_at?: string|null}  $overrides
 * @return array{id: string, object: string, type: string, created_at: string, data: array{object: array{id: string, object: string, status: string, prompt: string, size: string, quality: string, reference_images: list<string>, metadata: array{pixelsmith_generation_uuid: string}, image_url: string|null, image_url_expires_at: string|null, usage: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int}|null, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, error: array{code: string, message: string}|null, created_at: string, started_at: string|null, completed_at: string|null}}}
 */
function pixelforgeGenerationEvent(
    Generation $generation,
    string $status,
    ?string $eventId = null,
    array $overrides = [],
): array {
    $succeeded = $status === GenerationStatus::Succeeded->value;
    $failed = $status === GenerationStatus::Failed->value;
    $object = array_replace([
        'id' => 'gen_'.$generation->uuid,
        'object' => 'generation',
        'status' => $status,
        'prompt' => $generation->prompt,
        'size' => $generation->size->value,
        'quality' => $generation->quality->value,
        'reference_images' => $generation->reference_images,
        'metadata' => ['pixelsmith_generation_uuid' => $generation->uuid],
        'image_url' => $succeeded ? 'https://pixelforge.example/signed-result.png' : null,
        'image_url_expires_at' => $succeeded ? '2026-11-05T14:03:29Z' : null,
        'usage' => $succeeded ? [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ] : null,
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'error' => $failed ? ['code' => 'generation_failed', 'message' => 'Provider detail'] : null,
        'created_at' => '2026-11-04T14:03:11Z',
        'started_at' => $status === GenerationStatus::Queued->value ? null : '2026-11-04T14:03:13Z',
        'completed_at' => $succeeded || $failed ? '2026-11-04T14:03:29Z' : null,
    ], $overrides);

    return [
        'id' => $eventId ?? 'evt_'.$status.'_'.$generation->uuid,
        'object' => 'event',
        'type' => 'generation.'.$status,
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => ['object' => $object],
    ];
}

/**
 * @param  array{id: string, type: string, object?: string, created_at?: string, data?: array{object?: array{id: string, status: string, rates?: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}}}}  $event
 */
function postSignedPixelforgeWebhook(
    TestCase $test,
    array $event,
    ?int $timestamp = null,
    ?string $signature = null,
    ?string $body = null,
    ?string $eventIdHeader = null,
    ?string $eventTypeHeader = null,
): TestResponse {
    $timestamp ??= now()->timestamp;
    $body ??= json_encode($event, JSON_THROW_ON_ERROR);
    $signature ??= hash_hmac('sha256', $timestamp.'.'.$body, 'test-webhook-secret');

    return $test->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_PIXELFORGE_EVENT_ID' => $eventIdHeader ?? $event['id'] ?? '',
        'HTTP_PIXELFORGE_EVENT_TYPE' => $eventTypeHeader ?? $event['type'] ?? '',
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '1',
        'HTTP_PIXELFORGE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
    ], $body);
}

test('an invalid raw-body signature returns 401 without changing the generation', function () {
    $this->freezeTime();
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Queued]);
    $event = [
        'id' => 'evt_invalid_signature',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => now()->toIso8601ZuluString(),
        'data' => [],
    ];

    postSignedPixelforgeWebhook($this, $event, signature: str_repeat('0', 64))
        ->assertUnauthorized();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued);
});

test('a missing webhook secret returns 503 instead of accepting an empty-key signature', function () {
    $this->freezeTime();
    config()->set('pixelforge.webhook_secret', '');
    $event = [
        'id' => 'evt_missing_secret',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => now()->toIso8601ZuluString(),
        'data' => [],
    ];
    $body = json_encode($event, JSON_THROW_ON_ERROR);
    $timestamp = now()->timestamp;

    postSignedPixelforgeWebhook(
        $this,
        $event,
        signature: hash_hmac('sha256', $timestamp.'.'.$body, ''),
        body: $body,
    )->assertServiceUnavailable();

    expect(WebhookEvent::query()->count())->toBe(0);
});

test('a correctly signed timestamp older than five minutes returns 401', function () {
    $this->freezeTime();
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $event = [
        'id' => 'evt_stale_signature',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => now()->subMinutes(6)->toIso8601ZuluString(),
        'data' => [],
    ];

    postSignedPixelforgeWebhook($this, $event, timestamp: now()->subSeconds(301)->timestamp)
        ->assertUnauthorized();
});

test('a valid ping stores its receipt metadata without modifying a generation', function () {
    $this->freezeTime();
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Processing]);
    $event = [
        'id' => 'evt_ping_receipt',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => now()->toIso8601ZuluString(),
        'data' => ['message' => 'Dashboard test'],
    ];

    postSignedPixelforgeWebhook($this, $event)->assertOk()->assertJson(['received' => true]);

    $receipt = WebhookEvent::query()->sole();
    expect($receipt->provider_event_id)->toBe('evt_ping_receipt')
        ->and($receipt->type)->toBe('ping')
        ->and($receipt->generation_id)->toBeNull()
        ->and($receipt->payload)->toBe($event)
        ->and($receipt->signature_timestamp?->timestamp)->toBe(now()->timestamp)
        ->and($receipt->delivery_attempt)->toBe(1)
        ->and($receipt->processing_state)->toBe(WebhookProcessingState::Processed)
        ->and($receipt->processing_error)->toBeNull()
        ->and($receipt->received_at?->equalTo(now()->startOfSecond()))->toBeTrue()
        ->and($receipt->processed_at?->equalTo(now()->startOfSecond()))->toBeTrue()
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Processing);
});

test('a duplicate provider event ID succeeds without storing or applying the event again', function () {
    $this->freezeTime();
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Queued]);
    $event = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value);
    Event::fake([GenerationUpdatedEvent::class]);

    postSignedPixelforgeWebhook($this, $event)->assertOk();
    postSignedPixelforgeWebhook($this, $event, timestamp: now()->addSecond()->timestamp)
        ->assertOk();

    expect(WebhookEvent::query()->count())->toBe(1)
        ->and($generation->refresh()->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->actual_user_charge)->toBe('0.381887500');
    Event::assertDispatchedTimes(GenerationUpdatedEvent::class, 1);
});

test('a failed signed event retains sanitized admin history and can be retried', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Processing]);
    $event = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value);
    $malformed = $event;
    unset($malformed['data']['object']['rates']);

    postSignedPixelforgeWebhook($this, $malformed)->assertUnprocessable();

    $receipt = WebhookEvent::query()->sole();
    expect($receipt->generation_id)->toBe($generation->id)
        ->and($receipt->processing_state)->toBe(WebhookProcessingState::Failed)
        ->and($receipt->processing_error)->toBe('The signed event could not be processed; provider retry is required.')
        ->and($receipt->processed_at)->toBeNull()
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Processing);

    actingAs(User::factory()->admin()->create())
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('generation.diagnostics.webhook_events.0.processing_state', 'failed')
            ->where('generation.diagnostics.webhook_events.0.processing_error', 'The signed event could not be processed; provider retry is required.')
        );

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    expect(WebhookEvent::query()->count())->toBe(1)
        ->and($receipt->refresh()->processing_state)->toBe(WebhookProcessingState::Processed)
        ->and($receipt->processing_error)->toBeNull()
        ->and($receipt->processed_at)->not->toBeNull()
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
});

test('a correctly signed malformed JSON body returns 400 without a receipt', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $event = ['id' => 'evt_malformed_json', 'type' => 'ping'];

    postSignedPixelforgeWebhook($this, $event, body: '{"id":')
        ->assertBadRequest();

    expect(WebhookEvent::query()->count())->toBe(0);
});

test('an event ID header that disagrees with the verified body returns 400', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $event = [
        'id' => 'evt_body_identity',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => now()->toIso8601ZuluString(),
        'data' => [],
    ];

    postSignedPixelforgeWebhook($this, $event, eventIdHeader: 'evt_different_header')
        ->assertBadRequest();

    expect(WebhookEvent::query()->count())->toBe(0);
});

test('an event type header that disagrees with the verified body returns 400', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $event = [
        'id' => 'evt_body_type',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => now()->toIso8601ZuluString(),
        'data' => [],
    ];

    postSignedPixelforgeWebhook($this, $event, eventTypeHeader: 'generation.succeeded')
        ->assertBadRequest();

    expect(WebhookEvent::query()->count())->toBe(0);
});

test('an early success correlates by metadata and stores the exact image usage and actual charges', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Http::preventStrayRequests();
    $generation = Generation::factory()->create([
        'provider_id' => null,
        'status' => GenerationStatus::Queued,
        'markup_percentage' => '25.00',
    ]);
    $event = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value);

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    $generation->refresh();
    expect($generation->provider_id)->toBe($event['data']['object']['id'])
        ->and($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->locked_rates)->toBe($event['data']['object']['rates'])
        ->and($generation->usage)->toBe($event['data']['object']['usage'])
        ->and($generation->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->actual_user_charge)->toBe('0.381887500')
        ->and($generation->image_url)->toBe('https://pixelforge.example/signed-result.png')
        ->and($generation->image_url_expires_at?->toIso8601ZuluString())->toBe('2026-11-05T14:03:29Z')
        ->and($generation->provider_error_code)->toBeNull()
        ->and($generation->completed_at)->not->toBeNull();

    $receipt = WebhookEvent::query()->sole();
    expect($receipt->generation_id)->toBe($generation->id)
        ->and($receipt->processing_state)->toBe(WebhookProcessingState::Processed);
});

test('a succeeded event stores an exact provider cost below nine decimal places', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Processing,
        'markup_percentage' => '0',
    ]);
    $event = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value, overrides: [
        'rates' => [
            'input_text_tokens' => '0.000000001',
            'input_image_tokens' => '0',
            'output_tokens' => '0',
            'reasoning_tokens' => '0',
        ],
        'usage' => [
            'input_text_tokens' => 1,
            'input_image_tokens' => 0,
            'output_tokens' => 0,
            'reasoning_tokens' => 0,
            'total_tokens' => 1,
        ],
    ]);

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    expect($generation->refresh()->actual_provider_cost)->toBe('0.000000000000001')
        ->and($generation->actual_user_charge)->toBe('0.000000000');
});

test('a valid unknown generation is acknowledged and retained without fabricating a generation', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $event = pixelforgeGenerationEvent(
        Generation::factory()->make(),
        GenerationStatus::Succeeded->value,
    );

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    expect(Generation::query()->count())->toBe(0);
    $receipt = WebhookEvent::query()->sole();
    expect($receipt->generation_id)->toBeNull()
        ->and($receipt->processing_state)->toBe(WebhookProcessingState::UnknownGeneration)
        ->and($receipt->processing_error)->not->toBeNull();
});

test('a conflicting terminal event is preserved without last delivery winning and queues authoritative retrieval', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    $generation = Generation::factory()->create(['status' => GenerationStatus::Processing]);
    $success = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value);
    $conflict = pixelforgeGenerationEvent(
        $generation,
        GenerationStatus::Failed->value,
        'evt_conflicting_failure_'.$generation->uuid,
    );

    postSignedPixelforgeWebhook($this, $success)->assertOk();
    postSignedPixelforgeWebhook($this, $conflict)->assertOk();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->image_url)->toBe('https://pixelforge.example/signed-result.png')
        ->and(WebhookEvent::query()->count())->toBe(2);

    $receipt = WebhookEvent::query()->where('provider_event_id', $conflict['id'])->sole();
    expect($receipt->generation_id)->toBe($generation->id)
        ->and($receipt->processing_state)->toBe(WebhookProcessingState::TerminalConflict)
        ->and($receipt->processing_error)->not->toBeNull()
        ->and($receipt->payload['data']['object']['status'])->toBe('failed');

    $backgroundJob = BackgroundJob::query()->where('type', BackgroundJobType::Reconciliation)->sole();
    expect($backgroundJob->generation_id)->toBe($generation->id)
        ->and($backgroundJob->user_id)->toBe($generation->user_id);
    Queue::assertPushed(ReconcileGenerationJob::class, function (ReconcileGenerationJob $job) use ($backgroundJob): bool {
        return $job->backgroundJobId === $backgroundJob->id && $job->resolveTerminalConflict;
    });
});

test('authoritative retrieval resolves a preserved terminal conflict from provider truth', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Queue::fake([ReconcileGenerationJob::class]);
    $generation = Generation::factory()->create(['status' => GenerationStatus::Processing]);
    $success = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value);
    $conflict = pixelforgeGenerationEvent(
        $generation,
        GenerationStatus::Failed->value,
        'evt_conflict_for_reconciliation_'.$generation->uuid,
    );
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/'.$conflict['data']['object']['id'] => Http::response($conflict['data']['object']),
    ]);
    Http::preventStrayRequests();

    postSignedPixelforgeWebhook($this, $success)->assertOk();
    postSignedPixelforgeWebhook($this, $conflict)->assertOk();
    $backgroundJob = BackgroundJob::query()->where('type', BackgroundJobType::Reconciliation)->sole();
    (new ReconcileGenerationJob($backgroundJob->id, resolveTerminalConflict: true))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->actual_provider_cost)->toBe('0.000000000')
        ->and($generation->actual_user_charge)->toBe('0.000000000')
        ->and($generation->usage)->toBeNull()
        ->and($generation->image_url)->toBeNull()
        ->and($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Completed);
    Http::assertSentCount(1);
});

test('a late processing event cannot overwrite a terminal result', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Processing]);
    $success = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value);
    $lateProcessing = pixelforgeGenerationEvent(
        $generation,
        GenerationStatus::Processing->value,
        'evt_late_processing_'.$generation->uuid,
    );

    postSignedPixelforgeWebhook($this, $success)->assertOk();
    postSignedPixelforgeWebhook($this, $lateProcessing)->assertOk();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->image_url)->toBe('https://pixelforge.example/signed-result.png')
        ->and(WebhookEvent::query()->count())->toBe(2)
        ->and(WebhookEvent::query()->where('provider_event_id', $lateProcessing['id'])->sole()->processing_state)
        ->toBe(WebhookProcessingState::Processed);
});

test('a provider failure records zero charges and only its safe provider error code', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Processing]);
    $event = pixelforgeGenerationEvent($generation, GenerationStatus::Failed->value);

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->usage)->toBeNull()
        ->and($generation->actual_provider_cost)->toBe('0.000000000')
        ->and($generation->actual_user_charge)->toBe('0.000000000')
        ->and($generation->image_url)->toBeNull()
        ->and($generation->provider_error_code)->toBe('generation_failed')
        ->and($generation->completed_at)->not->toBeNull();
});

test('receipts retain sanitized diagnostics without credentials signatures or provider error messages', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $event = [
        'id' => 'evt_sanitized_receipt',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => now()->toIso8601ZuluString(),
        'data' => [
            'message' => 'Dashboard test',
            'authorization' => 'Bearer must-not-be-stored',
            'access_token' => 'token-must-not-be-stored',
            'error' => ['code' => 'internal_error', 'message' => 'Sensitive provider detail'],
            'image_url' => 'https://pixelforge.example/image.png?expires=1762351409&signature=signed-secret',
        ],
    ];

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    $payload = WebhookEvent::query()->sole()->payload;
    expect($payload['data']['message'])->toBe('Dashboard test')
        ->and($payload['data']['authorization'])->toBe('[redacted]')
        ->and($payload['data']['access_token'])->toBe('[redacted]')
        ->and($payload['data']['error']['code'])->toBe('internal_error')
        ->and($payload['data']['error']['message'])->toBe('[redacted]')
        ->and($payload['data']['image_url'])->toContain('expires=1762351409')
        ->and(json_encode($payload, JSON_THROW_ON_ERROR))
        ->not->toContain('Bearer must-not-be-stored', 'token-must-not-be-stored', 'Sensitive provider detail', 'signed-secret');
});

test('a committed provider event refreshes Dashboard History and Detail live props', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Processing]);
    $event = pixelforgeGenerationEvent($generation, GenerationStatus::Succeeded->value);

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    $this->actingAs($generation->user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('recentGenerations.0.uuid', $generation->uuid)
            ->where('recentGenerations.0.status', 'succeeded')
            ->where('recentGenerations.0.actual_user_charge', '0.381887500')
        );
    $this->get(route('generations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('generations.data.0.uuid', $generation->uuid)
            ->where('generations.data.0.status', 'succeeded')
            ->where('generations.data.0.actual_user_charge', '0.381887500')
        );
    $this->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('generation.uuid', $generation->uuid)
            ->where('generation.status', 'succeeded')
            ->where('generation.actual_user_charge', '0.381887500')
            ->where('generation.image_url', 'https://pixelforge.example/signed-result.png')
        );
});

test('a changed generation broadcasts its update after the webhook transaction', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    $generation = Generation::factory()->create(['status' => GenerationStatus::Queued]);
    $event = pixelforgeGenerationEvent($generation, GenerationStatus::Processing->value);
    Event::fake([GenerationUpdatedEvent::class]);

    postSignedPixelforgeWebhook($this, $event)->assertOk();

    Event::assertDispatched(GenerationUpdatedEvent::class, function (GenerationUpdatedEvent $broadcast) use ($generation): bool {
        return $broadcast->generation->is($generation)
            && $broadcast->generation->status === GenerationStatus::Processing
            && $broadcast->broadcastWith() === ['uuid' => $generation->uuid]
            && array_map(
                fn (PrivateChannel $channel): string => $channel->name,
                $broadcast->broadcastOn(),
            ) === [
                "private-generations.{$generation->uuid}",
                "private-users.{$generation->user_id}.generations",
                'private-admin.generations',
            ];
    });
});
