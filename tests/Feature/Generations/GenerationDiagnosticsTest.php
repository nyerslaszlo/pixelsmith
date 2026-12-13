<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\GenerationStatus;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an administrator sees sanitized provider attempts and background job lifecycle diagnostics', function () {
    $this->freezeTime();
    $owner = User::factory()->create([
        'name' => 'Generation Owner',
        'email' => 'owner@example.com',
    ]);
    $generation = Generation::factory()->for($owner)->create([
        'provider_id' => 'gen_diagnostic_identifier',
        'provider_error_code' => 'overloaded',
        'actual_provider_cost' => '0.305510000',
    ]);
    $backgroundJob = BackgroundJob::factory()->for($generation)->for($owner)->create([
        'status' => BackgroundJobStatus::Failed,
        'queue_uuid' => 'e7dd2a5d-90ca-493b-a3fb-8bfa83180adb',
        'attempts' => 5,
        'failure_code' => 'overloaded',
        'failure_message' => 'Pixelforge rejected the submission with HTTP 503 and provider code overloaded.',
        'last_attempt_at' => now(),
        'failed_at' => now(),
        'finished_at' => now(),
    ]);

    actingAs(User::factory()->admin()->create())
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generations/Show')
            ->where('generation.diagnostics.owner.name', 'Generation Owner')
            ->where('generation.diagnostics.owner.email', 'owner@example.com')
            ->where('generation.diagnostics.provider_id', 'gen_diagnostic_identifier')
            ->where('generation.diagnostics.provider_error_code', 'overloaded')
            ->where('generation.diagnostics.actual_provider_cost', '0.305510000')
            ->missing('generation.actual_provider_cost')
            ->count('generation.diagnostics.jobs', 1)
            ->where('generation.diagnostics.jobs.0.status', 'failed')
            ->where('generation.diagnostics.jobs.0.queue_uuid', 'e7dd2a5d-90ca-493b-a3fb-8bfa83180adb')
            ->where('generation.diagnostics.jobs.0.attempts', 5)
            ->where('generation.diagnostics.jobs.0.failure_code', 'overloaded')
            ->where('generation.diagnostics.jobs.0.failure_message', 'Pixelforge rejected the submission with HTTP 503 and provider code overloaded.')
            ->where('generation.diagnostics.jobs.0.last_attempt_at', $backgroundJob->last_attempt_at?->toJSON())
            ->where('generation.diagnostics.jobs.0.failed_at', $backgroundJob->failed_at?->toJSON())
            ->where('generation.diagnostics.jobs.0.finished_at', $backgroundJob->finished_at?->toJSON())
        );
});

test('administrator diagnostics remain specific to Generation Detail', function () {
    $admin = User::factory()->admin()->create();
    $generation = Generation::factory()->for($admin)->create();
    BackgroundJob::factory()->for($generation)->for($admin)->create();

    actingAs($admin)
        ->get(route('generations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generations/Index')
            ->missing('generations.data.0.diagnostics')
        );
});

test('an owner receives an ambiguous remediation without technical diagnostics', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Queued,
        'stalled' => true,
        'provider_id' => 'gen_private_identifier',
        'provider_error_code' => 'private_provider_code',
    ]);
    BackgroundJob::factory()->for($generation)->for($user)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => 'network_outcome_unknown',
        'failure_message' => 'The HTTP connection ended before a provider response was received; the submission outcome is unknown.',
    ]);

    actingAs($user)
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertDontSee('network_outcome_unknown')
        ->assertDontSee('The HTTP connection ended')
        ->assertDontSee('gen_private_identifier')
        ->assertDontSee('private_provider_code')
        ->assertInertia(fn (Assert $page) => $page
            ->where('generation.failure.type', 'ambiguous')
            ->missing('generation.diagnostics')
            ->missing('generation.job.failure_code')
            ->missing('generation.job.failure_message')
        );
});

test('a failed generation exposes only its safe remediation classification', function (string $code, string $type) {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Failed,
        'provider_error_code' => $code,
    ]);
    BackgroundJob::factory()->for($generation)->for($user)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => $code,
        'failure_message' => 'Sanitized administrator-only technical details',
    ]);

    actingAs($user)
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertDontSee($code)
        ->assertDontSee('Sanitized administrator-only technical details')
        ->assertInertia(fn (Assert $page) => $page
            ->where('generation.failure.type', $type)
            ->missing('generation.diagnostics')
            ->missing('generation.job.failure_code')
            ->missing('generation.job.failure_message')
        );
})->with([
    'authentication' => ['invalid_api_key', 'service_unavailable'],
    'content policy' => ['content_policy_violation', 'content_policy'],
    'validation' => ['validation_failed', 'invalid_request'],
    'idempotency conflict' => ['idempotency_key_reused', 'submission_conflict'],
    'daily quota' => ['daily_limit_exceeded', 'daily_limit'],
    'request limit' => ['rate_limit_exceeded', 'provider_unavailable'],
    'concurrency limit' => ['concurrency_limit_exceeded', 'provider_unavailable'],
    'overload' => ['overloaded', 'provider_unavailable'],
]);
