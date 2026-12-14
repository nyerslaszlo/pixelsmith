<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\BackgroundJobType;
use App\Enums\GenerationStatus;
use App\Jobs\ReconcileGenerationJob;
use App\Jobs\SubmitGenerationJob;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\Generations\MergeProviderGeneration;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array{id: string, object: string, status: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, image_url: string|null, image_url_expires_at: string|null, usage: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int}|null, error: array{code: string}|null, created_at: string, started_at: string|null, completed_at: string|null} */
function reconciliationProviderPayload(string $status = 'queued'): array
{
    return [
        'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'object' => 'generation',
        'status' => $status,
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'image_url' => $status === 'succeeded' ? 'https://pixelforge.example/result.png' : null,
        'image_url_expires_at' => $status === 'succeeded' ? '2026-11-05T14:03:29Z' : null,
        'usage' => $status === 'succeeded' ? [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ] : null,
        'error' => $status === 'failed' ? ['code' => 'generation_failed'] : null,
        'created_at' => '2026-11-04T14:03:11Z',
        'started_at' => $status === 'queued' ? null : '2026-11-04T14:03:13Z',
        'completed_at' => in_array($status, ['succeeded', 'failed'], true) ? '2026-11-04T14:03:29Z' : null,
    ];
}

function runGenerationReconciliation(
    BackgroundJob $backgroundJob,
    int $poll = 0,
    bool $resolveTerminalConflict = false,
): ReconcileGenerationJob {
    $job = (new ReconcileGenerationJob($backgroundJob->id, $poll, $resolveTerminalConflict))
        ->withFakeQueueInteractions();
    $job->handle(app(PixelforgeClient::class), app(MergeProviderGeneration::class));

    return $job;
}

test('an accepted submission schedules its first reconciliation after ten seconds', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response(reconciliationProviderPayload(), 202),
    ]);
    $submission = BackgroundJob::factory()->create();

    (new SubmitGenerationJob($submission->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    $generation = $submission->generation->refresh();
    $reconciliation = BackgroundJob::query()->where('type', BackgroundJobType::Reconciliation)->sole();
    expect($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($reconciliation->generation_id)->toBe($generation->id)
        ->and($reconciliation->available_at?->toIso8601String())->toBe(now()->addSeconds(10)->toIso8601String());
    Queue::assertPushed(ReconcileGenerationJob::class, function (ReconcileGenerationJob $job) use ($reconciliation): bool {
        return $job->backgroundJobId === $reconciliation->id && $job->delay === 10;
    });
});

test('non-terminal polls chain after thirty seconds and then sixty seconds with slight jitter', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fakeSequence('https://pixelforge.promptedit.dev/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->push(reconciliationProviderPayload())
        ->push(reconciliationProviderPayload('processing'));
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Queued,
        'accepted_at' => now(),
    ]);
    $firstPoll = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    runGenerationReconciliation($firstPoll);

    $firstPoll->refresh();
    expect($firstPoll->status)->toBe(BackgroundJobStatus::Completed)
        ->and($firstPoll->attempts)->toBe(1)
        ->and($firstPoll->last_attempt_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($firstPoll->progress)->toContain('queued');
    Queue::assertPushed(ReconcileGenerationJob::class, fn (ReconcileGenerationJob $job): bool => $job->poll === 1 && $job->delay === 30);

    $secondPoll = BackgroundJob::query()->whereKeyNot($firstPoll->id)->sole();
    $this->travel(30)->seconds();
    runGenerationReconciliation($secondPoll, poll: 1);

    expect($secondPoll->refresh()->status)->toBe(BackgroundJobStatus::Completed)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Processing)
        ->and($generation->stalled)->toBeFalse();
    Queue::assertPushed(ReconcileGenerationJob::class, function (ReconcileGenerationJob $job): bool {
        return $job->poll === 2 && $job->delay >= 55 && $job->delay <= 65;
    });
    Http::assertSentCount(2);
});

test('a regular poll observing terminal local work exits without provider calls or state changes', function () {
    $this->freezeTime();
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Succeeded,
        'stalled' => false,
        'actual_provider_cost' => '0.305510000',
        'actual_user_charge' => '0.381887500',
        'completed_at' => now(),
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);
    $generationState = $generation->refresh()->getAttributes();
    $jobState = $backgroundJob->refresh()->getAttributes();

    runGenerationReconciliation($backgroundJob);

    expect($generation->refresh()->getAttributes())->toBe($generationState)
        ->and($backgroundJob->refresh()->getAttributes())->toBe($jobState);
    Http::assertSentCount(0);
    Queue::assertNothingPushed();
});

test('a non-terminal provider result older than five minutes is stalled but not failed', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K' => Http::response(reconciliationProviderPayload('processing')),
    ]);
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Processing,
        'accepted_at' => now()->subSeconds(301),
        'stalled' => false,
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    runGenerationReconciliation($backgroundJob, poll: 4);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Processing)
        ->and($generation->stalled)->toBeTrue()
        ->and($generation->completed_at)->toBeNull()
        ->and($generation->actual_provider_cost)->toBeNull()
        ->and($generation->actual_user_charge)->toBeNull()
        ->and($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Completed)
        ->and($backgroundJob->failure_code)->toBeNull();
    Queue::assertPushed(ReconcileGenerationJob::class, fn (ReconcileGenerationJob $job): bool => $job->poll === 5);
});

test('a late terminal retrieval succeeds after missed intermediate events and clears stalled state', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K' => Http::response(reconciliationProviderPayload('succeeded')),
    ]);
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Processing,
        'accepted_at' => now()->subMinutes(8),
        'stalled' => true,
        'markup_percentage' => '25.00',
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    runGenerationReconciliation($backgroundJob, poll: 7);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->stalled)->toBeFalse()
        ->and($generation->usage['total_tokens'])->toBe(10411)
        ->and($generation->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->actual_user_charge)->toBe('0.381887500')
        ->and($generation->image_url)->toBe('https://pixelforge.example/result.png')
        ->and($generation->completed_at)->not->toBeNull()
        ->and($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Completed);
    Http::assertSentCount(1);
    Queue::assertNothingPushed();
});

test('reconciliation waits for shared outbound capacity without consuming a provider attempt', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    config()->set('pixelforge.limits.authenticated_requests_per_minute', 1);
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K' => Http::response(reconciliationProviderPayload()),
    ]);
    app(PixelforgeClient::class)->retrieveGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'accepted_at' => now(),
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    runGenerationReconciliation($backgroundJob)->assertReleased(60);

    expect($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Pending)
        ->and($backgroundJob->attempts)->toBe(0)
        ->and($backgroundJob->last_attempt_at)->toBeNull()
        ->and($backgroundJob->failure_code)->toBe('application_outbound_limit')
        ->and($backgroundJob->available_at?->toIso8601String())->toBe(now()->addMinute()->toIso8601String())
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Queued);
    Http::assertSentCount(1);
});

test('an owner sees safe stalled work without operational diagnostics', function () {
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Processing,
        'stalled' => true,
        'accepted_at' => now()->subMinutes(6),
    ]);

    actingAs($generation->user)
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generations/Show')
            ->where('generation.status', 'processing')
            ->where('generation.stalled', true)
            ->where('generation.failure', null)
            ->missing('generation.diagnostics')
        );
});

test('an administrator sees reconciliation responses in existing job diagnostics', function () {
    $this->freezeTime();
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Processing,
        'stalled' => true,
        'accepted_at' => now()->subMinutes(6),
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
        'status' => BackgroundJobStatus::Completed,
        'attempts' => 1,
        'progress' => 'Pixelforge returned HTTP 200 with provider status processing.',
        'last_attempt_at' => now(),
        'finished_at' => now(),
    ]);

    actingAs(User::factory()->admin()->create())
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generations/Show')
            ->where('generation.stalled', true)
            ->where('generation.diagnostics.jobs.0.type', 'reconciliation')
            ->where('generation.diagnostics.jobs.0.attempts', 1)
            ->where('generation.diagnostics.jobs.0.progress', 'Pixelforge returned HTTP 200 with provider status processing.')
            ->where('generation.diagnostics.jobs.0.last_attempt_at', $backgroundJob->last_attempt_at?->toJSON())
        );
});

test('authoritative conflict recovery recalculates success charges from retrieved usage and locked rates', function () {
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K' => Http::response(reconciliationProviderPayload('succeeded')),
    ]);
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Failed,
        'stalled' => true,
        'markup_percentage' => '25.00',
        'usage' => null,
        'actual_provider_cost' => '0.000000000',
        'actual_user_charge' => '0.000000000',
        'completed_at' => now(),
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    runGenerationReconciliation($backgroundJob, resolveTerminalConflict: true);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->stalled)->toBeFalse()
        ->and($generation->locked_rates)->toBe(reconciliationProviderPayload()['rates'])
        ->and($generation->usage)->toBe(reconciliationProviderPayload('succeeded')['usage'])
        ->and($generation->actual_provider_cost)->toBe('0.305510000')
        ->and($generation->actual_user_charge)->toBe('0.381887500')
        ->and($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Completed);
    Queue::assertNothingPushed();
});

test('a failed reconciliation job preserves diagnostics and schedules nonterminal recovery', function () {
    $this->freezeTime();
    Queue::fake([ReconcileGenerationJob::class]);
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Processing,
        'accepted_at' => now(),
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
        'status' => BackgroundJobStatus::Running,
        'started_at' => now(),
    ]);

    (new ReconcileGenerationJob($backgroundJob->id, poll: 3))->failed(new RuntimeException('Sensitive database details'));

    $backgroundJob->refresh();
    $recovery = BackgroundJob::query()->whereKeyNot($backgroundJob->id)->sole();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Failed)
        ->and($backgroundJob->failure_code)->toBe('provider_reconciliation_failed')
        ->and($backgroundJob->failure_message)->toBe('The authoritative provider retrieval did not complete successfully.')
        ->and($backgroundJob->failure_message)->not->toContain('Sensitive database details')
        ->and($backgroundJob->failed_at)->not->toBeNull()
        ->and($recovery->type)->toBe(BackgroundJobType::Reconciliation)
        ->and($recovery->status)->toBe(BackgroundJobStatus::Pending)
        ->and($recovery->available_at?->timestamp)->toBeGreaterThanOrEqual(now()->addSeconds(55)->timestamp)
        ->and($recovery->available_at?->timestamp)->toBeLessThanOrEqual(now()->addSeconds(65)->timestamp)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Processing);
    Queue::assertPushed(ReconcileGenerationJob::class, fn (ReconcileGenerationJob $job): bool => $job->backgroundJobId === $recovery->id
        && $job->poll === 4
        && $job->delay >= 55
        && $job->delay <= 65);
});

test('a transient retrieval response retains non-terminal work and schedules another attempt', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Queue::fake([ReconcileGenerationJob::class]);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K' => Http::response([
            'error' => ['code' => 'overloaded', 'message' => 'Sensitive provider detail'],
        ], 503, ['Retry-After' => '17']),
    ]);
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'status' => GenerationStatus::Processing,
        'accepted_at' => now(),
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    runGenerationReconciliation($backgroundJob)->assertReleased(17);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Processing)
        ->and($generation->completed_at)->toBeNull()
        ->and($backgroundJob->refresh()->status)->toBe(BackgroundJobStatus::Pending)
        ->and($backgroundJob->attempts)->toBe(1)
        ->and($backgroundJob->failure_code)->toBe('overloaded')
        ->and($backgroundJob->failure_message)->toBe('Pixelforge reconciliation returned HTTP 503 with provider code overloaded.')
        ->and($backgroundJob->failure_message)->not->toContain('Sensitive provider detail')
        ->and($backgroundJob->available_at?->toIso8601String())->toBe(now()->addSeconds(17)->toIso8601String());
});
