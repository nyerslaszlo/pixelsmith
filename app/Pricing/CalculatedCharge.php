<?php

namespace App\Pricing;

use Brick\Money\Money;

readonly class CalculatedCharge
{
    public function __construct(
        public TokenUsage $tokens,
        public Money $providerCost,
        public Money $userCharge,
    ) {}

    /**
     * @return array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}
     */
    public function toArray(): array
    {
        return [
            'tokens' => $this->tokens->toArray(),
            'provider_cost' => (string) $this->providerCost->getAmount(),
            'user_charge' => (string) $this->userCharge->getAmount(),
        ];
    }
}
