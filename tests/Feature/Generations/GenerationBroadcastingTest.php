<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;

function authorizeGenerationChannel(User $user, string $channel): TestResponse
{
    config()->set('broadcasting.default', 'reverb');
    config()->set('broadcasting.connections.reverb.key', 'pixelsmith-test');
    config()->set('broadcasting.connections.reverb.secret', 'pixelsmith-test-secret');
    config()->set('broadcasting.connections.reverb.app_id', 'pixelsmith-test');
    require base_path('routes/channels.php');

    return actingAs($user)->post('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => $channel,
    ]);
}

test('owners and administrators can authorize a generation channel but other users cannot', function () {
    $owner = User::factory()->create();
    $generation = Generation::factory()->for($owner)->create();
    $otherUser = User::factory()->create();
    $administrator = User::factory()->admin()->create();

    authorizeGenerationChannel($owner, "private-generations.{$generation->uuid}")
        ->assertOk()
        ->assertJsonStructure(['auth']);
    authorizeGenerationChannel($otherUser, "private-generations.{$generation->uuid}")
        ->assertForbidden();
    authorizeGenerationChannel($administrator, "private-generations.{$generation->uuid}")
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('user generation streams are private to their owner', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    authorizeGenerationChannel($owner, "private-users.{$owner->id}.generations")
        ->assertOk()
        ->assertJsonStructure(['auth']);
    authorizeGenerationChannel($otherUser, "private-users.{$owner->id}.generations")
        ->assertForbidden();
});

test('only administrators can authorize the administrative generation stream', function () {
    $user = User::factory()->create();
    $administrator = User::factory()->admin()->create();

    authorizeGenerationChannel($user, 'private-admin.generations')->assertForbidden();
    authorizeGenerationChannel($administrator, 'private-admin.generations')
        ->assertOk()
        ->assertJsonStructure(['auth']);
});
