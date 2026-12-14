<?php

use App\Enums\BackgroundJobStatus;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('Dashboard lists only owned generations with public quotes and current queued state', function () {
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
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->count('generations.data', 1)
            ->where('generations.data.0.uuid', $generation->uuid)
            ->where('generations.data.0.prompt', 'An owned lighthouse painting')
            ->where('generations.data.0.size', '1024x1024')
            ->where('generations.data.0.quality', 'medium')
            ->where('generations.data.0.reference_images', ['https://example.com/reference.png'])
            ->where('generations.data.0.quote.estimates.nominal.user_charge', '0.012375000')
            ->where('generations.data.0.job.status', 'pending')
            ->missing('generations.data.0.job.progress')
            ->missing('generations.data.0.user_id')
            ->missing('generations.data.0.submission_uuid')
            ->missing('generations.data.0.provider_id')
            ->missing('generations.data.0.job.failure_message')
            ->where('generations.data.0.prompt', fn (string $prompt): bool => $prompt !== $otherGeneration->prompt)
        );
});

test('Dashboard exposes public request quote result and job state to its owner', function () {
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
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('generations.data.0.uuid', $generation->uuid)
            ->where('generations.data.0.prompt', $generation->prompt)
            ->where('generations.data.0.reference_images', $generation->reference_images)
            ->where('generations.data.0.quote.estimates.nominal.provider_cost', '0.009900000')
            ->where('generations.data.0.image_url', 'https://pixelforge.example/signed.png')
            ->where('generations.data.0.actual_user_charge', '0.381887500')
            ->missing('generations.data.0.actual_provider_cost')
            ->where('generations.data.0.job.status', 'running')
            ->missing('generations.data.0.user_id')
            ->missing('generations.data.0.provider_id')
            ->missing('generations.data.0.submission_uuid')
            ->missing('generations.data.0.job.failure_message')
        );
});

test('Dashboard keeps each user generation list isolated even for administrators', function () {
    $admin = User::factory()->admin()->create();
    Generation::factory()->create();

    actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->count('generations.data', 0)
        );
});

test('Dashboard never embeds administrator diagnostics', function () {
    $admin = User::factory()->admin()->create();
    $generation = Generation::factory()->for($admin)->create([
        'provider_error_code' => 'internal_error',
    ]);
    BackgroundJob::factory()->for($generation)->for($admin)->create([
        'status' => BackgroundJobStatus::Failed,
        'failure_code' => 'provider_request_failed',
        'failure_message' => 'Sanitized submission failure',
    ]);

    actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->missing('generations.data.0.diagnostics')
            ->missing('generations.data.0.provider_error_code')
            ->missing('generations.data.0.job.failure_code')
            ->missing('generations.data.0.job.failure_message')
        );
});

test('guests are redirected from the Dashboard and diagnostics endpoint to login', function () {
    $generation = Generation::factory()->create();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->get(route('generations.diagnostics', $generation))->assertRedirect(route('login'));
});
