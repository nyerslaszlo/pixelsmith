<?php

namespace App\Http\Resources;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'reference_images' => $this->reference_images,
            'status' => $this->status->value,
            'stalled' => $this->stalled,
            'quote' => [
                'rates' => $this->quote_rates,
                'markup_percentage' => $this->markup_percentage,
                'estimates' => [
                    'minimum' => $this->estimate('minimum'),
                    'nominal' => $this->estimate('nominal'),
                    'maximum' => $this->estimate('maximum'),
                ],
            ],
            'usage' => $this->usage,
            'actual_provider_cost' => $this->actual_provider_cost,
            'actual_user_charge' => $this->actual_user_charge,
            'image_url' => $this->image_url,
            'image_url_expires_at' => $this->image_url_expires_at?->toJSON(),
            'provider_created_at' => $this->provider_created_at?->toJSON(),
            'provider_started_at' => $this->provider_started_at?->toJSON(),
            'provider_completed_at' => $this->provider_completed_at?->toJSON(),
            'accepted_at' => $this->accepted_at?->toJSON(),
            'completed_at' => $this->completed_at?->toJSON(),
            'created_at' => $this->created_at->toJSON(),
            'retry_of_uuid' => $this->retryOf?->uuid,
            'job' => $this->latestBackgroundJob === null ? null : [
                'type' => $this->latestBackgroundJob->type->value,
                'status' => $this->latestBackgroundJob->status->value,
                'progress' => $this->latestBackgroundJob->progress,
                'queued_at' => $this->latestBackgroundJob->queued_at->toJSON(),
                'available_at' => $this->latestBackgroundJob->available_at?->toJSON(),
                'started_at' => $this->latestBackgroundJob->started_at?->toJSON(),
                'finished_at' => $this->latestBackgroundJob->finished_at?->toJSON(),
            ],
        ];
    }

    /** @return array{tokens: array<string, int>, provider_cost: string, user_charge: string} */
    private function estimate(string $estimate): array
    {
        return [
            'tokens' => $this->resource->getAttribute($estimate.'_tokens'),
            'provider_cost' => $this->resource->getAttribute($estimate.'_provider_cost'),
            'user_charge' => $this->resource->getAttribute($estimate.'_user_charge'),
        ];
    }
}
