<?php

namespace Database\Factories;

use App\Enums\WebhookProcessingState;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<WebhookEvent> */
class WebhookEventFactory extends Factory
{
    protected $model = WebhookEvent::class;

    /** @return array{provider_event_id: string, type: string, generation_id: null, payload: array{id: string, object: string, type: string, data: array{}}, signature_timestamp: CarbonImmutable, delivery_attempt: int, processing_state: WebhookProcessingState, processing_error: null, received_at: CarbonImmutable, processed_at: CarbonImmutable} */
    public function definition(): array
    {
        $eventId = 'evt_'.Str::lower(Str::random(20));

        return [
            'provider_event_id' => $eventId,
            'type' => 'ping',
            'generation_id' => null,
            'payload' => [
                'id' => $eventId,
                'object' => 'event',
                'type' => 'ping',
                'data' => [],
            ],
            'signature_timestamp' => now(),
            'delivery_attempt' => 1,
            'processing_state' => WebhookProcessingState::Processed,
            'processing_error' => null,
            'received_at' => now(),
            'processed_at' => now(),
        ];
    }

    public function failed(): self
    {
        return $this->state([
            'processing_state' => WebhookProcessingState::Failed,
            'processing_error' => 'The signed event could not be processed; provider retry is required.',
            'processed_at' => null,
        ]);
    }

    public function unknownGeneration(): self
    {
        return $this->state([
            'processing_state' => WebhookProcessingState::UnknownGeneration,
            'processing_error' => 'No local generation matches the provider identity or metadata.',
        ]);
    }

    public function terminalConflict(): self
    {
        return $this->state([
            'processing_state' => WebhookProcessingState::TerminalConflict,
            'processing_error' => 'The provider delivered a conflicting terminal state; authoritative retrieval was queued.',
        ]);
    }
}
