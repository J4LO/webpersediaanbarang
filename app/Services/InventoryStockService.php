<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Support\InventoryDisplay;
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

            $minimumStock = (int) $item->minimum_stock;
            [$stockState, $stockStatus] = $this->resolveStockState($stock, $minimumStock);

            return [
                'inventory_id' => $this->inventoryIdFor($item->id),
                'item_id' => $item->id,
                'item_name' => $item->name,
                'category' => (string) ($item->category ?? ''),
                'unit' => (string) ($item->unit ?? ''),
                'stock' => $stock,
                'minimum_stock' => $minimumStock,
                'stock_state' => $stockState,
                'stock_status' => $stockStatus,
                'is_active' => (bool) $item->is_active,
                'hpp' => $ready && $stock > 0 ? (string) $value->dividedBy($stock, 2, RoundingMode::HalfUp) : '0.00',
                'inventory_value' => $ready ? (string) $value : null,
                'fifo_ready' => $ready,
            ];
        });
    }

    public function detail(string $itemId): array
    {
        $item = Barang::query()->findOrFail($itemId);
        $summary = $this->rows()->firstWhere('item_id', $item->id);

        $activeBatches = BarangMasuk::query()
            ->where('barang_id', $item->id)
            ->whereNull('reversed_at')
            ->where('remaining_quantity', '>', 0)
            ->orderBy('tanggal_masuk')
            ->orderBy('id')
            ->get([
                'id',
                'kode_barang_masuk',
                'tanggal_masuk',
                'jumlah_barang',
                'remaining_quantity',
                'harga_beli',
            ]);

        $totalRemaining = 0;
        $totalValue = BigDecimal::of('0.00');

        $batches = $activeBatches->map(function (BarangMasuk $batch) use (&$totalRemaining, &$totalValue): array {
            $remaining = (int) $batch->remaining_quantity;
            $unitCost = BigDecimal::of((string) $batch->harga_beli);
            $batchValue = $unitCost->multipliedBy($remaining);

            $totalRemaining += $remaining;
            $totalValue = $totalValue->plus($batchValue);

            return [
                'id' => $batch->id,
                'code' => $batch->displayCode(),
                'tanggal_masuk' => InventoryDisplay::date($batch->tanggal_masuk),
                'jumlah_masuk' => (int) $batch->jumlah_barang,
                'sisa_stok' => $remaining,
                'harga_perolehan' => (string) $unitCost->toScale(2, RoundingMode::HalfUp),
                'harga_perolehan_formatted' => InventoryDisplay::rupiah((string) $unitCost->toScale(2, RoundingMode::HalfUp)),
                'nilai_sisa' => (string) $batchValue->toScale(2, RoundingMode::HalfUp),
                'nilai_sisa_formatted' => InventoryDisplay::rupiah((string) $batchValue->toScale(2, RoundingMode::HalfUp)),
            ];
        })->values()->all();

        $stock = (int) ($summary['stock'] ?? $totalRemaining);
        $fifoReady = (bool) ($summary['fifo_ready'] ?? true);
        $totalValueString = (string) $totalValue->toScale(2, RoundingMode::HalfUp);
        $hppValue = (string) ($summary['hpp'] ?? '0.00');

        return [
            'inventory_id' => $summary['inventory_id'] ?? $this->inventoryIdFor($item->id),
            'item_id' => $item->id,
            'item_name' => $item->name,
            'category' => (string) ($item->category ?? '-'),
            'unit' => (string) ($item->unit ?? '-'),
            'is_active' => (bool) $item->is_active,
            'stock' => $stock,
            'minimum_stock' => (int) $item->minimum_stock,
            'stock_state' => $summary['stock_state'] ?? 'empty',
            'stock_status' => $summary['stock_status'] ?? __('Habis'),
            'fifo_ready' => $fifoReady,
            'hpp' => $hppValue,
            'hpp_formatted' => $fifoReady ? InventoryDisplay::rupiah($hppValue) : 'Belum direkonsiliasi',
            'inventory_value' => $summary['inventory_value'] ?? $totalValueString,
            'inventory_value_formatted' => ($summary['inventory_value'] ?? null) === null
                ? 'Belum direkonsiliasi'
                : InventoryDisplay::rupiah((string) $summary['inventory_value']),
            'batches' => $batches,
            'total_batch_remaining' => $totalRemaining,
            'total_batch_value' => $totalValueString,
            'total_batch_value_formatted' => InventoryDisplay::rupiah($totalValueString),
        ];
    }

    public function resolveStockState(int $stock, int $minimumStock): array
    {
        if ($stock < 0) {
            return ['anomaly', __('Anomali Saldo')];
        }
        if ($stock === 0) {
            return ['empty', __('Habis')];
        }
        if ($stock <= $minimumStock) {
            return ['low', __('Menipis')];
        }

        return ['available', __('Tersedia')];
    }

    private function inventoryIdFor(string $itemId): string
    {
        if (preg_match('/^BRG-(\d+)$/', $itemId, $matches) === 1) {
            return 'INV-'.str_pad((string) ((int) $matches[1]), 3, '0', STR_PAD_LEFT);
        }

        return 'INV-'.preg_replace('/^BRG-/', '', $itemId);
    }
}
