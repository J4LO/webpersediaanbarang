<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\User;
use App\Notifications\InventoryNotification;
use App\Support\InventoryDisplay;
use App\Support\InventoryTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class InventoryNotificationService
{
    public function transaction(string $type, BarangMasuk|BarangKeluar $entry): void
    {
        // Notifikasi rutin barang masuk dan keluar dinonaktifkan.
        // Aktivitas transaksi tercatat pada menu transaksi, laporan, dan toast sukses form.
    }

    public static function stockAlertCopy(
        string $type,
        string $itemName,
        int $quantity,
        string $itemId = '',
        int $minimumStock = 0,
        ?string $unit = null
    ): array {
        $isOutOfStock = $type === 'out_of_stock';
        $itemLabel = $itemId !== '' ? "{$itemName} ({$itemId})" : $itemName;
        $unitLabel = InventoryDisplay::unitLabel($unit);

        if ($isOutOfStock) {
            return [
                'title' => 'Persediaan Habis',
                'message' => "Persediaan {$itemLabel} telah habis. Stok aktual saat ini 0 {$unitLabel}.",
            ];
        }

        $minClause = $minimumStock > 0 ? " Stok minimum adalah {$minimumStock} {$unitLabel}." : '';

        return [
            'title' => 'Persediaan Menipis',
            'message' => "Persediaan {$itemLabel} tersisa {$quantity} {$unitLabel}.{$minClause} Segera lakukan penambahan persediaan.",
        ];
    }

    public function transactionCancelled(
        string $direction,
        BarangMasuk|BarangKeluar $entry,
        Barang $item,
        int $quantity,
        string $reason,
        string $actorName
    ): void {
        $isIncoming = $direction === 'masuk';
        $actionVerb = $isIncoming ? 'dikurangi dari' : 'dikembalikan ke';
        $typeLabel = $isIncoming ? 'Barang Masuk' : 'Barang Keluar';
        $code = $entry->displayCode();
        $permission = $isIncoming ? 'barang_masuk' : 'barang_keluar';
        $qtyDisplay = InventoryDisplay::quantity($quantity, $item->unit);

        $this->sendToEligible('cancelled:'.$direction.':'.$entry->getKey(), [
            'type' => 'transaction_cancelled',
            'direction' => $direction,
            'transaction_id' => $entry->getKey(),
            'transaction_code' => $code,
            'barang_id' => $item->id,
            'barang_name' => $item->name,
            'quantity' => $quantity,
            'unit' => $item->unit,
            'cancel_reason' => $reason,
            'cancelled_by' => $actorName,
            'cancelled_at' => optional($entry->reversed_at)->toIso8601String(),
            'title' => 'Transaksi Dibatalkan',
            'message' => "Transaksi {$typeLabel} {$code} dibatalkan. Sebanyak {$qtyDisplay} {$item->name} {$actionVerb} persediaan.",
            'url' => route($isIncoming ? 'barang-masuk.index' : 'barang-keluar.index', ['q' => $code]),
            'created_at' => now()->toIso8601String(),
        ], $permission);
    }

    public function checkStock(Barang $item): void
    {
        if (! $item->is_active) {
            return;
        }

        if (InventoryStockEpisodes::available()) {
            DB::transaction(function () use ($item): void {
                if (DB::connection()->getDriverName() === 'sqlite') {
                    DB::table('barangs')->where('id', $item->id)->update(['id' => $item->id]);
                }
                $locked = Barang::whereKey($item->id)->lockForUpdate()->firstOrFail();
                if (app(InventoryStockService::class)->ready($item->id)) {
                    app(InventoryStockEpisodes::class)->record($locked);
                }
                DB::afterCommit(fn () => app(InventoryStockEpisodes::class)->deliver($item->id));
            }, 3);

            return;
        }

        if (! BarangMasuk::where('barang_id', $item->id)->exists()) {
            return;
        }
        if (! app(InventoryStockService::class)->ready($item->id)) {
            return;
        }

        $stock = (int) BarangMasuk::where('barang_id', $item->id)->whereNull('reversed_at')->sum('remaining_quantity');
        $type = $stock <= 0
            ? 'out_of_stock'
            : ((int) $item->minimum_stock > 0 && $stock <= (int) $item->minimum_stock ? 'low_stock' : null);

        if (! $type) {
            return;
        }

        $copy = self::stockAlertCopy($type, $item->name, $stock, $item->id, (int) $item->minimum_stock, (string) $item->unit);
        $this->sendToEligible('stock:'.$item->id.':'.$type.':'.$stock, [
            'type' => $type,
            'barang_id' => $item->id,
            'barang_name' => $item->name,
            'unit' => $item->unit,
            'stock_at_alert' => $stock,
            'minimum_stock' => (int) $item->minimum_stock,
            'title' => $copy['title'],
            'message' => $copy['message'],
            'url' => route('persediaan.index', ['q' => $item->id]),
            'created_at' => now()->toIso8601String(),
        ], 'data_persediaan');
    }

    public function closeResolvedAgingEpisodes(?string $onlyBarangId = null): int
    {
        $hasEpisodes = InventoryStockEpisodes::available() && Schema::hasColumn('inventory_stock_episodes', 'barang_masuk_id');
        if (! $hasEpisodes) {
            return 0;
        }

        $today = InventoryTime::businessToday();
        $thresholdDays = InventorySettingService::agingDays();
        $enabled = InventorySettingService::agingEnabled();

        if (! $enabled) {
            return DB::table('inventory_stock_episodes')
                ->where('alert_type', 'aging_stock')
                ->when($onlyBarangId !== null, fn ($q) => $q->where('barang_id', $onlyBarangId))
                ->whereNull('closed_at')
                ->update(['closed_at' => now()]);
        }

        $closed = 0;
        DB::table('inventory_stock_episodes')
            ->where('alert_type', 'aging_stock')
            ->when($onlyBarangId !== null, fn ($q) => $q->where('barang_id', $onlyBarangId))
            ->whereNull('closed_at')
            ->orderBy('id')
            ->chunkById(100, function ($episodes) use ($today, $thresholdDays, &$closed): void {
                $batchIds = $episodes->pluck('barang_masuk_id')->filter()->all();
                $batches = BarangMasuk::query()
                    ->with('barang:id,is_active')
                    ->whereIn('id', $batchIds)
                    ->get(['id', 'barang_id', 'tanggal_masuk', 'remaining_quantity', 'reversed_at'])
                    ->keyBy('id');

                foreach ($episodes as $episode) {
                    $batch = $batches->get($episode->barang_masuk_id);
                    $stillValid = $batch !== null
                        && $batch->barang_id === $episode->barang_id
                        && $batch->reversed_at === null
                        && (int) $batch->remaining_quantity > 0
                        && ($batch->barang?->is_active ?? false)
                        && $this->batchAgeDays($batch, $today) >= $thresholdDays;

                    if (! $stillValid) {
                        DB::transaction(function () use ($episode, &$closed): void {
                            $locked = DB::table('inventory_stock_episodes')
                                ->where('id', $episode->id)
                                ->whereNull('closed_at')
                                ->lockForUpdate()
                                ->first();
                            if ($locked) {
                                DB::table('inventory_stock_episodes')
                                    ->where('id', $locked->id)
                                    ->update(['closed_at' => now()]);
                                $closed++;
                            }
                        }, 3);
                    }
                }
            });

        return $closed;
    }

    /** @return array{enabled: bool, threshold_days: int, opened: int, closed: int, delivered: int} */
    public function agingBatches(?string $onlyBarangId = null): array
    {
        $enabled = InventorySettingService::agingEnabled();
        $thresholdDays = InventorySettingService::agingDays();
        $today = InventoryTime::businessToday();
        $hasEpisodes = InventoryStockEpisodes::available() && Schema::hasColumn('inventory_stock_episodes', 'barang_masuk_id');
        $opened = 0;
        $closed = $this->closeResolvedAgingEpisodes($onlyBarangId);
        $delivered = 0;

        if (! $enabled) {
            return [
                'enabled' => false,
                'threshold_days' => $thresholdDays,
                'opened' => 0,
                'closed' => $closed,
                'delivered' => 0,
            ];
        }

        // 2. Periksa batch aktif yang mencapai batas umur & buka episode baru secara idempoten.
        $cutoffDate = $today->subDays($thresholdDays)->format('Y-m-d');
        $stockService = app(InventoryStockService::class);
        $readyCache = [];

        BarangMasuk::query()
            ->whereNull('reversed_at')
            ->where('remaining_quantity', '>', 0)
            ->whereDate('tanggal_masuk', '<=', $cutoffDate)
            ->when($onlyBarangId !== null, fn ($q) => $q->where('barang_id', $onlyBarangId))
            ->whereHas('barang', fn ($q) => $q->where('is_active', true))
            ->with('barang:id,name,unit,is_active')
            ->orderBy('id')
            ->chunkById(100, function ($batches) use ($hasEpisodes, $today, $thresholdDays, $stockService, &$readyCache, &$opened): void {
                foreach ($batches as $batch) {
                    if (! array_key_exists($batch->barang_id, $readyCache)) {
                        $readyCache[$batch->barang_id] = $stockService->ready($batch->barang_id);
                    }
                    if (! $readyCache[$batch->barang_id]) {
                        continue;
                    }

                    $item = $batch->barang;
                    if (! $item || ! $item->is_active) {
                        continue;
                    }

                    $ageDays = $this->batchAgeDays($batch, $today);
                    if ($ageDays < $thresholdDays) {
                        continue;
                    }

                    if ($hasEpisodes) {
                        Cache::lock('inventory-aging-episode:'.$batch->id, 20)->block(5, function () use ($batch, $today, $thresholdDays, &$opened): void {
                            DB::transaction(function () use ($batch, $today, $thresholdDays, &$opened): void {
                                $freshBatch = BarangMasuk::with('barang:id,name,unit,is_active')->whereKey($batch->id)->lockForUpdate()->first();
                                if (! $freshBatch || $freshBatch->reversed_at !== null || (int) $freshBatch->remaining_quantity <= 0) {
                                    return;
                                }
                                if (! ($freshBatch->barang?->is_active ?? false)) {
                                    return;
                                }
                                $currentAge = $this->batchAgeDays($freshBatch, $today);
                                if ($currentAge < $thresholdDays) {
                                    return;
                                }

                                $existing = DB::table('inventory_stock_episodes')
                                    ->where('alert_type', 'aging_stock')
                                    ->where('barang_masuk_id', $freshBatch->id)
                                    ->whereNull('closed_at')
                                    ->lockForUpdate()
                                    ->first();

                                if ($existing) {
                                    return;
                                }

                                DB::table('inventory_stock_episodes')->insert([
                                    'barang_id' => $freshBatch->barang_id,
                                    'barang_masuk_id' => $freshBatch->id,
                                    'alert_type' => 'aging_stock',
                                    'opening_quantity' => (int) $freshBatch->remaining_quantity,
                                    'threshold_days' => $thresholdDays,
                                    'age_days' => $currentAge,
                                    'opened_at' => now(),
                                    'delivered_at' => null,
                                ]);
                                $opened++;
                            }, 3);
                        });
                    } else {
                        $remaining = (int) $batch->remaining_quantity;
                        $remainingDisplay = InventoryDisplay::quantity($remaining, $item->unit);
                        $this->sendToEligible('aging:'.$batch->id.':'.$thresholdDays, [
                            'type' => 'aging_stock',
                            'title' => 'Persediaan Lama',
                            'message' => "{$item->name} ({$item->id}) memiliki sisa persediaan sebanyak {$remainingDisplay} yang telah tersimpan selama {$ageDays} hari.",
                            'barang_id' => $item->id,
                            'barang_name' => $item->name,
                            'unit' => $item->unit,
                            'batch_id' => $batch->id,
                            'kode_barang_masuk' => $batch->displayCode(),
                            'tanggal_masuk' => $batch->tanggal_masuk->format('Y-m-d'),
                            'remaining_at_alert' => $remaining,
                            'age_days' => $ageDays,
                            'threshold_days' => $thresholdDays,
                            'url' => route('persediaan.index', ['q' => $item->id]),
                            'created_at' => now()->toIso8601String(),
                        ], 'data_persediaan');
                    }
                }
            });

        if ($hasEpisodes) {
            $delivered = $this->deliverPendingAgingEpisodes($onlyBarangId);
        }

        return [
            'enabled' => true,
            'threshold_days' => $thresholdDays,
            'opened' => $opened,
            'closed' => $closed,
            'delivered' => $delivered,
        ];
    }

    public function deliverPendingAgingEpisodes(?string $onlyBarangId = null): int
    {
        if (! InventoryStockEpisodes::available() || ! Schema::hasColumn('inventory_stock_episodes', 'barang_masuk_id')) {
            return 0;
        }

        $deliveredCount = 0;

        DB::table('inventory_stock_episodes')
            ->where('alert_type', 'aging_stock')
            ->when($onlyBarangId !== null, fn ($q) => $q->where('barang_id', $onlyBarangId))
            ->whereNull('closed_at')
            ->whereNull('delivered_at')
            ->orderBy('id')
            ->chunkById(100, function ($episodes) use (&$deliveredCount): void {
                $batchIds = $episodes->pluck('barang_masuk_id')->filter()->all();
                $batches = BarangMasuk::with('barang:id,name,unit,is_active')->whereIn('id', $batchIds)->get()->keyBy('id');

                foreach ($episodes as $episode) {
                    $batch = $batches->get($episode->barang_masuk_id);
                    if (! $batch || ! $batch->barang) {
                        continue;
                    }

                    DB::transaction(function () use ($episode, $batch, &$deliveredCount): void {
                        $locked = DB::table('inventory_stock_episodes')
                            ->where('id', $episode->id)
                            ->whereNull('delivered_at')
                            ->whereNull('closed_at')
                            ->lockForUpdate()
                            ->first();
                        if (! $locked) {
                            return;
                        }

                        $item = $batch->barang;
                        $remaining = (int) $locked->opening_quantity;
                        $remainingDisplay = InventoryDisplay::quantity($remaining, $item->unit);
                        $ageDays = (int) ($locked->age_days ?? 0);
                        $thresholdDays = (int) ($locked->threshold_days ?? InventorySettingService::agingDays());
                        $dedupeKey = 'aging-episode:'.$locked->id;

                        $payload = [
                            'type' => 'aging_stock',
                            'episode_id' => $locked->id,
                            'dedupe_key' => $dedupeKey,
                            'barang_id' => $item->id,
                            'barang_name' => $item->name,
                            'unit' => $item->unit,
                            'batch_id' => $batch->id,
                            'kode_barang_masuk' => $batch->displayCode(),
                            'tanggal_masuk' => $batch->tanggal_masuk->format('Y-m-d'),
                            'remaining_at_alert' => $remaining,
                            'age_days' => $ageDays,
                            'threshold_days' => $thresholdDays,
                            'title' => 'Persediaan Lama',
                            'message' => "{$item->name} ({$item->id}) memiliki sisa persediaan sebanyak {$remainingDisplay} yang telah tersimpan selama {$ageDays} hari.",
                            'url' => route('persediaan.index', ['q' => $item->id]),
                            'created_at' => $locked->opened_at,
                        ];

                        User::query()->where('status', 'active')->with('role')->chunkById(100, function ($users) use ($dedupeKey, $payload): void {
                            foreach ($users as $user) {
                                if (! $user->hasPermission('data_persediaan', 'read')) {
                                    continue;
                                }
                                if ($user->notifications()->where('data->dedupe_key', $dedupeKey)->exists()) {
                                    continue;
                                }
                                $user->notify(new InventoryNotification($payload));
                            }
                        });

                        DB::table('inventory_stock_episodes')
                            ->where('id', $locked->id)
                            ->update(['delivered_at' => now()]);
                        $deliveredCount++;
                    }, 3);
                }
            });

        return $deliveredCount;
    }

    public function batchAgeDays(BarangMasuk $batch, ?CarbonImmutable $today = null): int
    {
        return app(InventoryAgingService::class)->ageDays($batch, $today);
    }

    private function sendToEligible(string $key, array $payload, string $permission): void
    {
        User::query()->where('status', 'active')->with('role')->chunkById(100, function ($users) use ($key, $payload, $permission): void {
            foreach ($users as $user) {
                if (! $user->hasPermission($permission, 'read')) {
                    continue;
                }
                try {
                    Cache::lock('inventory-notification:'.hash('sha256', $user->id.':'.$key), 30)->block(5, function () use ($user, $key, $payload): void {
                        if ($user->notifications()->where('data->dedupe_key', $key)->exists()) {
                            return;
                        }
                        $user->notify(new InventoryNotification($payload + ['dedupe_key' => $key]));
                    });
                } catch (\Throwable $exception) {
                    Log::warning('Inventory notification delivery failed.', ['user_id' => $user->id, 'error' => $exception->getMessage()]);
                }
            }
        });
    }
}
