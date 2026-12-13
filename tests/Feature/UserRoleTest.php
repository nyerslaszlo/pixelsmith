<?php

use App\Enums\UserRole;
use App\Models\User;

test('admin role cannot be mass assigned', function () {
    $user = User::create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'role' => UserRole::Admin,
    ]);

    expect($user->refresh()->role)->toBe(UserRole::User);
});
