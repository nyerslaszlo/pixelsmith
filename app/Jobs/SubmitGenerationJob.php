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
use Illuminate\Support\Facades\Log;
use Throwable;

class SubmitGenerationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithPixelforgeJobs, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 0;

    public int $maxExceptions = 1;

    public function __construct(public int $backgroundJobId) {}

    public function handle(PixelforgeClient $client, MergeProviderGeneration $merge): void
    {
        $backgroundJob = BackgroundJob::query()->with('generation')->findOrFail($this->backgroundJobId);

        if (in_array($backgroundJob->status, [BackgroundJobStatus::Completed, BackgroundJobStatus::Failed], true)) {
            return;
        }

        if (! $backgroundJob->generation->status->isTerminal() && ! $this->hasCapacity($backgroundJob->generation)) {
            $delay = (int) config('pixelforge.limits.capacity_delay_seconds');
            $backgroundJob->update([
                'status' => BackgroundJobStatus::Pending,
                'queue_uuid' => $this->job?->uuid(),
                'available_at' => now()->addSeconds($delay),
            ]);
            DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($backgroundJob->generation));
            $this->release($delay);

            return;
        }

        DB::transaction(function () use ($backgroundJob): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $backgroundJob->update([
                'status' => BackgroundJobStatus::Running,
                'queue_uuid' => $this->job?->uuid(),
                'available_at' => null,
                'started_at' => $backgroundJob->started_at ?? now(),
            ]);
            $generation->update([
                'submitted_at' => $generation->submitted_at ?? now(),
            ]);
            DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($generation));
        });

        try {
            $response = $client->createGeneration($backgroundJob->generation);
        } catch (PixelforgeOutboundRateLimited $exception) {
            $this->waitForOutboundCapacity($backgroundJob, $exception->retryAfter);

            return;
        } catch (ConnectionException) {
            $this->recordProviderAttempt($backgroundJob);
            $this->retry($backgroundJob, SubmissionFailure::network(), $merge);

            return;
        }

        $this->recordProviderAttempt($backgroundJob);

        if (! $response->accepted()) {
            $failure = SubmissionFailure::fromResponse($response);

            if ($failure->isTransient()) {
                $this->retry($backgroundJob, $failure, $merge);

                return;
            }

            $this->failSubmission($backgroundJob, $failure, $merge);

            return;
        }

        DB::transaction(function () use ($backgroundJob, $merge, $response): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $merge->apply($generation, $response->json());

            if (! $generation->status->isTerminal()) {
                ReconcileGenerationJob::schedule(
                    $generation,
                    (int) config('pixelforge.reconciliation.initial_delay_seconds'),
                );
            }

            $backgroundJob->refresh()->update([
                'status' => BackgroundJobStatus::Completed,
                'progress' => null,
                'finished_at' => now(),
            ]);

            if (! $generation->wasChanged()) {
                DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($generation));
            }
        });
    }

    private function retry(BackgroundJob $backgroundJob, SubmissionFailure $failure, MergeProviderGeneration $merge): void
    {
        $maximumAttempts = (int) config('pixelforge.retries.maximum_attempts');

        if ($backgroundJob->attempts >= $maximumAttempts && ! $failure->ambiguous) {
            $this->failSubmission($backgroundJob, $failure, $merge);

            return;
        }

        if ($failure->ambiguous && $backgroundJob->attempts >= $maximumAttempts) {
            $delay = (int) config('pixelforge.reconciliation.interval_seconds');
        } else {
            $backoff = (int) config('pixelforge.retries.backoff_seconds') * (2 ** ($backgroundJob->attempts - 1));
            $delay = max($backoff, $failure->retryAfter ?? 0);
        }
        DB::transaction(function () use ($backgroundJob, $failure, $delay): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $backgroundJob->update([
                'status' => BackgroundJobStatus::Pending,
                'progress' => "Submission attempt {$backgroundJob->attempts} did not complete. Another attempt is scheduled.",
                'failure_code' => $failure->code,
                'failure_message' => $failure->technicalMessage,
                'available_at' => now()->addSeconds($delay),
            ]);

            if ($failure->ambiguous && ! $generation->status->isTerminal()) {
                $generation->update(['stalled' => $this->isStalled($generation)]);
            }

            DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($generation));
        });

        $this->release($delay);
    }

    private function failSubmission(BackgroundJob $backgroundJob, SubmissionFailure $failure, MergeProviderGeneration $merge): void
    {
        DB::transaction(function () use ($backgroundJob, $failure, $merge): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $backgroundJob->update([
                'status' => BackgroundJobStatus::Failed,
                'progress' => null,
                'failure_code' => $failure->code,
                'failure_message' => $failure->technicalMessage,
                'available_at' => null,
                'failed_at' => now(),
                'finished_at' => now(),
            ]);

            if ($generation->status->isTerminal()) {
                DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($generation));

                return;
            }

            $merge->fail($generation, $failure->code);
        });
    }

    private function isStalled(Generation $generation): bool
    {
        $attemptedAt = $generation->accepted_at ?? $generation->submitted_at ?? $generation->created_at;

        return $attemptedAt->lessThanOrEqualTo(
            now()->subSeconds((int) config('pixelforge.reconciliation.stalled_after_seconds')),
        );
    }

    private function hasCapacity(Generation $generation): bool
    {
        $maximum = (int) config('pixelforge.limits.active_per_application');

        $activePosition = Generation::query()
            ->active()
            ->where('id', '<=', $generation->id)
            ->count();

        return $activePosition <= $maximum;
    }

    public function failed(?Throwable $exception): void
    {
        $backgroundJob = BackgroundJob::query()->with('generation')->findOrFail($this->backgroundJobId);

        DB::transaction(function () use ($backgroundJob): void {
            $backgroundJob->update([
                'status' => BackgroundJobStatus::Failed,
                'progress' => null,
                'failure_code' => 'unexpected_submission_error',
                'failure_message' => 'The submission job stopped because of an unexpected application or transport error.',
                'available_at' => null,
                'failed_at' => now(),
                'finished_at' => now(),
            ]);

            if (! $backgroundJob->generation->status->isTerminal()) {
                $generation = $backgroundJob->generation;
                $generation->update(['stalled' => $this->isStalled($generation)]);
                $delay = (int) config('pixelforge.reconciliation.interval_seconds');
                $recovery = $generation->backgroundJobs()->create([
                    'user_id' => $generation->user_id,
                    'type' => BackgroundJobType::Submission,
                    'progress' => 'Recovery is scheduled with the original provider idempotency key.',
                    'failure_code' => 'unexpected_submission_error',
                    'failure_message' => 'The previous submission job stopped before the provider outcome was known.',
                    'queued_at' => now(),
                    'available_at' => now()->addSeconds($delay),
                ]);
                DB::afterCommit(fn () => self::dispatch($recovery->id)->delay($delay));
            }

            DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($backgroundJob->generation));
        });

        Log::error('Generation submission job failed unexpectedly.', [
            'generation_id' => $backgroundJob->generation_id,
            'background_job_id' => $backgroundJob->id,
        ]);
    }
}
