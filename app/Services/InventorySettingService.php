<?php

namespace App\Services;

use App\Models\InventoryAuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class InventorySettingService
{
    public const KEY_AGING_ENABLED = 'aging_stock_enabled';

    public const KEY_AGING_DAYS = 'aging_stock_days';

    public static function available(): bool
    {
        return Schema::hasTable('inventory_settings');
    }

    public static function agingEnabled(): bool
    {
        if (! self::available()) {
            return (bool) config('inventory.aging_enabled', true);
        }

        $raw = DB::table('inventory_settings')->where('key', self::KEY_AGING_ENABLED)->value('value');
        if ($raw === null) {
            return (bool) config('inventory.aging_enabled', true);
        }

        return filter_var($raw, FILTER_VALIDATE_BOOL);
    }

    public static function agingDays(): int
    {
        $fallback = max(1, min(3650, (int) config('inventory.aging_days', 90)));
        if (! self::available()) {
            return $fallback;
        }

        $raw = DB::table('inventory_settings')->where('key', self::KEY_AGING_DAYS)->value('value');
        if ($raw === null || ! is_numeric($raw)) {
            return $fallback;
        }

        return max(1, min(3650, (int) $raw));
    }

    public static function agingSettings(): array
    {
        return [
            'enabled' => self::agingEnabled(),
            'days' => self::agingDays(),
        ];
    }

    /** @return array{changed: bool, enabled: bool, days: int, previous_enabled: bool, previous_days: int} */
    public static function saveAgingSettings(bool $enabled, int $days, int $actorId): array
    {
        $days = max(1, min(3650, $days));

        return DB::transaction(function () use ($enabled, $days, $actorId): array {
            $previousEnabled = self::agingEnabled();
            $previousDays = self::agingDays();
            $changed = $previousEnabled !== $enabled || $previousDays !== $days;

            if ($changed && self::available()) {
                $now = now();
                foreach ([
                    self::KEY_AGING_ENABLED => $enabled ? '1' : '0',
                    self::KEY_AGING_DAYS => (string) $days,
                ] as $key => $value) {
                    DB::table('inventory_settings')->updateOrInsert(
                        ['key' => $key],
                        ['value' => $value, 'updated_by' => $actorId, 'updated_at' => $now, 'created_at' => $now]
                    );
                }

                if (Schema::hasTable('inventory_audit_trails')) {
                    InventoryAuditTrail::create([
                        'action' => 'update_notification_settings',
                        'transaction_type' => 'inventory_settings',
                        'transaction_id' => 0,
                        'transaction_code' => 'SETTINGS-AGING',
                        'before_data' => [
                            'aging_stock_enabled' => $previousEnabled,
                            'aging_stock_days' => $previousDays,
                        ],
                        'after_data' => [
                            'aging_stock_enabled' => $enabled,
                            'aging_stock_days' => $days,
                        ],
                        'reason' => 'Pembaruan konfigurasi notifikasi persediaan lama',
                        'user_id' => $actorId,
                        'stock_delta' => 0,
                        'value_delta' => '0.00',
                        'created_at' => $now,
                    ]);
                }
            }

            return [
                'changed' => $changed,
                'enabled' => $enabled,
                'days' => $days,
                'previous_enabled' => $previousEnabled,
                'previous_days' => $previousDays,
            ];
        }, 3);
    }
}
