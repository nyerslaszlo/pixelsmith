<?php

namespace App\Services\Generations;

use App\Services\Credits\CreditBalanceService;
use App\Enums\GenerationStatus;
use App\Events\GenerationUpdatedEvent;
use App\Models\Generation;
use App\Services\Pricing\GenerationPricingCalculator;
use App\Services\Pricing\TokenRates;
use App\Services\Pricing\TokenUsage;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * @phpstan-type ProviderGenerationInput array{id?: string, object?: string, status?: string, rates?: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, image_url?: string|null, image_url_expires_at?: string|null, usage?: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int}|null, error?: array{code?: string|null, message?: string|null}|null, created_at?: string, started_at?: string|null, completed_at?: string|null, metadata?: array{pixelsmith_generation_uuid?: string}}
 * @phpstan-type ProviderGeneration array{id: string, object: string, status: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, image_url: string|null, image_url_expires_at: string|null, usage: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens: int}|null, error: array{code?: string|null, message?: string|null}|null, created_at: string, started_at: string|null, completed_at: string|null, metadata?: array{pixelsmith_generation_uuid?: string}}
 */
class MergeProviderGeneration
{
    public function __construct(
        private GenerationPricingCalculator $calculator,
        private CreditBalanceService $creditBalances,
    ) {}

    /**
     * Apply a provider snapshot to an already locked Generation in the caller's transaction.
     *
     * @param  ProviderGenerationInput  $payload
     */
    public function apply(Generation $generation, array $payload, bool $authoritative = false): Generation
    {
        /** @var ProviderGeneration $payload */
        $payload = Validator::make($payload, $this->rules())->validate();
        $incoming = GenerationStatus::from($payload['status']);

        if (! $authoritative && ($generation->status->isTerminal() || $incoming->rank() < $generation->status->rank())) {
            if ($generation->stalled) {
                $generation->update([
                    'stalled' => $this->isStalled(
                        $generation->status,
                        $generation->accepted_at ?? $generation->submitted_at ?? $generation->created_at,
                    ),
                ]);
            }

            return $generation;
        }

        $acceptedAt = $generation->accepted_at ?? now();
        $rates = TokenRates::fromArray($payload['rates']);
        $providerErrorCode = $payload['error']['code'] ?? null;
        $generation->fill([
            'provider_id' => $payload['id'],
            'status' => $incoming,
            'stalled' => $this->isStalled($incoming, $acceptedAt),
            'locked_rates' => $rates->toArray(),
            'accepted_at' => $acceptedAt,
            'provider_created_at' => $this->timestamp($payload['created_at']),
            'provider_started_at' => $this->timestamp($payload['started_at']),
            'provider_completed_at' => $this->timestamp($payload['completed_at']),
            'image_url' => $payload['image_url'],
            'image_url_expires_at' => $this->timestamp($payload['image_url_expires_at']),
            'provider_error_code' => in_array($providerErrorCode, ['generation_failed', 'internal_error'], true)
                ? $providerErrorCode
                : null,
        ]);

        if ($incoming === GenerationStatus::Succeeded) {
            $usage = TokenUsage::fromArray($payload['usage']);
            $actual = $this->calculator->actual($usage, $rates, $generation->markup_percentage);
            $generation->fill([
                'usage' => $payload['usage'],
                'actual_provider_cost' => (string) $actual->providerCost->getAmount(),
                'actual_user_charge' => (string) $actual->userCharge->getAmount(),
                'completed_at' => now(),
            ]);
        } elseif ($incoming === GenerationStatus::Failed) {
            $generation->fill([
                'usage' => null,
                'actual_provider_cost' => '0.000000000',
                'actual_user_charge' => '0.000000000',
                'completed_at' => now(),
            ]);
        }

        $generation->save();

        if ($incoming === GenerationStatus::Succeeded) {
            $this->creditBalances->settle($generation, (string) $generation->actual_user_charge);
        } elseif ($incoming === GenerationStatus::Failed) {
            $this->creditBalances->release($generation);
        }

        if ($generation->wasChanged()) {
            DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($generation));
        }

        return $generation;
    }

    public function fail(Generation $generation, string $providerErrorCode): void
    {
        $generation->update([
            'status' => GenerationStatus::Failed,
            'stalled' => false,
            'provider_error_code' => $providerErrorCode === 'unexpected_provider_response' ? null : $providerErrorCode,
            'usage' => null,
            'actual_provider_cost' => '0.000000000',
            'actual_user_charge' => '0.000000000',
            'completed_at' => now(),
        ]);
        $this->creditBalances->release($generation);
        DB::afterCommit(fn () => GenerationUpdatedEvent::dispatch($generation));
    }

    /** @return array<string, array<int, string>> */
    private function rules(): array
    {
        return [
            'id' => ['required', 'string', 'starts_with:gen_'],
            'object' => ['required', 'in:generation'],
            'status' => ['required', 'in:queued,processing,succeeded,failed'],
            'rates' => ['required', 'array'],
            'rates.input_text_tokens' => ['required', 'string', 'decimal:0,9'],
            'rates.input_image_tokens' => ['required', 'string', 'decimal:0,9'],
            'rates.output_tokens' => ['required', 'string', 'decimal:0,9'],
            'rates.reasoning_tokens' => ['required', 'string', 'decimal:0,9'],
            'image_url' => ['nullable', 'url'],
            'image_url_expires_at' => ['nullable', 'date'],
            'usage' => ['nullable', 'array'],
            'usage.input_text_tokens' => ['required_if:status,succeeded', 'integer', 'min:0'],
            'usage.input_image_tokens' => ['required_if:status,succeeded', 'integer', 'min:0'],
            'usage.output_tokens' => ['required_if:status,succeeded', 'integer', 'min:0'],
            'usage.reasoning_tokens' => ['required_if:status,succeeded', 'integer', 'min:0'],
            'usage.total_tokens' => ['required_if:status,succeeded', 'integer', 'min:0'],
            'error' => ['nullable', 'array'],
            'error.code' => ['nullable', 'string'],
            'created_at' => ['required', 'date'],
            'started_at' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
        ];
    }

    private function isStalled(GenerationStatus $status, CarbonInterface $acceptedAt): bool
    {
        return ! $status->isTerminal() && $acceptedAt->lessThanOrEqualTo(
            now()->subSeconds((int) config('pixelforge.reconciliation.stalled_after_seconds')),
        );
    }

    private function timestamp(?string $timestamp): ?Carbon
    {
        return $timestamp === null ? null : Carbon::parse($timestamp);
    }
}
