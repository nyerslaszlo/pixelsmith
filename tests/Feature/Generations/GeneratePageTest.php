<?php

use App\Models\Generation;
use App\Models\User;

use function Pest\Laravel\actingAs;

test('the retired generation pages are not routable', function () {
    $generation = Generation::factory()->create();
    $user = User::factory()->create();

    $this->get('/generate')->assertNotFound();
    $this->get('/generations')->assertStatus(405);
    $this->get('/generations/'.$generation->uuid)->assertNotFound();
    $this->get('/generations/'.$generation->uuid.'/retry')->assertStatus(405);

    actingAs($user)
        ->get('/generate')
        ->assertNotFound();
    $this->get('/generations')->assertStatus(405);
    $this->get('/generations/'.$generation->uuid)->assertNotFound();
    $this->get('/generations/'.$generation->uuid.'/retry')->assertStatus(405);
});
