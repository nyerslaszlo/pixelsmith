<?php

namespace App\Casts;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** @implements CastsAttributes<string|null, string|null> */
class ProviderCostCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $amount = BigDecimal::of($value);
        $normalized = rtrim((string) $amount, '0');
        $decimalPoint = strpos($normalized, '.');
        $scale = $decimalPoint === false ? 0 : strlen($normalized) - $decimalPoint - 1;

        return $scale <= 9
            ? (string) $amount->toScale(9, RoundingMode::Unnecessary)
            : $normalized;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
