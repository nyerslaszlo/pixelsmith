<?php

namespace App\Models;

use App\Enums\CreditEntryKind;
use Database\Factories\CreditEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $generation_id
 * @property CreditEntryKind $kind
 * @property string $amount
 * @property string|null $idempotency_uuid
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 * @property-read Generation|null $generation
 */
#[Fillable(['user_id', 'generation_id', 'kind', 'amount', 'idempotency_uuid'])]
class CreditEntry extends Model
{
    /** @use HasFactory<CreditEntryFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Credit entries are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Credit entries are immutable.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => CreditEntryKind::class,
            'amount' => 'decimal:9',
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
