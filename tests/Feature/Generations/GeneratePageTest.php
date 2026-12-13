<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('guests are redirected from Generate to login', function () {
    $this->get(route('generations.create'))->assertRedirect(route('login'));
});

test('authenticated users can view the Generate configuration', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('generations.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generate')
            ->where('sizes', ['1024x1024', '1536x1024', '1024x1536'])
            ->where('qualities', ['low', 'medium', 'high'])
            ->where('maximumReferenceImages', 4)
        );
});
