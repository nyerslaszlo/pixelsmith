<?php

namespace App\Jobs\Concerns;

use App\Enums\BackgroundJobStatus;
use App\Events\GenerationUpdatedEvent;
use App\Models\BackgroundJob;
use Illuminate\Support\Facades\DB;

trait InteractsWithPixelforgeJobs
{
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
        DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($backgroundJob->generation));

        $this->release($delay);
    }
}
