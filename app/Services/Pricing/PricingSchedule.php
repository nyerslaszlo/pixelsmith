<?php

namespace App\Services\Pricing;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;

/**
 * @phpstan-type SizeTokens array{'1024x1024': int, '1536x1024': int, '1024x1536': int}
 * @phpstan-type OutputTokens array{low: SizeTokens, medium: SizeTokens, high: SizeTokens}
 * @phpstan-type ReasoningTokens array{low: array{min: int, max: int}, medium: array{min: int, max: int}, high: array{min: int, max: int}}
 * @phpstan-type PricingPayload array{rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, tokens: array{characters_per_text_token: int, text_token_variance: string|int|float, per_reference_image: int, output: OutputTokens, reasoning: ReasoningTokens}}
 */
readonly class PricingSchedule
{
    /**
     * @param  OutputTokens  $outputTokens
     * @param  ReasoningTokens  $reasoningTokens
     */
    public function __construct(
        public TokenRates $rates,
        public int $charactersPerTextToken,
        public string $textTokenVariance,
        public int $tokensPerReferenceImage,
        private array $outputTokens,
        private array $reasoningTokens,
    ) {}

    /**
     * @param  PricingPayload  $pricing
     */
    public static function fromArray(array $pricing): self
    {
        return new self(
            TokenRates::fromArray($pricing['rates']),
            $pricing['tokens']['characters_per_text_token'],
            (string) $pricing['tokens']['text_token_variance'],
            $pricing['tokens']['per_reference_image'],
            $pricing['tokens']['output'],
            $pricing['tokens']['reasoning'],
        );
    }

    public function outputTokens(GenerationSize $size, GenerationQuality $quality): int
    {
        return $this->outputTokens[$quality->value][$size->value];
    }

    /**
     * @return array{min: int, max: int}
     */
    public function reasoningBounds(GenerationQuality $quality): array
    {
        return $this->reasoningTokens[$quality->value];
    }
}
