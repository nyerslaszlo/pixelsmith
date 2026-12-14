<?php

namespace Database\Factories;

use App\Enums\CreditEntryKind;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CreditEntry>
 */
class CreditEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'generation_id' => null,
            'kind' => CreditEntryKind::Purchase,
            'amount' => '25.000000000',
            'idempotency_uuid' => Str::uuid()->toString(),
        ];
    }

    public function charge(Generation $generation, string $amount = '-0.010000000'): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'kind' => CreditEntryKind::Charge,
            'amount' => $amount,
            'idempotency_uuid' => null,
        ]);
    }

    public function chargeReversal(Generation $generation, string $amount = '0.010000000'): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'kind' => CreditEntryKind::ChargeReversal,
            'amount' => $amount,
            'idempotency_uuid' => null,
        ]);
    }
}
