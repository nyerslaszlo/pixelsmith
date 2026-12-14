<?php

namespace App\Jobs;

use App\Enums\BackgroundJobStatus;
use App\Enums\BackgroundJobType;
use App\Events\GenerationUpdatedEvent;
use App\Services\Generations\MergeProviderGeneration;
use App\Jobs\Concerns\InteractsWithPixelforgeJobs;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeOutboundRateLimited;
use App\Services\Pixelforge\SubmissionFailure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconcileGenerationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithPixelforgeJobs, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $backgroundJobId,
        public int $poll = 0,
        public bool $resolveTerminalConflict = false,
    ) {}

    public static function schedule(
        Generation $generation,
        int $delay,
        int $poll = 0,
        bool $resolveTerminalConflict = false,
    ): BackgroundJob {
        $backgroundJob = $generation->backgroundJobs()->create([
            'user_id' => $generation->user_id,
            'type' => BackgroundJobType::Reconciliation,
            'queued_at' => now(),
            'available_at' => now()->addSeconds($delay),
        ]);

        DB::afterCommit(fn () => self::dispatch($backgroundJob->id, $poll, $resolveTerminalConflict)->delay($delay));

        return $backgroundJob;
    }

    public function handle(PixelforgeClient $client, MergeProviderGeneration $merge): void
    {
        $backgroundJob = BackgroundJob::query()->with('generation')->findOrFail($this->backgroundJobId);

        if (in_array($backgroundJob->status, [BackgroundJobStatus::Completed, BackgroundJobStatus::Failed], true)) {
            return;
        }

        if ($backgroundJob->generation->status->isTerminal() && ! $this->resolveTerminalConflict) {
            return;
        }

        $backgroundJob->update([
            'status' => BackgroundJobStatus::Running,
            'queue_uuid' => $this->job?->uuid(),
            'available_at' => null,
            'started_at' => $backgroundJob->started_at ?? now(),
        ]);

        $this->markStalledIfOverdue($backgroundJob->generation);

        try {
            $response = $client->retrieveGeneration((string) $backgroundJob->generation->provider_id);
        } catch (PixelforgeOutboundRateLimited $exception) {
            $this->waitForOutboundCapacity($backgroundJob, $exception->retryAfter);

            return;
        } catch (ConnectionException) {
            $this->recordProviderAttempt($backgroundJob);
            $this->retryRetrieval(
                $backgroundJob,
                'provider_reconciliation_unavailable',
                'The provider connection ended before a reconciliation response was received.',
            );

            return;
        }

        $this->recordProviderAttempt($backgroundJob);

        if (! $response->successful()) {
            $failure = SubmissionFailure::fromResponse($response);
            $this->retryRetrieval(
                $backgroundJob,
                $failure->code,
                "Pixelforge reconciliation returned HTTP {$response->status()} with provider code {$failure->code}.",
                $failure->retryAfter,
            );

            return;
        }

        DB::transaction(function () use ($backgroundJob, $merge, $response): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $merge->apply($generation, $response->json(), authoritative: $this->resolveTerminalConflict);

            $backgroundJob->refresh()->update([
                'status' => BackgroundJobStatus::Completed,
                'progress' => "Pixelforge returned HTTP {$response->status()} with provider status {$generation->status->value}.",
                'failure_code' => null,
                'failure_message' => null,
                'finished_at' => now(),
            ]);

            if (! $generation->status->isTerminal()) {
                self::schedule($generation, $this->nextDelay(), $this->poll + 1);
            }
        });
    }

    private function retryRetrieval(
        BackgroundJob $backgroundJob,
        string $failureCode,
        string $failureMessage,
        ?int $retryAfter = null,
    ): void {
        $delay = $retryAfter ?? $this->nextDelay();
        $backgroundJob->update([
            'status' => BackgroundJobStatus::Pending,
            'progress' => 'The provider response did not complete reconciliation. Another attempt is scheduled.',
            'failure_code' => $failureCode,
            'failure_message' => $failureMessage,
            'available_at' => now()->addSeconds($delay),
        ]);
        $this->release($delay);
    }

    private function markStalledIfOverdue(Generation $generation): void
    {
        $acceptedAt = $generation->accepted_at ?? $generation->submitted_at ?? $generation->created_at;

        if ($generation->status->isTerminal() || $generation->stalled || $acceptedAt->greaterThan(now()->subSeconds((int) config('pixelforge.reconciliation.stalled_after_seconds')))) {
            return;
        }

        $generation->update(['stalled' => true]);
        DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($generation));
    }

    private function nextDelay(): int
    {
        if ($this->poll === 0) {
            return (int) config('pixelforge.reconciliation.second_delay_seconds');
        }

        $jitter = (int) config('pixelforge.reconciliation.jitter_seconds');

        return (int) config('pixelforge.reconciliation.interval_seconds') + random_int(-$jitter, $jitter);
    }

    public function failed(?Throwable $exception): void
    {
        $backgroundJob = BackgroundJob::query()->with('generation')->findOrFail($this->backgroundJobId);
        $delay = $this->nextDelay();

        DB::transaction(function () use ($backgroundJob, $delay): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $backgroundJob->update([
                'status' => BackgroundJobStatus::Failed,
                'progress' => null,
                'failure_code' => 'provider_reconciliation_failed',
                'failure_message' => 'The authoritative provider retrieval did not complete successfully.',
                'available_at' => null,
                'failed_at' => now(),
                'finished_at' => now(),
            ]);

            if (! $generation->status->isTerminal()) {
                self::schedule($generation, $delay, $this->poll + 1);
            }
        });
    }
}
