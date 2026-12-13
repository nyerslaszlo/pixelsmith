<?php

namespace App\Generations;

use App\Enums\BackgroundJobType;
use App\Enums\GenerationStatus;
use App\Jobs\ReconcileGeneration;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProcessPixelforgeWebhook
{
    public function __construct(private MergeProviderGeneration $merge) {}

    /**
     * @param  array<string, mixed>  $event
     */
    public function handle(array $event, int $signatureTimestamp, ?int $deliveryAttempt): WebhookEvent
    {
        $existing = WebhookEvent::query()
            ->where('provider_event_id', $event['id'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($event, $signatureTimestamp, $deliveryAttempt): WebhookEvent {
                if ($event['type'] === 'ping') {
                    return $this->record($event, $signatureTimestamp, $deliveryAttempt);
                }

                /** @var array<string, mixed> $object */
                $object = $event['data']['object'];
                $generation = Generation::query()
                    ->where('provider_id', $object['id'])
                    ->lockForUpdate()
                    ->first();
                $generationUuid = $object['metadata'][PixelforgeClient::METADATA_GENERATION_UUID] ?? null;

                if ($generation === null && is_string($generationUuid)) {
                    $generation = Generation::query()
                        ->where('uuid', $generationUuid)
                        ->lockForUpdate()
                        ->first();
                }

                if ($generation === null) {
                    return $this->record(
                        $event,
                        $signatureTimestamp,
                        $deliveryAttempt,
                        processingState: 'unknown_generation',
                        processingError: 'No local generation matches the provider identity or metadata.',
                    );
                }

                /** @var string $status */
                $status = $object['status'];
                $incoming = GenerationStatus::tryFrom($status);

                if ($incoming?->isTerminal()
                    && $generation->status->isTerminal()
                    && $incoming !== $generation->status) {
                    $receipt = $this->record(
                        $event,
                        $signatureTimestamp,
                        $deliveryAttempt,
                        $generation,
                        processingState: 'terminal_conflict',
                        processingError: 'The provider delivered a conflicting terminal state; authoritative retrieval was queued.',
                    );
                    $backgroundJob = $generation->backgroundJobs()->create([
                        'user_id' => $generation->user_id,
                        'type' => BackgroundJobType::Reconciliation,
                        'queued_at' => now(),
                    ]);
                    DB::afterCommit(fn () => ReconcileGeneration::dispatch($backgroundJob->id));

                    return $receipt;
                }

                $receipt = $this->record($event, $signatureTimestamp, $deliveryAttempt, $generation);
                $this->merge->apply($generation, $object);

                return $receipt;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505'
                && str_contains($exception->getMessage(), 'webhook_events_provider_event_id_unique')) {
                return WebhookEvent::query()
                    ->where('provider_event_id', $event['id'])
                    ->firstOrFail();
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function record(
        array $event,
        int $signatureTimestamp,
        ?int $deliveryAttempt,
        ?Generation $generation = null,
        string $processingState = 'processed',
        ?string $processingError = null,
    ): WebhookEvent {
        /** @var array<string, mixed> $payload */
        $payload = $this->sanitizeValue($event);

        return WebhookEvent::create([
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
        ]);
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
