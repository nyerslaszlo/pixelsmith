<?php

namespace App\Models;

use App\Services\Pricing\GenerationInput;
use App\Services\Pricing\GenerationQuote;
use Database\Factories\QuoteConfirmationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @phpstan-import-type QuoteArray from GenerationQuote
 *
 * @property int $id
 * @property string $token
 * @property int $user_id
 * @property string $input_hash
 * @property QuoteArray $quote
 * @property Carbon $expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 */
#[Fillable(['token', 'user_id', 'input_hash', 'quote', 'expires_at'])]
class QuoteConfirmation extends Model
{
    /** @use HasFactory<QuoteConfirmationFactory> */
    use HasFactory;

    public static function inputHash(GenerationInput $input): string
    {
        return hash('sha256', json_encode($input->toArray(), JSON_THROW_ON_ERROR));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quote' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
