<?php

namespace App\Services\Pricing;

use Brick\Math\BigDecimal;
use Brick\Money\Context\CustomContext;
use Brick\Money\Money;

/**
 * @phpstan-type ChargeArray array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}
 */
readonly class CalculatedCharge
{
    public function __construct(
        public TokenUsage $tokens,
        public Money $providerCost,
        public Money $userCharge,
    ) {}

    /**
     * @param  ChargeArray  $charge
     */
    public static function fromArray(array $charge): self
    {
        return new self(
            TokenUsage::fromArray($charge['tokens']),
            Money::of($charge['provider_cost'], 'USD', new CustomContext(max(9, BigDecimal::of($charge['provider_cost'])->getScale()))),
            Money::of($charge['user_charge'], 'USD', new CustomContext(9)),
        );
    }

    /**
     * @return ChargeArray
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
