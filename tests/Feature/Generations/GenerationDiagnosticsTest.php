<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\GenerationStatus;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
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
    WebhookEvent::factory()->for($generation)->terminalConflict()->create([
        'provider_event_id' => 'evt_admin_receipt',
        'type' => 'generation.failed',
        'payload' => ['signature' => 'not-for-admin-props'],
        'delivery_attempt' => 2,
        'processing_error' => 'Sanitized webhook conflict',
    ]);
    WebhookEvent::factory()->unknownGeneration()->create([
        'provider_event_id' => 'evt_unknown_admin_receipt',
        'type' => 'generation.succeeded',
        'payload' => ['data' => []],
        'processing_error' => 'Sanitized unknown generation',
    ]);

    actingAs(User::factory()->admin()->create())
        ->getJson(route('generations.diagnostics', $generation))
        ->assertOk()
        ->assertJsonPath('generation.diagnostics.owner.name', 'Generation Owner')
        ->assertJsonPath('generation.diagnostics.owner.email', 'owner@example.com')
        ->assertJsonPath('generation.diagnostics.provider_id', 'gen_diagnostic_identifier')
        ->assertJsonPath('generation.diagnostics.provider_error_code', 'overloaded')
        ->assertJsonPath('generation.diagnostics.actual_provider_cost', '0.305510000')
        ->assertJsonMissingPath('generation.actual_provider_cost')
        ->assertJsonCount(1, 'generation.diagnostics.jobs')
        ->assertJsonPath('generation.diagnostics.jobs.0.status', 'failed')
        ->assertJsonPath('generation.diagnostics.jobs.0.queue_uuid', 'e7dd2a5d-90ca-493b-a3fb-8bfa83180adb')
        ->assertJsonPath('generation.diagnostics.jobs.0.attempts', 5)
        ->assertJsonPath('generation.diagnostics.jobs.0.failure_code', 'overloaded')
        ->assertJsonPath('generation.diagnostics.jobs.0.failure_message', 'Pixelforge rejected the submission with HTTP 503 and provider code overloaded.')
        ->assertJsonPath('generation.diagnostics.jobs.0.last_attempt_at', $backgroundJob->last_attempt_at?->toJSON())
        ->assertJsonPath('generation.diagnostics.jobs.0.failed_at', $backgroundJob->failed_at?->toJSON())
        ->assertJsonPath('generation.diagnostics.jobs.0.finished_at', $backgroundJob->finished_at?->toJSON())
        ->assertJsonPath('generation.diagnostics.webhook_events.0.provider_event_id', 'evt_admin_receipt')
        ->assertJsonPath('generation.diagnostics.webhook_events.0.processing_state', 'terminal_conflict')
        ->assertJsonPath('generation.diagnostics.webhook_events.0.processing_error', 'Sanitized webhook conflict')
        ->assertJsonMissingPath('generation.diagnostics.webhook_events.0.payload')
        ->assertJsonPath('generation.diagnostics.unmatched_webhook_events.0.provider_event_id', 'evt_unknown_admin_receipt')
        ->assertJsonPath('generation.diagnostics.unmatched_webhook_events.0.processing_error', 'Sanitized unknown generation');
});

test('owners cannot fetch administrator diagnostics', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create();

    actingAs($user)
        ->getJson(route('generations.diagnostics', $generation))
        ->assertForbidden();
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
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('network_outcome_unknown')
        ->assertDontSee('The HTTP connection ended')
        ->assertDontSee('gen_private_identifier')
        ->assertDontSee('private_provider_code')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.failure.type', 'ambiguous')
            ->missing('generations.data.0.diagnostics')
            ->missing('generations.data.0.job.failure_code')
            ->missing('generations.data.0.job.failure_message')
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
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee($code)
        ->assertDontSee('Sanitized administrator-only technical details')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.failure.type', $type)
            ->missing('generations.data.0.diagnostics')
            ->missing('generations.data.0.job.failure_code')
            ->missing('generations.data.0.job.failure_message')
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
