<?php

namespace App\Pricing;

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
     * @return array{currency: string, markup_percentage: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, estimates: array{minimum: array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}, nominal: array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}, maximum: array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}}}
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
