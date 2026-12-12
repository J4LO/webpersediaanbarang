<?php

namespace App\Support;

use App\Services\InventoryMoney;
use Carbon\CarbonInterface;

final class InventoryDisplay
{
    public static function rupiah(string $amount): string
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '00');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return 'Rp'.$whole.((int) $fraction === 0 ? '' : ','.str_pad($fraction, 2, '0'));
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
