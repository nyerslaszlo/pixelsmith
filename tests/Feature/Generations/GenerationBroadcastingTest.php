<?php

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

test('user generation streams are private to their owner', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    authorizeGenerationChannel($owner, "private-users.{$owner->id}.generations")
        ->assertOk()
        ->assertJsonStructure(['auth']);
    authorizeGenerationChannel($otherUser, "private-users.{$owner->id}.generations")
        ->assertForbidden();
});
