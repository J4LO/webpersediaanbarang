<?php

namespace App\Casts;

use Brick\Math\BigDecimal;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

final class InventoryAmount implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        // PDO SQLite returns REAL for fractional NUMERIC columns. Decode its two
        // decimal places before PHP's implicit string conversion loses digits.
        if (is_float($value)) {
            return sprintf('%.2F', $value);
        }

        return (string) BigDecimal::of($value)->toScale(2);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }
}
