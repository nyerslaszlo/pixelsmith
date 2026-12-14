<?php

use App\Enums\GenerationStatus;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a new user starts with an exact zero credit balance', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('creditBalance.purchased', '0.000000000')
            ->where('creditBalance.charged', '0.000000000')
            ->where('creditBalance.reserved', '0.000000000')
            ->where('creditBalance.available', '0.000000000')
        );
});

test('Generate exposes only the current user balance and the configured credit pack', function () {
    $user = User::factory()->create();
    CreditEntry::factory()->for($user)->create(['amount' => '1.234567891']);
    CreditEntry::factory()->create(['amount' => '99.999999999']);

    actingAs($user)
        ->get(route('generations.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Generate')
            ->where('creditBalance.purchased', '1.234567891')
            ->where('creditBalance.charged', '0.000000000')
            ->where('creditBalance.reserved', '0.000000000')
            ->where('creditBalance.available', '1.234567891')
            ->where('creditPack.name', 'Creator pack')
            ->where('creditPack.amount', '25.000000000')
        );
});

test('available credits use exact purchased and charged entries at nine decimal places', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create();
    CreditEntry::factory()->for($user)->create(['amount' => '10.000000001']);
    CreditEntry::factory()->for($user)->create(['amount' => '2.345678902']);
    CreditEntry::factory()->charge($generation, '-0.123456789')->create();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.purchased', '12.345678903')
            ->where('creditBalance.charged', '0.123456789')
            ->where('creditBalance.available', '12.222222114')
        );
});

test('historical generations do not create retroactive balance charges or opening purchases', function () {
    $user = User::factory()->create();
    Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Succeeded,
        'actual_provider_cost' => '5.000000000',
        'actual_user_charge' => '6.250000000',
        'created_at' => '2026-01-01 00:00:00',
    ]);

    actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.purchased', '0.000000000')
            ->where('creditBalance.charged', '0.000000000')
            ->where('creditBalance.available', '0.000000000')
        );
    $this->assertDatabaseCount('credit_entries', 0);
});
