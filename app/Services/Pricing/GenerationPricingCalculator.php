<?php

namespace App\Services\Pricing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Context\CustomContext;
use Brick\Money\Money;
use Illuminate\Support\Str;

class GenerationPricingCalculator
{
    public function quote(GenerationInput $input, PricingSchedule $schedule, string $markupPercentage): GenerationQuote
    {
        $markup = BigDecimal::of($markupPercentage)->toScale(2, RoundingMode::Unnecessary);
        $nominalTextTokens = intdiv(
            Str::length($input->prompt) + $schedule->charactersPerTextToken - 1,
            $schedule->charactersPerTextToken,
        );
        $variance = BigDecimal::of($schedule->textTokenVariance);
        $imageTokens = count($input->referenceImages) * $schedule->tokensPerReferenceImage;
        $outputTokens = $schedule->outputTokens($input->size, $input->quality);
        $reasoning = $schedule->reasoningBounds($input->quality);

        $minimumTextTokens = BigDecimal::of($nominalTextTokens)
            ->multipliedBy(BigDecimal::one()->minus($variance))
            ->toScale(0, RoundingMode::Floor)
            ->toInt();
        $maximumTextTokens = BigDecimal::of($nominalTextTokens)
            ->multipliedBy(BigDecimal::one()->plus($variance))
            ->toScale(0, RoundingMode::Ceiling)
            ->toInt();

        return new GenerationQuote(
            $schedule->rates,
            (string) $markup,
            $this->calculate(new TokenUsage($minimumTextTokens, $imageTokens, $outputTokens, $reasoning['min']), $schedule->rates, $markup),
            $this->calculate(new TokenUsage($nominalTextTokens, $imageTokens, $outputTokens, intdiv($reasoning['min'] + $reasoning['max'], 2)), $schedule->rates, $markup),
            $this->calculate(new TokenUsage($maximumTextTokens, $imageTokens, $outputTokens, $reasoning['max']), $schedule->rates, $markup),
        );
    }

    public function actual(TokenUsage $usage, TokenRates $lockedRates, string $markupPercentage): CalculatedCharge
    {
        $markup = BigDecimal::of($markupPercentage)->toScale(2, RoundingMode::Unnecessary);

        return $this->calculate($usage, $lockedRates, $markup);
    }

    private function calculate(TokenUsage $usage, TokenRates $rates, BigDecimal $markup): CalculatedCharge
    {
        $providerCost = $this->cost($usage->inputTextTokens, $rates->inputTextTokens)
            ->plus($this->cost($usage->inputImageTokens, $rates->inputImageTokens))
            ->plus($this->cost($usage->outputTokens, $rates->outputTokens))
            ->plus($this->cost($usage->reasoningTokens, $rates->reasoningTokens));
        $normalizedCost = rtrim((string) $providerCost, '0');
        $decimalPoint = strpos($normalizedCost, '.');
        $scale = $decimalPoint === false ? 0 : strlen($normalizedCost) - $decimalPoint - 1;
        $providerCost = $scale <= 9
            ? $providerCost->toScale(9, RoundingMode::Unnecessary)
            : BigDecimal::of($normalizedCost);
        $markupFactor = $markup
            ->dividedBy(BigDecimal::of(100), 11, RoundingMode::Unnecessary)
            ->plus(1);
        $userCharge = $providerCost
            ->multipliedBy($markupFactor)
            ->toScale(9, RoundingMode::HalfUp);

        return new CalculatedCharge(
            $usage,
            Money::of((string) $providerCost, 'USD', new CustomContext(max(9, $providerCost->getScale()))),
            Money::of((string) $userCharge, 'USD', new CustomContext(9)),
        );
    }

    private function cost(int $tokens, string $rate): BigDecimal
    {
        return BigDecimal::of($tokens)
            ->multipliedBy(BigDecimal::of($rate))
            ->dividedBy(BigDecimal::of(1000000), 18, RoundingMode::Unnecessary);
    }
}
