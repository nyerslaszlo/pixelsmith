<?php

namespace App\Pricing;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;

readonly class PricingSchedule
{
    /**
     * @param  array<string, array<string, int>>  $outputTokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens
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
     * @param  array<string, mixed>  $pricing
     */
    public static function fromArray(array $pricing): self
    {
        /** @var array<string, mixed> $tokens */
        $tokens = $pricing['tokens'];

        /** @var array<string, array<string, int>> $output */
        $output = $tokens['output'];

        /** @var array<string, array{min: int, max: int}> $reasoning */
        $reasoning = $tokens['reasoning'];

        return new self(
            TokenRates::fromArray($pricing['rates']),
            (int) $tokens['characters_per_text_token'],
            (string) $tokens['text_token_variance'],
            (int) $tokens['per_reference_image'],
            $output,
            $reasoning,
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
