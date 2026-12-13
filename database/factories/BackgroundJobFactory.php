<?php

namespace Database\Factories;

use App\Enums\BackgroundJobStatus;
use App\Enums\BackgroundJobType;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BackgroundJob> */
class BackgroundJobFactory extends Factory
{
    protected $model = BackgroundJob::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'generation_id' => Generation::factory(),
            'user_id' => User::factory(),
            'type' => BackgroundJobType::Submission,
            'status' => BackgroundJobStatus::Pending,
            'attempts' => 0,
            'progress' => null,
            'queued_at' => now(),
        ];
    }
}
