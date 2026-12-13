<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $password = config('seeding.example_user_password');

        if (! is_string($password) || $password === '') {
            throw new InvalidArgumentException('SEED_EXAMPLE_USER_PASSWORD is required to seed the example accounts.');
        }

        $adminEmail = Str::lower(trim((string) config('seeding.admin_email')));
        $userEmail = Str::lower(trim((string) config('seeding.user_email')));

        if ($adminEmail === $userEmail) {
            throw new InvalidArgumentException('SEED_ADMIN_EMAIL and SEED_USER_EMAIL must be different.');
        }

        $this->seedAccount($adminEmail, 'Example Admin', UserRole::Admin, $password);
        $this->seedAccount($userEmail, 'Example User', UserRole::User, $password);
    }

    private function seedAccount(string $email, string $name, UserRole $role, string $password): void
    {
        $user = User::firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->role = $role;
        $user->password = $password;
        $user->email_verified_at = Carbon::now();
        $user->save();
    }
}
