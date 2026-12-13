<?php

namespace App\Models;

use App\Enums\WebhookProcessingState;
use Database\Factories\WebhookEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $provider_event_id
 * @property string $type
 * @property int|null $generation_id
 * @property array{id: string, type: string, object?: string, created_at?: string, data?: array{object?: array{id?: string, status?: string}}} $payload
 * @property Carbon $signature_timestamp
 * @property int|null $delivery_attempt
 * @property WebhookProcessingState $processing_state
 * @property string|null $processing_error
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Generation|null $generation
 */
#[Fillable([
    'provider_event_id', 'type', 'generation_id', 'payload', 'signature_timestamp',
    'delivery_attempt', 'processing_state', 'processing_error', 'received_at', 'processed_at',
])]
class WebhookEvent extends Model
{
    /** @use HasFactory<WebhookEventFactory> */
    use HasFactory;

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processing_state' => WebhookProcessingState::class,
            'signature_timestamp' => 'datetime',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
