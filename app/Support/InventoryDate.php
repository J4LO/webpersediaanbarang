<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

final class InventoryDate
{
    public static function parse(mixed $value, string $field): DateTimeImmutable
    {
        return self::tryParse($value) ?? throw ValidationException::withMessages([$field => 'Tanggal tidak valid. Gunakan format DD-MM-YYYY.']);
    }

    public static function tryParse(mixed $value): ?DateTimeImmutable
    {
        if (is_string($value) && preg_match('/\A[0-9-]{10}\z/', $value)) {
            foreach (['d-m-Y', 'Y-m-d'] as $format) {
                $date = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone('UTC'));
                if ($date && $date->format($format) === $value && (int) $date->format('Y') >= 1000) {
                    return $date;
                }
            }
        }

        return null;
    }
}
