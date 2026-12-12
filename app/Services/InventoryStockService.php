<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

class InventoryStockService
{
    public function ready(?string $itemId = null): bool
    {
        return ! BarangMasuk::when($itemId !== null, fn ($query) => $query->where('barang_id', $itemId))
            ->whereNull('remaining_quantity')->exists()
            && ! BarangKeluar::when($itemId !== null, fn ($query) => $query->where('barang_id', $itemId))
                ->whereNull('fifo_processed_at')->exists();
    }

    public function rows(): Collection
    {
        $incoming = BarangMasuk::whereNull('reversed_at')->get()->groupBy('barang_id');
        $outgoing = BarangKeluar::whereNull('reversed_at')->get()->groupBy('barang_id');

        return Barang::orderBy('id')->get()->map(function (Barang $item) use ($incoming, $outgoing): array {
            $batches = $incoming->get($item->id, collect());
            $issues = $outgoing->get($item->id, collect());
            $ready = $batches->every(fn ($batch) => $batch->remaining_quantity !== null)
                && $issues->every(fn ($entry) => $entry->fifo_processed_at !== null);
            $balance = BigInteger::zero();
            foreach ($batches as $batch) {
                $balance = $balance->plus($ready ? $batch->remaining_quantity : $batch->jumlah_barang);
            }
            if (! $ready) {
                foreach ($issues as $entry) {
                    $balance = $balance->minus($entry->jumlah_keluar);
                }
            }
            $stock = $balance->toInt();
            $value = BigDecimal::of('0.00');
            if ($ready) {
                foreach ($batches as $batch) {
                    if ($batch->remaining_quantity > 0) {
                        $value = $value->plus(BigDecimal::of($batch->harga_beli)->multipliedBy($batch->remaining_quantity));
                    }
                }
            }

            return [
                'inventory_id' => 'INV-'.preg_replace('/^BRG-/', '', $item->id),
                'item_id' => $item->id, 'item_name' => $item->name, 'stock' => $stock,
                'hpp' => $ready && $stock > 0 ? (string) $value->dividedBy($stock, 2, RoundingMode::HalfUp) : '0.00',
                'inventory_value' => $ready ? (string) $value : null,
                'fifo_ready' => $ready,
            ];
        });
    }
}
