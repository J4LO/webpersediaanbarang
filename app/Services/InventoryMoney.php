<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class InventoryMoney
{
    public static function cents(string $value): int
    {
        if (! preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages(['hpp' => 'Harga harus positif dengan maksimal dua desimal.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $cents): string
    {
        if ($cents < 0 || $cents > 999999999999999) {
            throw ValidationException::withMessages(['hpp' => 'Nilai persediaan melampaui batas penyimpanan.']);
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function total(string $unitCost, int $quantity): int
    {
        $unit = self::cents($unitCost);
        if ($quantity < 1 || ($unit > 0 && $quantity > intdiv(999999999999999, $unit))) {
            throw ValidationException::withMessages(['jumlah_keluar' => 'Jumlah atau total biaya tidak valid.']);
        }

        return $unit * $quantity;
    }
}
