<?php

namespace App\Services\Generations;

use App\Enums\GenerationStatus;
use App\Enums\WebhookProcessingState;
use App\Jobs\ReconcileGenerationJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnexpectedValueException;

/**
 * @phpstan-import-type ProviderGenerationInput from MergeProviderGeneration
 *
 * @phpstan-type ProviderEvent array{id: string, type: string, object?: string, created_at?: string, data?: array{object?: ProviderGenerationInput}}
 */
class ProcessPixelforgeWebhook
{
    public function __construct(private MergeProviderGeneration $merge) {}

    /**
     * @param  ProviderEvent  $event
     */
    public function process(array $event, int $signatureTimestamp, ?int $deliveryAttempt): WebhookEvent
    {
        $existing = WebhookEvent::query()
            ->where('provider_event_id', $event['id'])
            ->first();

        if ($existing !== null && $existing->processing_state !== WebhookProcessingState::Failed) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($event, $signatureTimestamp, $deliveryAttempt): WebhookEvent {
                $receipt = WebhookEvent::query()
                    ->where('provider_event_id', $event['id'])
                    ->lockForUpdate()
                    ->first();

                if ($receipt !== null && $receipt->processing_state !== WebhookProcessingState::Failed) {
                    return $receipt;
                }

                if ($event['type'] === 'ping') {
                    return $this->record($event, $signatureTimestamp, $deliveryAttempt, $receipt);
                }

                $object = $event['data']['object'] ?? null;

                if (! is_array($object) || ! is_string($object['id'] ?? null)) {
                    throw new UnexpectedValueException('The provider generation object is malformed.');
                }

                $generation = $this->findGeneration($object, lock: true);

                if ($generation === null) {
                    return $this->record(
                        $event,
                        $signatureTimestamp,
                        $deliveryAttempt,
                        $receipt,
                        processingState: WebhookProcessingState::UnknownGeneration,
                        processingError: 'No local generation matches the provider identity or metadata.',
                    );
                }

                $incoming = GenerationStatus::tryFrom($object['status'] ?? null);

                if ($incoming?->isTerminal()
                    && $generation->status->isTerminal()
                    && $incoming !== $generation->status) {
                    $receipt = $this->record(
                        $event,
                        $signatureTimestamp,
                        $deliveryAttempt,
                        $receipt,
                        $generation,
                        processingState: WebhookProcessingState::TerminalConflict,
                        processingError: 'The provider delivered a conflicting terminal state; authoritative retrieval was queued.',
                    );
                    ReconcileGenerationJob::schedule($generation, 0, resolveTerminalConflict: true);

                    return $receipt;
                }

                $receipt = $this->record($event, $signatureTimestamp, $deliveryAttempt, $receipt, $generation);
                $this->merge->apply($generation, $object);

                return $receipt;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505'
                && str_contains($exception->getMessage(), 'webhook_events_provider_event_id_unique')) {
                $existing = WebhookEvent::query()
                    ->where('provider_event_id', $event['id'])
                    ->firstOrFail();

                if ($existing->processing_state !== WebhookProcessingState::Failed) {
                    return $existing;
                }
            }

            $this->recordFailure($event, $signatureTimestamp, $deliveryAttempt);

            throw $exception;
        } catch (Throwable $exception) {
            $this->recordFailure($event, $signatureTimestamp, $deliveryAttempt);

            throw $exception;
        }
    }

    /**
     * @param  ProviderEvent  $event
     */
    private function record(
        array $event,
        int $signatureTimestamp,
        ?int $deliveryAttempt,
        ?WebhookEvent $receipt,
        ?Generation $generation = null,
        WebhookProcessingState $processingState = WebhookProcessingState::Processed,
        ?string $processingError = null,
    ): WebhookEvent {
        /** @var ProviderEvent $payload */
        $payload = $this->sanitizeValue($event);
        $attributes = [
            'provider_event_id' => $event['id'],
            'type' => $event['type'],
            'generation_id' => $generation?->id,
            'payload' => $payload,
            'signature_timestamp' => Carbon::createFromTimestampUTC($signatureTimestamp),
            'delivery_attempt' => $deliveryAttempt,
            'processing_state' => $processingState,
            'processing_error' => $processingError,
            'received_at' => now(),
            'processed_at' => now(),
        ];

        if ($receipt !== null) {
            $receipt->update($attributes);

            return $receipt;
        }

        return WebhookEvent::create($attributes);
    }

    /**
     * @param  ProviderEvent  $event
     */
    private function recordFailure(array $event, int $signatureTimestamp, ?int $deliveryAttempt): void
    {
        $object = $event['data']['object'] ?? null;
        $generation = is_array($object) ? $this->findGeneration($object) : null;

        /** @var ProviderEvent $payload */
        $payload = $this->sanitizeValue($event);
        WebhookEvent::query()->updateOrCreate([
            'provider_event_id' => $event['id'],
        ], [
            'type' => $event['type'],
            'generation_id' => $generation?->id,
            'payload' => $payload,
            'signature_timestamp' => Carbon::createFromTimestampUTC($signatureTimestamp),
            'delivery_attempt' => $deliveryAttempt,
            'processing_state' => WebhookProcessingState::Failed,
            'processing_error' => 'The signed event could not be processed; provider retry is required.',
            'received_at' => now(),
            'processed_at' => null,
        ]);
    }

    /**
     * @param  array{id?: string, metadata?: array{pixelsmith_generation_uuid?: string}}  $object
     */
    private function findGeneration(array $object, bool $lock = false): ?Generation
    {
        $generation = null;
        $providerId = $object['id'] ?? null;

        if (is_string($providerId)) {
            $generation = Generation::query()
                ->where('provider_id', $providerId)
                ->when($lock, fn ($query) => $query->lockForUpdate())
                ->first();
        }

        $generationUuid = $object['metadata'][PixelforgeClient::METADATA_GENERATION_UUID] ?? null;

        if ($generation === null && is_string($generationUuid)) {
            $generation = Generation::query()
                ->where('uuid', $generationUuid)
                ->when($lock, fn ($query) => $query->lockForUpdate())
                ->first();
        }

        return $generation;
    }

    private function sanitizeValue(mixed $value, ?string $key = null, ?string $parentKey = null): mixed
    {
        if ($key !== null && preg_match('/(?:^|_)(?:authorization|api_key|secret|signature|password|credentials|token)(?:_|$)/i', $key) === 1) {
            return '[redacted]';
        }

        if ($key === 'message' && $parentKey === 'error') {
            return '[redacted]';
        }

        if (is_array($value)) {
            foreach ($value as $childKey => $childValue) {
                $value[$childKey] = $this->sanitizeValue(
                    $childValue,
                    is_string($childKey) ? $childKey : $key,
                    is_string($childKey) ? $key : $parentKey,
                );
            }

            return $value;
        }

        if (is_string($value) && $key !== null && str_ends_with($key, '_url')) {
            return preg_replace('/([?&](?:signature|api_key|access_token|key)=)[^&]*/i', '$1[redacted]', $value);
        }

        return $value;
    }
}
