<?php

namespace App\Jobs;

use App\Enums\BackgroundJobStatus;
use App\Enums\BackgroundJobType;
use App\Enums\GenerationStatus;
use App\Events\GenerationUpdated;
use App\Generations\MergeProviderGeneration;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeOutboundRateLimited;
use App\Pixelforge\SubmissionFailure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SubmitGeneration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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
            DB::afterCommit(fn () => GenerationUpdated::dispatch($backgroundJob->generation));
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
            DB::afterCommit(fn () => GenerationUpdated::dispatch($generation));
        });

        try {
            $response = $client->createGeneration($backgroundJob->generation);
        } catch (PixelforgeOutboundRateLimited $exception) {
            $this->waitForOutboundCapacity($backgroundJob, $exception->retryAfter);

            return;
        } catch (ConnectionException) {
            $this->recordProviderAttempt($backgroundJob);
            $this->retry($backgroundJob, SubmissionFailure::network());

            return;
        }

        $this->recordProviderAttempt($backgroundJob);

        if (! $response->accepted()) {
            $failure = SubmissionFailure::fromResponse($response);

            if ($failure->isTransient()) {
                $this->retry($backgroundJob, $failure);

                return;
            }

            $this->failSubmission($backgroundJob, $failure);

            return;
        }

        DB::transaction(function () use ($backgroundJob, $merge, $response): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $merge->apply($generation, $response->json());

            if (! $generation->status->isTerminal()) {
                ReconcileGeneration::schedule(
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
                DB::afterCommit(fn () => GenerationUpdated::dispatch($generation));
            }
        });
    }

    private function recordProviderAttempt(BackgroundJob $backgroundJob): void
    {
        $backgroundJob->update([
            'attempts' => $backgroundJob->attempts + 1,
            'last_attempt_at' => now(),
        ]);
    }

    private function waitForOutboundCapacity(BackgroundJob $backgroundJob, int $delay): void
    {
        $backgroundJob->update([
            'status' => BackgroundJobStatus::Pending,
            'progress' => 'Waiting for shared provider request capacity.',
            'failure_code' => 'application_outbound_limit',
            'failure_message' => 'The shared authenticated Pixelforge request limit was reached before the provider call.',
            'available_at' => now()->addSeconds($delay),
        ]);
        DB::afterCommit(fn () => GenerationUpdated::dispatch($backgroundJob->generation));

        $this->release($delay);
    }

    private function retry(BackgroundJob $backgroundJob, SubmissionFailure $failure): void
    {
        $maximumAttempts = (int) config('pixelforge.retries.maximum_attempts');

        if ($backgroundJob->attempts >= $maximumAttempts && ! $failure->ambiguous) {
            $this->failSubmission($backgroundJob, $failure);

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
                $generation->update(['stalled' => true]);
            }

            DB::afterCommit(fn () => GenerationUpdated::dispatch($generation));
        });

        $this->release($delay);
    }

    private function failSubmission(BackgroundJob $backgroundJob, SubmissionFailure $failure): void
    {
        DB::transaction(function () use ($backgroundJob, $failure): void {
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
                DB::afterCommit(fn () => GenerationUpdated::dispatch($generation));

                return;
            }

            $generation->update([
                'status' => GenerationStatus::Failed,
                'stalled' => false,
                'provider_error_code' => $failure->code === 'unexpected_provider_response' ? null : $failure->code,
                'usage' => null,
                'actual_provider_cost' => '0.000000000',
                'actual_user_charge' => '0.000000000',
                'completed_at' => now(),
            ]);
            DB::afterCommit(fn () => GenerationUpdated::dispatch($generation));
        });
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
                $generation->update(['stalled' => true]);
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

            DB::afterCommit(fn () => GenerationUpdated::dispatch($backgroundJob->generation));
        });

        Log::error('Generation submission job failed unexpectedly.', [
            'generation_id' => $backgroundJob->generation_id,
            'background_job_id' => $backgroundJob->id,
        ]);
    }
}
