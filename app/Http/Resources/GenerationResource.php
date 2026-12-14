<?php

namespace App\Http\Resources;

use App\Enums\GenerationStatus;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin Generation
 *
 * @phpstan-type EstimateArray array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}
 * @phpstan-type WebhookDiagnosticArray array{id: int, provider_event_id: string, type: string, processing_state: string, processing_error: string|null, delivery_attempt: int|null, signature_timestamp: string, received_at: string, processed_at: string|null}
 * @phpstan-type JobDiagnosticArray array{type: string, status: string, queue_uuid: string|null, attempts: int, progress: string|null, failure_code: string|null, failure_message: string|null, queued_at: string, available_at: string|null, started_at: string|null, last_attempt_at: string|null, finished_at: string|null, failed_at: string|null}
 * @phpstan-type DiagnosticsArray array{owner: array{name: string, email: string}|null, provider_id: string|null, provider_error_code: string|null, actual_provider_cost: string|null, webhook_events: array<int, WebhookDiagnosticArray>, unmatched_webhook_events: array<int, WebhookDiagnosticArray>, jobs: array<int, JobDiagnosticArray>}
 * @phpstan-type GenerationArray array{uuid: string, prompt: string, size: string, quality: string, reference_images: list<string>, status: string, stalled: bool, failure: array{type: string}|null, can_retry: bool, diagnostics: DiagnosticsArray|\Illuminate\Http\Resources\MissingValue, quote: array{rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, markup_percentage: string, estimates: array{minimum: EstimateArray, nominal: EstimateArray, maximum: EstimateArray}}, usage: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens?: int}|null, actual_user_charge: string|null, reservation: array{state: string, maximum_amount: string, actual_amount: string|null, reserved_at: string, settled_at: string|null, released_at: string|null}|null, image_url: string|null, image_url_expires_at: string|null, provider_created_at: string|null, provider_started_at: string|null, provider_completed_at: string|null, accepted_at: string|null, completed_at: string|null, created_at: string, retry_of_uuid: string|null, job: array{type: string, status: string, queued_at: string, available_at: string|null, started_at: string|null, finished_at: string|null}|null}
 */
class GenerationResource extends JsonResource
{
    /** @var Collection<int, WebhookEvent> */
    private Collection $unmatchedWebhookEvents;

    /** @param Collection<int, WebhookEvent>|null $unmatchedWebhookEvents */
    public function __construct(
        mixed $resource,
        private bool $includeDiagnostics = false,
        ?Collection $unmatchedWebhookEvents = null,
    ) {
        parent::__construct($resource);
        $this->unmatchedWebhookEvents = $unmatchedWebhookEvents ?? collect();
    }

    /** @return GenerationArray */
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
                $this->includeDiagnostics,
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
            'actual_user_charge' => $this->actual_user_charge,
            'reservation' => $this->relationLoaded('creditReservation') ? $this->reservation() : null,
            'image_url' => $this->image_url,
            'image_url_expires_at' => $this->image_url_expires_at?->toJSON(),
            'provider_created_at' => $this->provider_created_at?->toJSON(),
            'provider_started_at' => $this->provider_started_at?->toJSON(),
            'provider_completed_at' => $this->provider_completed_at?->toJSON(),
            'accepted_at' => $this->accepted_at?->toJSON(),
            'completed_at' => $this->completed_at?->toJSON(),
            'created_at' => $this->created_at->toJSON(),
            'retry_of_uuid' => $this->relationLoaded('retryOf') ? $this->retryOf?->uuid : null,
            'job' => $this->relationLoaded('latestBackgroundJob') ? $this->job() : null,
        ];
    }

    /** @return array{state: string, maximum_amount: string, actual_amount: string|null, reserved_at: string, settled_at: string|null, released_at: string|null}|null */
    private function reservation(): ?array
    {
        $reservation = $this->creditReservation;

        if ($reservation === null) {
            return null;
        }

        return [
            'state' => $reservation->state->value,
            'maximum_amount' => $reservation->maximum_amount,
            'actual_amount' => $reservation->actual_amount,
            'reserved_at' => $reservation->reserved_at->toJSON(),
            'settled_at' => $reservation->settled_at?->toJSON(),
            'released_at' => $reservation->released_at?->toJSON(),
        ];
    }

    /** @return array{type: string, status: string, queued_at: string, available_at: string|null, started_at: string|null, finished_at: string|null}|null */
    private function job(): ?array
    {
        $job = $this->latestBackgroundJob;

        if ($job === null) {
            return null;
        }

        return [
            'type' => $job->type->value,
            'status' => $job->status->value,
            'queued_at' => $job->queued_at->toJSON(),
            'available_at' => $job->available_at?->toJSON(),
            'started_at' => $job->started_at?->toJSON(),
            'finished_at' => $job->finished_at?->toJSON(),
        ];
    }

    /** @return array{type: string}|null */
    private function publicFailure(): ?array
    {
        $job = $this->relationLoaded('latestBackgroundJob') ? $this->latestBackgroundJob : null;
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

    /** @return DiagnosticsArray */
    private function diagnostics(): array
    {
        return [
            'owner' => $this->relationLoaded('user') ? [
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null,
            'provider_id' => $this->provider_id,
            'provider_error_code' => $this->provider_error_code,
            'actual_provider_cost' => $this->actual_provider_cost,
            'webhook_events' => $this->relationLoaded('webhookEvents')
                ? $this->webhookEvents
                    ->map(fn (WebhookEvent $event): array => $this->webhookDiagnostic($event))
                    ->values()
                    ->all()
                : [],
            'unmatched_webhook_events' => $this->unmatchedWebhookEvents
                ->map(fn (WebhookEvent $event): array => $this->webhookDiagnostic($event))
                ->values()
                ->all(),
            'jobs' => $this->relationLoaded('backgroundJobs') ? $this->backgroundJobs->map(fn (BackgroundJob $job): array => [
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
            ])->values()->all() : [],
        ];
    }

    /** @return WebhookDiagnosticArray */
    private function webhookDiagnostic(WebhookEvent $event): array
    {
        return [
            'id' => $event->id,
            'provider_event_id' => $event->provider_event_id,
            'type' => $event->type,
            'processing_state' => $event->processing_state->value,
            'processing_error' => $event->processing_error,
            'delivery_attempt' => $event->delivery_attempt,
            'signature_timestamp' => $event->signature_timestamp->toJSON(),
            'received_at' => $event->received_at->toJSON(),
            'processed_at' => $event->processed_at?->toJSON(),
        ];
    }

    /** @return EstimateArray */
    private function estimate(string $estimate): array
    {
        /** @var array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int} $tokens */
        $tokens = $this->resource->getAttribute($estimate.'_tokens');

        return [
            'tokens' => $tokens,
            'provider_cost' => $this->resource->getAttribute($estimate.'_provider_cost'),
            'user_charge' => $this->resource->getAttribute($estimate.'_user_charge'),
        ];
    }
}
