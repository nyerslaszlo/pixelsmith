<?php

use App\Enums\BackgroundJobStatus;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('History lists only owned generations with public quotes and current queued state', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'prompt' => 'An owned lighthouse painting',
    ]);
    BackgroundJob::factory()->for($generation)->for($user)->create([
        'status' => BackgroundJobStatus::Pending,
        'progress' => null,
    ]);
    $otherGeneration = Generation::factory()->create([
        'prompt' => 'Another user\'s private prompt',
    ]);

    actingAs($user)
        ->get(route('generations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generations/Index')
            ->count('generations.data', 1)
            ->where('generations.data.0.uuid', $generation->uuid)
            ->where('generations.data.0.prompt', 'An owned lighthouse painting')
            ->where('generations.data.0.size', '1024x1024')
            ->where('generations.data.0.quality', 'medium')
            ->where('generations.data.0.reference_images', ['https://example.com/reference.png'])
            ->where('generations.data.0.quote.estimates.nominal.user_charge', '0.012375000')
            ->where('generations.data.0.job.status', 'pending')
            ->where('generations.data.0.job.progress', null)
            ->missing('generations.data.0.user_id')
            ->missing('generations.data.0.submission_uuid')
            ->missing('generations.data.0.provider_id')
            ->missing('generations.data.0.job.failure_message')
            ->where('generations.data.0.prompt', fn (string $prompt): bool => $prompt !== $otherGeneration->prompt)
        );
});

test('Generation Detail exposes public request quote result and job state to its owner', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create([
        'provider_id' => 'gen_private_identifier',
        'submission_uuid' => '2db15a37-2a7e-4c53-bf62-90b2a95da47c',
        'image_url' => 'https://pixelforge.example/signed.png',
        'actual_provider_cost' => '0.305510000',
        'actual_user_charge' => '0.381887500',
    ]);
    BackgroundJob::factory()->for($generation)->for($user)->create([
        'status' => BackgroundJobStatus::Running,
        'failure_message' => 'Private diagnostic details',
    ]);

    actingAs($user)
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generations/Show')
            ->where('generation.uuid', $generation->uuid)
            ->where('generation.prompt', $generation->prompt)
            ->where('generation.reference_images', $generation->reference_images)
            ->where('generation.quote.estimates.nominal.provider_cost', '0.009900000')
            ->where('generation.image_url', 'https://pixelforge.example/signed.png')
            ->where('generation.actual_provider_cost', '0.305510000')
            ->where('generation.actual_user_charge', '0.381887500')
            ->where('generation.job.status', 'running')
            ->missing('generation.user_id')
            ->missing('generation.provider_id')
            ->missing('generation.submission_uuid')
            ->missing('generation.job.failure_message')
        );
});

test('Generation Detail hides another user\'s record but allows an administrator to view it', function () {
    $generation = Generation::factory()->create();

    actingAs(User::factory()->create())
        ->get(route('generations.show', $generation))
        ->assertNotFound();

    actingAs(User::factory()->admin()->create())
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generations/Show')
            ->where('generation.uuid', $generation->uuid)
        );
});

test('only administrators receive ownership job and webhook diagnostics', function () {
    $owner = User::factory()->create();
    $generation = Generation::factory()->for($owner)->create([
        'provider_error_code' => 'internal_error',
    ]);
    BackgroundJob::factory()->for($generation)->for($owner)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => 'provider_request_failed',
        'failure_message' => 'Sanitized submission failure',
    ]);
    WebhookEvent::create([
        'provider_event_id' => 'evt_admin_receipt',
        'type' => 'generation.failed',
        'generation_id' => $generation->id,
        'payload' => ['signature' => 'not-for-admin-props'],
        'signature_timestamp' => now(),
        'delivery_attempt' => 2,
        'processing_state' => 'terminal_conflict',
        'processing_error' => 'Sanitized webhook conflict',
        'received_at' => now(),
        'processed_at' => now(),
    ]);
    WebhookEvent::create([
        'provider_event_id' => 'evt_unknown_admin_receipt',
        'type' => 'generation.succeeded',
        'generation_id' => null,
        'payload' => ['data' => []],
        'signature_timestamp' => now(),
        'delivery_attempt' => 1,
        'processing_state' => 'unknown_generation',
        'processing_error' => 'Sanitized unknown generation',
        'received_at' => now(),
        'processed_at' => now(),
    ]);

    actingAs($owner)
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('generation.diagnostics')
            ->missing('generation.provider_error_code')
        );

    actingAs(User::factory()->admin()->create())
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('generation.diagnostics.owner.email', $owner->email)
            ->where('generation.diagnostics.provider_error_code', 'internal_error')
            ->where('generation.diagnostics.jobs.0.failure_code', 'provider_request_failed')
            ->where('generation.diagnostics.jobs.0.failure_message', 'Sanitized submission failure')
            ->where('generation.diagnostics.webhook_events.0.provider_event_id', 'evt_admin_receipt')
            ->where('generation.diagnostics.webhook_events.0.processing_state', 'terminal_conflict')
            ->where('generation.diagnostics.webhook_events.0.processing_error', 'Sanitized webhook conflict')
            ->missing('generation.diagnostics.webhook_events.0.payload')
            ->where('generation.diagnostics.unmatched_webhook_events.0.provider_event_id', 'evt_unknown_admin_receipt')
            ->where('generation.diagnostics.unmatched_webhook_events.0.processing_error', 'Sanitized unknown generation')
        );
});

test('guests are redirected from History and Generation Detail to login', function () {
    $generation = Generation::factory()->create();

    $this->get(route('generations.index'))->assertRedirect(route('login'));
    $this->get(route('generations.show', $generation))->assertRedirect(route('login'));
});
