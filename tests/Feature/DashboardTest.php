<?php

use App\Enums\GenerationStatus;
use App\Events\GenerationUpdatedEvent;
use App\Models\Generation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the dashboard refreshes the gallery and credit balance from the user live channel', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();

    $page = $response->viewData('page');
    $listeners = [[
        'channel' => [
            'name' => "users.{$user->id}.generations",
            'type' => 'private',
        ],
        'events' => [GenerationUpdatedEvent::class],
    ]];

    expect($page['liveProps'])
        ->toHaveKeys(['generations', 'creditBalance'])
        ->and($page['liveProps']['generations']['listeners'])->toBe($listeners)
        ->and($page['liveProps']['creditBalance']['listeners'])->toBe($listeners);
});

test('Dashboard shows useful recent status for only the current user generations', function () {
    $user = User::factory()->create();
    $processing = Generation::factory()->for($user)->create([
        'prompt' => 'An active lighthouse painting',
        'status' => GenerationStatus::Processing,
        'stalled' => true,
        'created_at' => '2026-01-01 10:00:00',
    ]);
    $failed = Generation::factory()->for($user)->create([
        'prompt' => 'A completed mountain painting',
        'status' => GenerationStatus::Failed,
        'actual_provider_cost' => '0.000000000',
        'actual_user_charge' => '0.000000000',
        'created_at' => '2026-01-02 10:00:00',
    ]);
    Generation::factory()->create([
        'prompt' => 'Another user private painting',
        'created_at' => '2026-01-03 10:00:00',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->count('generations.data', 2)
            ->where('generations.data.0.uuid', $failed->uuid)
            ->where('generations.data.0.status', 'failed')
            ->where('generations.data.0.actual_user_charge', '0.000000000')
            ->where('generations.data.1.uuid', $processing->uuid)
            ->where('generations.data.1.status', 'processing')
            ->where('generations.data.1.stalled', true)
            ->where('generations.data.1.prompt', 'An active lighthouse painting')
            ->missing('recentGenerations')
            ->missing('generations.data.0.user_id')
            ->missing('generations.data.0.submission_uuid')
        );
});
