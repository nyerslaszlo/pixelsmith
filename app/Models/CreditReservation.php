<?php

namespace App\Models;

use App\Enums\CreditReservationState;
use Database\Factories\CreditReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $generation_id
 * @property string $maximum_amount
 * @property string|null $actual_amount
 * @property CreditReservationState $state
 * @property Carbon $reserved_at
 * @property Carbon|null $settled_at
 * @property Carbon|null $released_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 * @property-read Generation $generation
 */
#[Fillable(['user_id', 'generation_id', 'maximum_amount', 'actual_amount', 'state', 'reserved_at', 'settled_at', 'released_at'])]
class CreditReservation extends Model
{
    /** @use HasFactory<CreditReservationFactory> */
    use HasFactory;

    protected $attributes = [
        'state' => CreditReservationState::Active->value,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'maximum_amount' => 'decimal:9',
            'actual_amount' => 'decimal:9',
            'state' => CreditReservationState::class,
            'reserved_at' => 'datetime',
            'settled_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
