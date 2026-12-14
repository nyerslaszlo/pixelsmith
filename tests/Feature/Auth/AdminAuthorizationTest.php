<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware(['auth', 'can:admin,'.User::class])
        ->get('/_testing/admin-only', fn () => response()->noContent());
});

test('guests are redirected from admin actions to the login page', function () {
    $response = $this->get('/_testing/admin-only');

    $response->assertRedirect(route('login'));
});

test('normal users cannot access admin actions', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get('/_testing/admin-only');

    $response->assertForbidden();
});

test('administrators can access admin actions', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/_testing/admin-only');

    $response->assertNoContent();
});
