<?php

namespace App\Jobs;

use App\Enums\BackgroundJobStatus;
use App\Generations\MergeProviderGeneration;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconcileGeneration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $backgroundJobId) {}

    public function handle(PixelforgeClient $client, MergeProviderGeneration $merge): void
    {
        $backgroundJob = BackgroundJob::query()->with('generation')->findOrFail($this->backgroundJobId);

        if (in_array($backgroundJob->status, [BackgroundJobStatus::Completed, BackgroundJobStatus::Failed], true)) {
            return;
        }

        $backgroundJob->update([
            'status' => BackgroundJobStatus::Running,
            'queue_uuid' => $this->job?->uuid(),
            'attempts' => $this->attempts(),
            'started_at' => $backgroundJob->started_at ?? now(),
            'last_attempt_at' => now(),
        ]);

        $response = $client->retrieveGeneration((string) $backgroundJob->generation->provider_id);
        $response->throw();

        DB::transaction(function () use ($backgroundJob, $merge, $response): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $merge->apply($generation, $response->json(), authoritative: true);

            $backgroundJob->refresh()->update([
                'status' => BackgroundJobStatus::Completed,
                'finished_at' => now(),
            ]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        BackgroundJob::query()->whereKey($this->backgroundJobId)->update([
            'status' => BackgroundJobStatus::Failed->value,
            'failure_code' => 'provider_reconciliation_failed',
            'failure_message' => 'The authoritative provider retrieval did not complete successfully.',
            'failed_at' => now(),
            'finished_at' => now(),
        ]);
    }
}
