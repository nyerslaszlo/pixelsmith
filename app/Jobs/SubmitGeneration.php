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

class SubmitGeneration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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
                'attempts' => $this->attempts(),
                'available_at' => now()->addSeconds($delay),
            ]);
            $this->release($delay);

            return;
        }

        $backgroundJob->update([
            'status' => BackgroundJobStatus::Running,
            'queue_uuid' => $this->job?->uuid(),
            'attempts' => $this->attempts(),
            'available_at' => null,
            'started_at' => $backgroundJob->started_at ?? now(),
        ]);
        $backgroundJob->generation->update([
            'submitted_at' => $backgroundJob->generation->submitted_at ?? now(),
        ]);

        $response = $client->createGeneration($backgroundJob->generation);

        if (! $response->accepted()) {
            $response->throw();
        }

        DB::transaction(function () use ($backgroundJob, $merge, $response): void {
            $generation = Generation::query()
                ->whereKey($backgroundJob->generation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $merge->apply($generation, $response->json());

            $backgroundJob->refresh()->update([
                'status' => BackgroundJobStatus::Completed,
                'finished_at' => now(),
            ]);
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
        BackgroundJob::query()->whereKey($this->backgroundJobId)->update([
            'status' => BackgroundJobStatus::Failed->value,
            'failure_code' => 'provider_request_failed',
            'failure_message' => 'The provider request did not complete successfully.',
            'failed_at' => now(),
            'finished_at' => now(),
        ]);
    }
}
