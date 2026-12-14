<?php

namespace App\Services\Generations;

use Brick\Math\BigDecimal;

final class FinancialAmount
{
    public const string ZERO = '0.000000000';

    public static function add(string $left, string $right): string
    {
        return (string) BigDecimal::of($left)->plus(BigDecimal::of($right));
    }

    public static function subtract(string $left, string $right): string
    {
        return (string) BigDecimal::of($left)->minus(BigDecimal::of($right));
    }

    public static function equal(string $left, string $right): bool
    {
        return BigDecimal::of($left)->isEqualTo(BigDecimal::of($right));
    }
}
