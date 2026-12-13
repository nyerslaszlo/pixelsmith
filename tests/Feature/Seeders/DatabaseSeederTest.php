<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

test('seeding requires the shared example password', function () {
    config()->set('seeding.example_user_password', null);

    expect(fn () => $this->seed(DatabaseSeeder::class))
        ->toThrow(InvalidArgumentException::class, 'SEED_EXAMPLE_USER_PASSWORD is required');

    $this->assertDatabaseCount('users', 0);
});

test('seeding creates exactly two verified configured accounts with normalized emails', function () {
    config()->set([
        'seeding.admin_email' => ' Admin@Example.COM ',
        'seeding.user_email' => ' User@Example.COM ',
        'seeding.example_user_password' => 'example-secret',
    ]);

    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'admin@example.com')->sole();
    $user = User::where('email', 'user@example.com')->sole();

    $this->assertDatabaseCount('users', 2);
    expect($admin->name)->toBe('Example Admin');
    expect($admin->role)->toBe(UserRole::Admin);
    expect($admin->email_verified_at)->not->toBeNull();
    expect(Hash::check('example-secret', $admin->password))->toBeTrue();
    expect($user->name)->toBe('Example User');
    expect($user->role)->toBe(UserRole::User);
    expect($user->email_verified_at)->not->toBeNull();
    expect(Hash::check('example-secret', $user->password))->toBeTrue();
});

test('re-running the seeder updates the same accounts with configured values', function () {
    config()->set([
        'seeding.admin_email' => 'admin@example.com',
        'seeding.user_email' => 'user@example.com',
        'seeding.example_user_password' => 'old-example-secret',
    ]);
    $this->seed(DatabaseSeeder::class);
    $admin = User::where('email', 'admin@example.com')->sole();
    $adminId = $admin->id;
    $admin->name = 'Outdated Admin';
    $admin->role = UserRole::User;
    $admin->email_verified_at = null;
    $admin->save();

    config()->set([
        'seeding.admin_email' => ' ADMIN@example.com ',
        'seeding.example_user_password' => 'new-example-secret',
    ]);
    $this->seed(DatabaseSeeder::class);

    $admin->refresh();
    $this->assertDatabaseCount('users', 2);
    expect($admin->id)->toBe($adminId);
    expect($admin->name)->toBe('Example Admin');
    expect($admin->role)->toBe(UserRole::Admin);
    expect($admin->email_verified_at)->not->toBeNull();
    expect(Hash::check('new-example-secret', $admin->password))->toBeTrue();
    expect(Hash::check('old-example-secret', $admin->password))->toBeFalse();
});

test('seeding rejects matching normalized account emails', function () {
    config()->set([
        'seeding.admin_email' => 'same@example.com',
        'seeding.user_email' => ' SAME@example.com ',
        'seeding.example_user_password' => 'example-secret',
    ]);

    expect(fn () => $this->seed(DatabaseSeeder::class))
        ->toThrow(InvalidArgumentException::class, 'SEED_ADMIN_EMAIL and SEED_USER_EMAIL must be different');

    $this->assertDatabaseCount('users', 0);
});
