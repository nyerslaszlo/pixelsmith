<?php

use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\QueryException;
use LogicException;

test('credit entries cannot be edited or deleted after insertion', function () {
    $entry = CreditEntry::factory()->create(['amount' => '1.000000001']);

    expect(fn () => $entry->update(['amount' => '2.000000000']))
        ->toThrow(LogicException::class, 'Credit entries are immutable.')
        ->and(fn () => $entry->delete())
        ->toThrow(LogicException::class, 'Credit entries are immutable.');

    $this->assertDatabaseHas('credit_entries', [
        'id' => $entry->id,
        'amount' => '1.000000001',
    ]);
});

test('PostgreSQL enforces one purchase for each user identity', function () {
    $user = User::factory()->create();
    $purchaseUuid = 'b292a185-8e2a-45a1-8353-c9c72975a4c1';
    CreditEntry::factory()->for($user)->create(['idempotency_uuid' => $purchaseUuid]);

    expect(fn () => CreditEntry::factory()->for($user)->create(['idempotency_uuid' => $purchaseUuid]))
        ->toThrow(QueryException::class, 'credit_entries_user_id_idempotency_uuid_unique');
});

test('PostgreSQL records an immutable charge and positive reversal for the same generation', function () {
    $generation = Generation::factory()->create();
    CreditEntry::factory()->charge($generation)->create();

    CreditEntry::factory()->chargeReversal($generation)->create();

    $this->assertDatabaseHas('credit_entries', [
        'generation_id' => $generation->id,
        'kind' => 'charge',
        'amount' => '-0.010000000',
    ]);
    $this->assertDatabaseHas('credit_entries', [
        'generation_id' => $generation->id,
        'kind' => 'charge_reversal',
        'amount' => '0.010000000',
    ]);
});
