<?php

namespace App\Services\Pricing;

/**
 * @phpstan-import-type ChargeArray from CalculatedCharge
 *
 * @phpstan-type QuoteArray array{currency: string, markup_percentage: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, estimates: array{minimum: ChargeArray, nominal: ChargeArray, maximum: ChargeArray}}
 */
readonly class GenerationQuote
{
    public function __construct(
        public TokenRates $rates,
        public string $markupPercentage,
        public CalculatedCharge $minimum,
        public CalculatedCharge $nominal,
        public CalculatedCharge $maximum,
    ) {}

    /**
     * @param  QuoteArray  $quote
     */
    public static function fromArray(array $quote): self
    {
        return new self(
            TokenRates::fromArray($quote['rates']),
            $quote['markup_percentage'],
            CalculatedCharge::fromArray($quote['estimates']['minimum']),
            CalculatedCharge::fromArray($quote['estimates']['nominal']),
            CalculatedCharge::fromArray($quote['estimates']['maximum']),
        );
    }

    /**
     * @return QuoteArray
     */
    public function toArray(): array
    {
        return [
            'currency' => 'usd',
            'markup_percentage' => $this->markupPercentage,
            'rates' => $this->rates->toArray(),
            'estimates' => [
                'minimum' => $this->minimum->toArray(),
                'nominal' => $this->nominal->toArray(),
                'maximum' => $this->maximum->toArray(),
            ],
        ];
    }
}
