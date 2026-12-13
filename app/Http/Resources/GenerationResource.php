<?php

namespace App\Http\Resources;

use App\Enums\GenerationStatus;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    public function __construct(mixed $resource, private bool $includeDiagnostics = false)
    {
        parent::__construct($resource);
    }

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
            'failure' => $this->publicFailure(),
            'can_retry' => $this->resource->isRetryEligible()
                && ($request->user()?->can('retry', $this->resource) ?? false),
            'diagnostics' => $this->when(
                $this->includeDiagnostics && ($request->user()?->can('viewDiagnostics', $this->resource) ?? false),
                fn (): array => $this->diagnostics(),
            ),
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

    /** @return array{type: string}|null */
    private function publicFailure(): ?array
    {
        $job = $this->latestBackgroundJob;
        $code = $job?->failure_code;

        if (! $this->status->isTerminal() && in_array($code, ['network_outcome_unknown', 'unexpected_submission_error'], true)) {
            return ['type' => 'ambiguous'];
        }

        if ($this->status !== GenerationStatus::Failed) {
            return null;
        }

        $type = match ($code ?? $this->provider_error_code) {
            'invalid_api_key' => 'service_unavailable',
            'content_policy_violation' => 'content_policy',
            'validation_failed' => 'invalid_request',
            'idempotency_key_reused' => 'submission_conflict',
            'daily_limit_exceeded' => 'daily_limit',
            'rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded', 'unexpected_provider_response' => 'provider_unavailable',
            default => 'generation_failed',
        };

        return ['type' => $type];
    }

    /** @return array<string, mixed> */
    private function diagnostics(): array
    {
        return [
            'owner' => [
                'name' => $this->user->name,
                'email' => $this->user->email,
            ],
            'provider_id' => $this->provider_id,
            'provider_error_code' => $this->provider_error_code,
            'webhook_events' => $this->webhookEvents
                ->map(fn (WebhookEvent $event): array => $this->webhookDiagnostic($event))
                ->values()
                ->all(),
            'unmatched_webhook_events' => WebhookEvent::query()
                ->whereNull('generation_id')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (WebhookEvent $event): array => $this->webhookDiagnostic($event))
                ->values()
                ->all(),
            'jobs' => $this->backgroundJobs->map(fn (BackgroundJob $job): array => [
                'type' => $job->type->value,
                'status' => $job->status->value,
                'queue_uuid' => $job->queue_uuid,
                'attempts' => $job->attempts,
                'progress' => $job->progress,
                'failure_code' => $job->failure_code,
                'failure_message' => $job->failure_message,
                'queued_at' => $job->queued_at->toJSON(),
                'available_at' => $job->available_at?->toJSON(),
                'started_at' => $job->started_at?->toJSON(),
                'last_attempt_at' => $job->last_attempt_at?->toJSON(),
                'finished_at' => $job->finished_at?->toJSON(),
                'failed_at' => $job->failed_at?->toJSON(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function webhookDiagnostic(WebhookEvent $event): array
    {
        return [
            'id' => $event->id,
            'provider_event_id' => $event->provider_event_id,
            'type' => $event->type,
            'processing_state' => $event->processing_state,
            'processing_error' => $event->processing_error,
            'delivery_attempt' => $event->delivery_attempt,
            'signature_timestamp' => $event->signature_timestamp->toJSON(),
            'received_at' => $event->received_at->toJSON(),
            'processed_at' => $event->processed_at?->toJSON(),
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
