<?php

namespace Database\Factories;

use App\Models\CreditReservation;
use App\Models\Generation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreditReservation> */
class CreditReservationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'generation_id' => Generation::factory(),
            'user_id' => fn (array $attributes): int => Generation::query()->whereKey((int) $attributes['generation_id'])->firstOrFail()->user_id,
            'maximum_amount' => '0.025000000',
            'actual_amount' => null,
            'reserved_at' => now(),
            'settled_at' => null,
            'released_at' => null,
        ];
    }
}
