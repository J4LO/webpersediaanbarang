<?php

namespace App\Support;

use App\Services\InventoryMoney;
use Carbon\CarbonInterface;

final class InventoryDisplay
{
    public static function rupiah(string $amount): string
    {
        $negative = str_starts_with($amount, '-');
        $clean = ltrim($amount, '+-');
        [$whole, $fraction] = array_pad(explode('.', $clean, 2), 2, '00');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return ($negative ? '-' : '').'Rp'.$whole.((int) $fraction === 0 ? '' : ','.str_pad($fraction, 2, '0'));
    }

    public static function signedRupiah(string $amount): string
    {
        $negative = str_starts_with($amount, '-');
        $clean = ltrim($amount, '+-');
        $cents = InventoryMoney::cents($clean);
        if ($cents === 0) {
            return self::rupiah('0.00');
        }

        return ($negative ? '-' : '+').self::rupiah(InventoryMoney::decimal($cents));
    }

    public static function date(?CarbonInterface $date): string
    {
        return $date?->format('d-m-Y') ?? '-';
    }

    public static function unitLabel(?string $unit): string
    {
        $trimmed = trim((string) $unit);
        if ($trimmed === '') {
            return 'unit';
        }

        return match (mb_strtolower($trimmed)) {
            'kilogram', 'kilograms', 'kilo', 'kg' => 'kg',
            'gram', 'grams', 'gr', 'g' => 'g',
            'liter', 'liters', 'ltr', 'l' => 'liter',
            'mililiter', 'milliliter', 'ml' => 'ml',
            'pcs', 'piece', 'pieces', 'pc' => 'pcs',
            'unit', 'units' => 'unit',
            default => mb_strtolower($trimmed),
        };
    }

    public static function quantity(int|float|null $value, ?string $unit = null): string
    {
        if ($value === null) {
            return '-';
        }

        return number_format((int) $value, 0, ',', '.').' '.self::unitLabel($unit);
    }

    public static function normalizeQuantityUnitsInText(string $text, ?string $unit): string
    {
        $label = self::unitLabel($unit);
        if ($label === '' || $label === 'unit' || $text === '') {
            return $text;
        }

        return (string) preg_replace('/\b(\d[\d\.]*)\s+unit\b/iu', '$1 '.$label, $text);
    }

    /** Presentation average only; the stored FIFO total remains authoritative. */
    public static function unitHpp(string $total, int $quantity): string
    {
        if ($quantity < 1) {
            return '-';
        }
        $cents = InventoryMoney::cents($total);
        $average = intdiv($cents, $quantity) + (($cents % $quantity) * 2 >= $quantity ? 1 : 0);

        return self::rupiah(InventoryMoney::decimal($average));
    }
}
