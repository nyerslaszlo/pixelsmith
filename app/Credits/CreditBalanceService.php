<?php

namespace App\Credits;

use App\Enums\CreditEntryKind;
use App\Models\CreditEntry;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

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

    public function forUser(User $user): CreditBalance
    {
        $totals = CreditEntry::query()
            ->whereBelongsTo($user)
            ->selectRaw("COALESCE(SUM(amount) FILTER (WHERE kind = ?), '0.000000000') AS purchased", [CreditEntryKind::Purchase->value])
            ->selectRaw("COALESCE(-SUM(amount) FILTER (WHERE kind = ?), '0.000000000') AS charged", [CreditEntryKind::Charge->value])
            ->firstOrFail();

        /** @var string $purchased */
        $purchased = $totals->getAttribute('purchased');
        /** @var string $charged */
        $charged = $totals->getAttribute('charged');
        $reserved = '0.000000000';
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
