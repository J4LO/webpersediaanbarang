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
