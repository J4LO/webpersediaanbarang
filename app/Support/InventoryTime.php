<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class InventoryTime
{
    public static function businessTimezone(): string
    {
        $tz = (string) config('inventory.timezone', 'Asia/Jakarta');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Jakarta';
    }

    public static function businessToday(): CarbonImmutable
    {
        return CarbonImmutable::now(self::businessTimezone())->startOfDay();
    }

    public static function businessDateTime(?CarbonInterface $timestamp): string
    {
        if ($timestamp === null) {
            return '-';
        }

        return CarbonImmutable::instance($timestamp)
            ->setTimezone(self::businessTimezone())
            ->format('d-m-Y H:i');
    }

    public static function relativeHuman(?CarbonInterface $timestamp, ?CarbonInterface $reference = null): string
    {
        if ($timestamp === null) {
            return '-';
        }

        $now = $reference ? CarbonImmutable::instance($reference) : CarbonImmutable::now();
        $target = CarbonImmutable::instance($timestamp);
        $seconds = max(0, (int) $target->diffInSeconds($now, false));

        if ($seconds < 60) {
            return 'Baru saja';
        }

        if ($seconds < 3600) {
            $minutes = intdiv($seconds, 60);

            return "{$minutes} menit yang lalu";
        }

        if ($seconds < 86400) {
            $hours = intdiv($seconds, 3600);

            return "{$hours} jam yang lalu";
        }

        $days = intdiv($seconds, 86400);
        if ($days < 30) {
            return "{$days} hari yang lalu";
        }

        if ($days < 365) {
            $months = intdiv($days, 30);

            return "{$months} bulan yang lalu";
        }

        $years = intdiv($days, 365);

        return "{$years} tahun yang lalu";
    }
}
