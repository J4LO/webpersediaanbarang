<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\User;
use App\Notifications\InventoryNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class InventoryStockEpisodes
{
    public static function available(): bool
    {
        return Schema::hasTable('inventory_stock_episodes');
    }

    /** Called while holding the item's inventory writer lock. */
    public function record(Barang $item, int $delta = 0): void
    {
        $open = DB::table('inventory_stock_episodes')->where('barang_id', $item->id)
            ->whereNull('closed_at')->lockForUpdate()->first();
        $stock = (int) BarangMasuk::where('barang_id', $item->id)->whereNull('reversed_at')->sum('remaining_quantity');
        $type = null;
        if ($stock > 0 && $stock <= $item->minimum_stock) {
            $type = 'low_stock';
        } elseif ($stock === 0 && ($delta < 0 || $open?->alert_type === 'out_of_stock')) {
            $type = 'out_of_stock';
        }
        if ($type === $open?->alert_type) {
            return;
        }
        if ($open) {
            DB::table('inventory_stock_episodes')->where('id', $open->id)->update(['closed_at' => now()]);
        }
        if ($type !== null) {
            DB::table('inventory_stock_episodes')->insert([
                'barang_id' => $item->id, 'alert_type' => $type,
                'opening_quantity' => $stock, 'opened_at' => now(),
            ]);
        }
    }

    /** Inbox rows and completion marker commit together, in the item's posting order. */
    public function deliver(string $itemId): void
    {
        DB::transaction(function () use ($itemId): void {
            $item = Barang::whereKey($itemId)->lockForUpdate()->firstOrFail();
            $pending = DB::table('inventory_stock_episodes')->where('barang_id', $itemId)
                ->whereNull('delivered_at')->orderBy('id')->lockForUpdate()->get();
            foreach ($pending as $episode) {
                $copy = InventoryNotificationService::stockAlertCopy(
                    (string) $episode->alert_type,
                    (string) $item->name,
                    (int) $episode->opening_quantity
                );
                $payload = [
                    'type' => $episode->alert_type, 'episode_id' => $episode->id,
                    'dedupe_key' => 'stock-episode:'.$episode->id,
                    'title' => $copy['title'],
                    'message' => $copy['message'],
                    'url' => route('persediaan.index'), 'created_at' => $episode->opened_at,
                ];
                User::where('status', 'active')->with('role')->eachById(function (User $user) use ($payload): void {
                    if ($user->hasPermission('data_persediaan', 'read')) {
                        $user->notify(new InventoryNotification($payload));
                    }
                });
                DB::table('inventory_stock_episodes')->where('id', $episode->id)->update(['delivered_at' => now()]);
            }
        }, 3);
    }

    public function retryPending(): void
    {
        if (self::available()) {
            DB::table('inventory_stock_episodes')->whereNull('delivered_at')->select('barang_id')->distinct()
                ->orderBy('barang_id')->pluck('barang_id')->each(fn ($id) => $this->deliver($id));
        }
    }
}
