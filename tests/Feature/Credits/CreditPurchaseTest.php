<?php

use App\Enums\CreditEntryKind;
use App\Models\CreditEntry;
use App\Models\User;
use App\Services\Credits\CreditBalanceService;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an authenticated user can confirm the configured credit pack at exact precision', function () {
    config()->set('credits.pack.amount', '12.345678912');
    $user = User::factory()->create();
    $purchaseUuid = 'f2a2a1f0-42f5-4f12-a2e0-25eebe83959e';

    actingAs($user)
        ->from(route('dashboard'))
        ->post(route('credit-purchases.store'), [
            'idempotency_uuid' => $purchaseUuid,
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('creditPurchase.idempotency_uuid', $purchaseUuid)
        ->assertInertiaFlash('creditPurchase.amount', '12.345678912')
        ->assertInertiaFlash('creditPurchase.duplicate', false)
        ->assertInertiaFlash('toast.type', 'success');

    $this->assertDatabaseHas('credit_entries', [
        'user_id' => $user->id,
        'generation_id' => null,
        'kind' => CreditEntryKind::Purchase->value,
        'amount' => '12.345678912',
        'idempotency_uuid' => $purchaseUuid,
    ]);
    expect(CreditEntry::query()->whereBelongsTo($user)->count())->toBe(1);
});

test('repeated purchase confirmations return the original entry and add credits once', function () {
    config()->set('credits.pack.amount', '12.345678912');
    $user = User::factory()->create();
    $purchaseUuid = 'b706ad2c-e65e-48aa-942b-06c9e226c8b4';

    actingAs($user)->post(route('credit-purchases.store'), [
        'idempotency_uuid' => $purchaseUuid,
    ])->assertInertiaFlash('creditPurchase.duplicate', false);

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('credit-purchases.store'), [
            'idempotency_uuid' => $purchaseUuid,
        ])
        ->assertRedirect(route('generations.create'))
        ->assertInertiaFlash('creditPurchase.idempotency_uuid', $purchaseUuid)
        ->assertInertiaFlash('creditPurchase.amount', '12.345678912')
        ->assertInertiaFlash('creditPurchase.duplicate', true)
        ->assertInertiaFlash('toast.message', 'This credit purchase was already added to your balance.');

    $this->assertDatabaseCount('credit_entries', 1);
    actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.purchased', '12.345678912')
            ->where('creditBalance.charged', '0.000000000')
            ->where('creditBalance.available', '12.345678912')
        );
});

test('purchase identities are scoped to their owner', function () {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();
    $purchaseUuid = 'dce06e5d-f2f9-4be2-b93b-5ac51f573035';

    actingAs($firstUser)->post(route('credit-purchases.store'), [
        'idempotency_uuid' => $purchaseUuid,
    ])->assertSessionHasNoErrors();
    actingAs($secondUser)->post(route('credit-purchases.store'), [
        'idempotency_uuid' => $purchaseUuid,
    ])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('credit_entries', 2);
    $this->assertDatabaseHas('credit_entries', ['user_id' => $firstUser->id, 'idempotency_uuid' => $purchaseUuid]);
    $this->assertDatabaseHas('credit_entries', ['user_id' => $secondUser->id, 'idempotency_uuid' => $purchaseUuid]);
});

test('guests cannot purchase credits and invalid identities are rejected safely', function () {
    $purchaseUuid = 'd3920f3c-c66e-4c6b-a45e-5c2f584183ad';

    $this->post(route('credit-purchases.store'), [
        'idempotency_uuid' => $purchaseUuid,
    ])->assertRedirect(route('login'));

    $user = User::factory()->create();
    actingAs($user)
        ->from(route('dashboard'))
        ->post(route('credit-purchases.store'), [
            'idempotency_uuid' => 'not-a-uuid',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors([
            'idempotency_uuid' => 'The idempotency uuid field must be a valid UUID.',
        ]);

    $this->assertDatabaseCount('credit_entries', 0);
});

test('concurrent purchase confirmations preserve identity and exact totals', function () {
    DB::connection()->commit();
    $user = User::factory()->create();
    $userId = $user->id;
    $firstUuid = '9cb56cb1-25b4-4ba0-a6e9-75fc79c2f38a';
    $secondUuid = 'b9f3942d-bd0a-497b-ad3d-352f9de975a7';

    try {
        $purchaseTasks = [];
        foreach ([$firstUuid, $firstUuid, $secondUuid, $secondUuid] as $purchaseUuid) {
            /** @var Closure $task */
            $task = Closure::bind(static function () use ($userId, $purchaseUuid): bool {
                return app(CreditBalanceService::class)
                    ->purchase(User::query()->findOrFail($userId), $purchaseUuid)['duplicate'];
            }, null, null);
            $purchaseTasks[] = $task;
        }

        $results = Concurrency::driver('process')->run($purchaseTasks, timeout: 20);

        sort($results);
        expect($results)->toBe([false, false, true, true]);
        $this->assertDatabaseCount('credit_entries', 2);
        actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('creditBalance.purchased', '50.000000000')
                ->where('creditBalance.available', '50.000000000')
            );
    } finally {
        DB::table('credit_entries')->where('user_id', $userId)->delete();
        DB::table('users')->where('id', $userId)->delete();
        DB::connection()->beginTransaction();
    }
});
