<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\User;
use App\Notifications\InventoryNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryNotificationService
{
    public function transaction(string $type, BarangMasuk|BarangKeluar $entry): void
    {
        $item = Barang::query()->find($entry->barang_id);
        if (! $item) {
            return;
        }
        $qty = $entry instanceof BarangMasuk ? $entry->jumlah_barang : $entry->jumlah_keluar;
        $this->sendToEligible('transaction:'.$type.':'.$entry->getKey(), [
            'type' => $type,
            'title' => $type === 'stock_in' ? 'Barang Masuk Berhasil' : 'Barang Keluar Berhasil',
            'message' => "Sebanyak {$qty} unit {$item->name} telah ".($type === 'stock_in' ? 'ditambahkan ke' : 'dikeluarkan dari').' persediaan.',
            'url' => route($type === 'stock_in' ? 'barang-masuk.index' : 'barang-keluar.index'),
            'created_at' => now()->toIso8601String(),
        ], $type === 'stock_in' ? 'barang_masuk' : 'barang_keluar');
    }

    public static function stockAlertCopy(string $type, string $itemName, int $quantity): array
    {
        $isOutOfStock = $type === 'out_of_stock';

        return [
            'title' => $isOutOfStock ? 'Persediaan Barang Habis' : 'Persediaan Barang Menipis',
            'message' => $isOutOfStock
                ? "Persediaan {$itemName} telah habis."
                : "Persediaan {$itemName} tersisa {$quantity} unit. Segera lakukan penambahan persediaan.",
        ];
    }

    public function checkStock(Barang $item): void
    {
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

        // An unused master has no stock transition to report.
        if (! BarangMasuk::where('barang_id', $item->id)->exists()) {
            return;
        }
        if (! app(InventoryStockService::class)->ready($item->id)) {
            return;
        }
        $stock = (int) BarangMasuk::where('barang_id', $item->id)->whereNull('reversed_at')->sum('remaining_quantity');
        $type = $stock <= 0 ? 'out_of_stock' : ($stock <= (int) $item->minimum_stock ? 'low_stock' : null);
        if (! $type) {
            return;
        }
        $copy = self::stockAlertCopy($type, $item->name, $stock);
        $this->sendToEligible('stock:'.$item->id.':'.$type.':'.$stock, [
            'type' => $type,
            'title' => $copy['title'],
            'message' => $copy['message'],
            'url' => route('persediaan.index'),
            'created_at' => now()->toIso8601String(),
        ], 'data_persediaan');
    }

    public function agingBatches(): void
    {
        BarangMasuk::query()->whereNull('reversed_at')->where('remaining_quantity', '>', 0)->whereDate('tanggal_masuk', '<=', now()->subDays((int) config('inventory.aging_days', 90)))
            ->with('barang')->chunkById(100, function ($batches): void {
                foreach ($batches as $batch) {
                    if (! app(InventoryStockService::class)->ready($batch->barang_id)) {
                        continue;
                    }
                    $item = $batch->barang;
                    if (! $item) {
                        continue;
                    }
                    $this->sendToEligible('aging:'.$batch->id.':'.config('inventory.aging_days', 90), [
                        'type' => 'aging_stock', 'title' => 'Peringatan Persediaan Lama',
                        'message' => "Batch {$item->name} masih memiliki persediaan dan telah tersimpan lebih dari ".config('inventory.aging_days', 90).' hari.',
                        'url' => route('barang-masuk.index'), 'created_at' => now()->toIso8601String(),
                    ], 'data_persediaan');
                }
            });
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
