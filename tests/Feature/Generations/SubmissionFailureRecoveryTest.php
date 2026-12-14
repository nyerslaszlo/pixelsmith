<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\GenerationStatus;
use App\Events\GenerationUpdatedEvent;
use App\Jobs\ReconcileGenerationJob;
use App\Jobs\SubmitGenerationJob;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Services\Generations\MergeProviderGeneration;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function runSubmissionJob(BackgroundJob $backgroundJob): SubmitGenerationJob
{
    $job = (new SubmitGenerationJob($backgroundJob->id))->withFakeQueueInteractions();
    $job->handle(app(PixelforgeClient::class), app(MergeProviderGeneration::class));

    return $job;
}

/** @return array{id: string, object: string, status: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, image_url: null, image_url_expires_at: null, usage: null, error: null, created_at: string, started_at: null, completed_at: null} */
function acceptedSubmissionPayload(): array
{
    return [
        'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'object' => 'generation',
        'status' => 'queued',
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'image_url' => null,
        'image_url_expires_at' => null,
        'usage' => null,
        'error' => null,
        'created_at' => '2026-11-04T14:03:11Z',
        'started_at' => null,
        'completed_at' => null,
    ];
}

test('an ambiguous network failure retries with exponential backoff without changing the provider state', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations' => Http::failedConnection(),
    ]);
    $backgroundJob = BackgroundJob::factory()->create();
    Event::fake([GenerationUpdatedEvent::class]);

    $job = runSubmissionJob($backgroundJob);

    $job->assertReleased(5);
    $backgroundJob->refresh();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Pending)
        ->and($backgroundJob->attempts)->toBe(1)
        ->and($backgroundJob->failure_code)->toBe('network_outcome_unknown')
        ->and($backgroundJob->last_attempt_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($backgroundJob->available_at?->toIso8601String())->toBe(now()->addSeconds(5)->toIso8601String())
        ->and($backgroundJob->generation->status)->toBe(GenerationStatus::Queued)
        ->and($backgroundJob->generation->stalled)->toBeFalse()
        ->and($backgroundJob->generation->completed_at)->toBeNull();
    Http::assertSentCount(1);
    Event::assertDispatched(GenerationUpdatedEvent::class, function (GenerationUpdatedEvent $event) use ($backgroundJob): bool {
        return $event->generation->is($backgroundJob->generation)
            && ! $event->generation->stalled;
    });
});

test('an ambiguous network outcome becomes stalled only at the five minute boundary', function (int $elapsed, bool $stalled) {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations' => Http::failedConnection(),
    ]);
    $generation = Generation::factory()->create([
        'submitted_at' => now()->subSeconds($elapsed),
        'created_at' => now()->subSeconds($elapsed),
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create();

    runSubmissionJob($backgroundJob)->assertReleased(5);

    expect($generation->refresh()->stalled)->toBe($stalled)
        ->and($generation->status)->toBe(GenerationStatus::Queued);
})->with([
    'just before five minutes' => [299, false],
    'exactly five minutes' => [300, true],
]);

test('transient provider rejections respect Retry-After without exposing provider messages', function (string $code, int $status) {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'error' => [
                'code' => $code,
                'message' => 'Raw provider details Bearer secret-key',
            ],
        ], $status, ['Retry-After' => '17']),
    ]);
    $backgroundJob = BackgroundJob::factory()->create();

    $job = runSubmissionJob($backgroundJob);

    $job->assertReleased(17);
    $backgroundJob->refresh();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Pending)
        ->and($backgroundJob->attempts)->toBe(1)
        ->and($backgroundJob->failure_code)->toBe($code)
        ->and($backgroundJob->failure_message)->toBe("Pixelforge rejected the submission with HTTP {$status} and provider code {$code}.")
        ->and($backgroundJob->failure_message)->not->toContain('Raw provider details')
        ->and($backgroundJob->available_at?->toIso8601String())->toBe(now()->addSeconds(17)->toIso8601String())
        ->and($backgroundJob->generation->status)->toBe(GenerationStatus::Queued)
        ->and($backgroundJob->generation->stalled)->toBeFalse()
        ->and($backgroundJob->generation->completed_at)->toBeNull();
    Http::assertSentCount(1);
})->with([
    'request rate limit' => ['rate_limit_exceeded', 429],
    'concurrency limit' => ['concurrency_limit_exceeded', 429],
    'provider overloaded' => ['overloaded', 503],
]);

test('unexpected job failures retain sanitized diagnostics and schedule idempotent recovery', function () {
    $this->freezeTime();
    Queue::fake([SubmitGenerationJob::class]);
    $backgroundJob = BackgroundJob::factory()->create();

    (new SubmitGenerationJob($backgroundJob->id))->failed(new RuntimeException('Bearer credential and raw stack trace'));

    $backgroundJob->refresh();
    $recovery = BackgroundJob::query()->whereKeyNot($backgroundJob->id)->sole();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Failed)
        ->and($backgroundJob->failure_code)->toBe('unexpected_submission_error')
        ->and($backgroundJob->failure_message)->toBe('The submission job stopped because of an unexpected application or transport error.')
        ->and($backgroundJob->failure_message)->not->toContain('Bearer credential')
        ->and($backgroundJob->generation->status)->toBe(GenerationStatus::Queued)
        ->and($backgroundJob->generation->stalled)->toBeFalse()
        ->and($backgroundJob->generation->completed_at)->toBeNull()
        ->and($recovery->generation->submission_uuid)->toBe($backgroundJob->generation->submission_uuid)
        ->and($recovery->status)->toBe(BackgroundJobStatus::Pending)
        ->and($recovery->failure_code)->toBe('unexpected_submission_error')
        ->and($recovery->available_at?->toIso8601String())->toBe(now()->addMinute()->toIso8601String());
    Queue::assertPushed(SubmitGenerationJob::class, fn (SubmitGenerationJob $job): bool => $job->backgroundJobId === $recovery->id && $job->delay === 60);
});

test('accepted provider failures retain only documented codes and discard raw error messages', function (string $code, ?string $expectedCode) {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            ...acceptedSubmissionPayload(),
            'status' => 'failed',
            'error' => [
                'code' => $code,
                'message' => 'Raw failure Bearer credential and signature',
            ],
            'started_at' => '2026-11-04T14:03:13Z',
            'completed_at' => '2026-11-04T14:03:29Z',
        ], 202),
    ]);
    $backgroundJob = BackgroundJob::factory()->create();

    runSubmissionJob($backgroundJob)->assertNotReleased();

    $generation = $backgroundJob->generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->provider_error_code)->toBe($expectedCode)
        ->and($generation->actual_provider_cost)->toBe('0.000000000')
        ->and($generation->actual_user_charge)->toBe('0.000000000')
        ->and(json_encode($generation->toArray()))->not->toContain('Raw failure Bearer credential and signature')
        ->and($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Completed);
})->with([
    'generation failure' => ['generation_failed', 'generation_failed'],
    'internal failure' => ['internal_error', 'internal_error'],
    'unrecognised code' => ['raw credential signature', null],
]);

test('the shared authenticated limiter covers create and retrieve calls without consuming a provider attempt', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    config()->set('pixelforge.limits.authenticated_requests_per_minute', 2);
    Http::preventStrayRequests();
    Http::fakeSequence('https://pixelforge.promptedit.dev/v1/generations')
        ->push(acceptedSubmissionPayload(), 202)
        ->push(['error' => ['code' => 'unexpected']], 500);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K' => Http::response(acceptedSubmissionPayload()),
    ]);
    $firstJob = BackgroundJob::factory()->create();
    runSubmissionJob($firstJob)->assertNotReleased();

    $response = app(PixelforgeClient::class)->retrieveGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');

    expect($response->status())->toBe(200);
    $limitedJob = BackgroundJob::factory()->create();

    runSubmissionJob($limitedJob)->assertReleased(60);

    $limitedJob->refresh();
    expect($limitedJob->status)->toBe(BackgroundJobStatus::Pending)
        ->and($limitedJob->attempts)->toBe(0)
        ->and($limitedJob->failure_code)->toBe('application_outbound_limit')
        ->and($limitedJob->available_at?->toIso8601String())->toBe(now()->addMinute()->toIso8601String())
        ->and($limitedJob->generation->status)->toBe(GenerationStatus::Queued)
        ->and($limitedJob->generation->stalled)->toBeFalse();
    Http::assertSentCount(2);
});

test('transient retries stop after five attempts with exponential backoff', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    $responses = Http::fakeSequence('https://pixelforge.promptedit.dev/v1/generations');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $responses->push(['error' => ['code' => 'overloaded']], 503);
    }

    $backgroundJob = BackgroundJob::factory()->create();

    foreach ([5, 10, 20, 40] as $delay) {
        runSubmissionJob($backgroundJob->refresh())->assertReleased($delay);
        $this->travel($delay)->seconds();
    }

    runSubmissionJob($backgroundJob->refresh())->assertNotReleased();

    $backgroundJob->refresh();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Failed)
        ->and($backgroundJob->attempts)->toBe(5)
        ->and($backgroundJob->failure_code)->toBe('overloaded')
        ->and($backgroundJob->available_at)->toBeNull()
        ->and($backgroundJob->finished_at)->not->toBeNull()
        ->and($backgroundJob->generation->status)->toBe(GenerationStatus::Failed)
        ->and($backgroundJob->generation->provider_error_code)->toBe('overloaded')
        ->and($backgroundJob->generation->actual_provider_cost)->toBe('0.000000000')
        ->and($backgroundJob->generation->actual_user_charge)->toBe('0.000000000')
        ->and($backgroundJob->generation->completed_at)->not->toBeNull();
    Http::assertSentCount(5);
});

test('exhausted ambiguous attempts continue with the original key until the provider outcome is known', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    $responses = Http::fakeSequence('https://pixelforge.promptedit.dev/v1/generations');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $responses->pushFailedConnection('Connection lost after the request body was sent');
    }
    $responses->push(acceptedSubmissionPayload(), 202, ['Idempotent-Replayed' => 'true']);

    $backgroundJob = BackgroundJob::factory()->create();
    $originalKey = $backgroundJob->generation->submission_uuid;

    foreach ([5, 10, 20, 40] as $delay) {
        runSubmissionJob($backgroundJob->refresh())->assertReleased($delay);
        $this->travel($delay)->seconds();
    }

    runSubmissionJob($backgroundJob->refresh())->assertReleased(60);

    $backgroundJob->refresh();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Pending)
        ->and($backgroundJob->attempts)->toBe(5)
        ->and($backgroundJob->failure_code)->toBe('network_outcome_unknown')
        ->and($backgroundJob->failure_message)->not->toContain('Connection lost after the request body was sent')
        ->and($backgroundJob->available_at?->toIso8601String())->toBe(now()->addMinute()->toIso8601String())
        ->and($backgroundJob->finished_at)->toBeNull()
        ->and($backgroundJob->generation->status)->toBe(GenerationStatus::Queued)
        ->and($backgroundJob->generation->stalled)->toBeFalse()
        ->and($backgroundJob->generation->provider_error_code)->toBeNull()
        ->and($backgroundJob->generation->actual_provider_cost)->toBeNull()
        ->and($backgroundJob->generation->actual_user_charge)->toBeNull()
        ->and($backgroundJob->generation->completed_at)->toBeNull();

    $this->travel(60)->seconds();
    runSubmissionJob($backgroundJob->refresh())->assertNotReleased();

    expect($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Completed)
        ->and($backgroundJob->attempts)->toBe(6)
        ->and($backgroundJob->generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($backgroundJob->generation->stalled)->toBeFalse();
    Http::assertSentCount(6);
    $keys = Http::recorded()->map(fn (array $recorded): string => $recorded[0]->header('Idempotency-Key')[0]);
    expect($keys->all())->toBe(array_fill(0, 6, $originalKey));
});

test('permanent provider rejections stop immediately without a delayed retry', function (string $code, int $status) {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'error' => [
                'code' => $code,
                'message' => 'Sensitive provider explanation and signature',
            ],
        ], $status),
    ]);
    $backgroundJob = BackgroundJob::factory()->create();

    $job = runSubmissionJob($backgroundJob);

    $job->assertNotReleased();
    $backgroundJob->refresh();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Failed)
        ->and($backgroundJob->attempts)->toBe(1)
        ->and($backgroundJob->failure_code)->toBe($code)
        ->and($backgroundJob->failure_message)->toBe("Pixelforge rejected the submission with HTTP {$status} and provider code {$code}.")
        ->and($backgroundJob->failure_message)->not->toContain('Sensitive provider explanation')
        ->and($backgroundJob->available_at)->toBeNull()
        ->and($backgroundJob->failed_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($backgroundJob->finished_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($backgroundJob->generation->status)->toBe(GenerationStatus::Failed)
        ->and($backgroundJob->generation->provider_error_code)->toBe($code)
        ->and($backgroundJob->generation->actual_provider_cost)->toBe('0.000000000')
        ->and($backgroundJob->generation->actual_user_charge)->toBe('0.000000000')
        ->and($backgroundJob->generation->completed_at?->toIso8601String())->toBe(now()->toIso8601String());
    Http::assertSentCount(1);
})->with([
    'authentication' => ['invalid_api_key', 401],
    'content policy' => ['content_policy_violation', 400],
    'validation' => ['validation_failed', 422],
    'idempotency conflict' => ['idempotency_key_reused', 409],
    'daily quota' => ['daily_limit_exceeded', 429],
]);

test('an ambiguous retry reuses the original provider key and merges the recovered generation', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fakeSequence('https://pixelforge.promptedit.dev/v1/generations')
        ->pushFailedConnection()
        ->push(acceptedSubmissionPayload(), 202, ['Idempotent-Replayed' => 'true']);
    $backgroundJob = BackgroundJob::factory()->create();
    $originalKey = $backgroundJob->generation->submission_uuid;

    runSubmissionJob($backgroundJob)->assertReleased(5);
    $this->travel(5)->seconds();
    runSubmissionJob($backgroundJob->refresh())->assertNotReleased();

    $backgroundJob->refresh();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Completed)
        ->and($backgroundJob->attempts)->toBe(2)
        ->and($backgroundJob->progress)->toBeNull()
        ->and($backgroundJob->generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($backgroundJob->generation->stalled)->toBeFalse()
        ->and($backgroundJob->generation->submission_uuid)->toBe($originalKey);
    Http::assertSentCount(2);
    $keys = Http::recorded()->map(fn (array $recorded): string => $recorded[0]->header('Idempotency-Key')[0]);
    expect($keys->all())->toBe([$originalKey, $originalKey]);
});
