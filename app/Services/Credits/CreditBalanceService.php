<?php

namespace App\Services\Credits;

use App\Enums\CreditEntryKind;
use App\Enums\CreditReservationState;
use App\Models\CreditEntry;
use App\Models\CreditReservation;
use App\Models\Generation;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditBalanceService
{
    /** @return array{entry: CreditEntry, duplicate: bool} */
    public function purchase(User $user, string $idempotencyUuid): array
    {
        return DB::transaction(function () use ($user, $idempotencyUuid): array {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $existing = CreditEntry::query()
                ->whereBelongsTo($user)
                ->where('idempotency_uuid', $idempotencyUuid)
                ->first();

            if ($existing instanceof CreditEntry) {
                return ['entry' => $existing, 'duplicate' => true];
            }

            $entry = CreditEntry::query()->create([
                'user_id' => $user->id,
                'generation_id' => null,
                'kind' => CreditEntryKind::Purchase,
                'amount' => $this->pack()['amount'],
                'idempotency_uuid' => $idempotencyUuid,
            ]);

            return ['entry' => $entry, 'duplicate' => false];
        });
    }

    /** @return array{name: string, amount: string} */
    public function pack(): array
    {
        /** @var string $name */
        $name = config('credits.pack.name', 'Credit pack');
        /** @var string $amount */
        $amount = config('credits.pack.amount', '25.000000000');

        return [
            'name' => $name,
            'amount' => $this->normalize($amount),
        ];
    }

    /** Create a maximum-charge hold inside the caller's per-user-locked transaction. */
    public function reserve(User $user, Generation $generation, string $maximumAmount): CreditReservation
    {
        $maximumAmount = $this->normalize($maximumAmount);
        $balance = $this->forUser($user);

        if (! $this->affords($balance, $maximumAmount)) {
            throw ValidationException::withMessages([
                'submission' => __('Your available credits (:available) do not cover the maximum estimated charge (:required). Buy credits or adjust your request, then obtain a fresh quote.', [
                    'available' => $balance->available,
                    'required' => $maximumAmount,
                ]),
            ]);
        }

        return CreditReservation::query()->create([
            'user_id' => $user->id,
            'generation_id' => $generation->id,
            'maximum_amount' => $maximumAmount,
            'state' => CreditReservationState::Active,
            'reserved_at' => now(),
        ]);
    }

    public function settle(Generation $generation, string $actualAmount): void
    {
        $this->reconcileTerminalTarget($generation, $this->normalize($actualAmount), CreditReservationState::Settled);
    }

    public function release(Generation $generation): void
    {
        $this->reconcileTerminalTarget($generation, '0.000000000', CreditReservationState::Released);
    }

    private function reconcileTerminalTarget(Generation $generation, string $targetAmount, CreditReservationState $targetState): void
    {
        User::query()->whereKey($generation->user_id)->lockForUpdate()->firstOrFail();
        $reservation = CreditReservation::query()
            ->whereBelongsTo($generation)
            ->lockForUpdate()
            ->first();

        if (! $reservation instanceof CreditReservation) {
            return;
        }

        $currentAmount = $this->chargedAmount($generation);
        $difference = BigDecimal::of($targetAmount)->minus($currentAmount);

        if ($difference->isPositive()) {
            CreditEntry::query()->create([
                'user_id' => $generation->user_id,
                'generation_id' => $generation->id,
                'kind' => CreditEntryKind::Charge,
                'amount' => '-'.$this->normalize((string) $difference),
                'idempotency_uuid' => null,
            ]);
        } elseif ($difference->isNegative()) {
            CreditEntry::query()->create([
                'user_id' => $generation->user_id,
                'generation_id' => $generation->id,
                'kind' => CreditEntryKind::ChargeReversal,
                'amount' => $this->normalize((string) $difference->negated()),
                'idempotency_uuid' => null,
            ]);
        }

        if ($difference->isZero()
            && $reservation->state === $targetState
            && $reservation->actual_amount === $targetAmount) {
            return;
        }

        $reservation->update($targetState === CreditReservationState::Settled
            ? [
                'actual_amount' => $targetAmount,
                'state' => CreditReservationState::Settled,
                'settled_at' => now(),
                'released_at' => now(),
            ]
            : [
                'actual_amount' => '0.000000000',
                'state' => CreditReservationState::Released,
                'settled_at' => null,
                'released_at' => now(),
            ]);
    }

    private function chargedAmount(Generation $generation): string
    {
        $amount = CreditEntry::query()
            ->whereBelongsTo($generation)
            ->whereIn('kind', [CreditEntryKind::Charge, CreditEntryKind::ChargeReversal])
            ->sum('amount');

        return $this->normalize((string) BigDecimal::of((string) $amount)->negated());
    }

    public function affords(CreditBalance $balance, string $requiredMaximum): bool
    {
        return BigDecimal::of($balance->available)
            ->isGreaterThanOrEqualTo(BigDecimal::of($requiredMaximum));
    }

    public function forUser(User $user): CreditBalance
    {
        $totals = CreditEntry::query()
            ->whereBelongsTo($user)
            ->selectRaw("COALESCE(SUM(amount) FILTER (WHERE kind = ?), '0.000000000') AS purchased", [CreditEntryKind::Purchase->value])
            ->selectRaw("COALESCE(-SUM(amount) FILTER (WHERE kind IN (?, ?)), '0.000000000') AS charged", [CreditEntryKind::Charge->value, CreditEntryKind::ChargeReversal->value])
            ->firstOrFail();

        /** @var string $purchased */
        $purchased = $totals->getAttribute('purchased');
        /** @var string $charged */
        $charged = $totals->getAttribute('charged');
        /** @var string|null $reserved */
        $reserved = CreditReservation::query()
            ->whereBelongsTo($user)
            ->where('state', CreditReservationState::Active)
            ->sum('maximum_amount');
        $reserved = $this->normalize((string) ($reserved ?? '0.000000000'));
        $available = BigDecimal::of($purchased)
            ->minus($charged)
            ->minus($reserved);

        return new CreditBalance(
            $this->normalize($purchased),
            $this->normalize($charged),
            $reserved,
            $this->normalize((string) $available),
        );
    }

    private function normalize(string $amount): string
    {
        return (string) BigDecimal::of($amount)->toScale(9, RoundingMode::Unnecessary);
    }
}
