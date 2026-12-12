<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FifoHistoryBackfill
{
    public function apply(): void
    {
        DB::transaction(function (): void {
            Barang::orderBy('id')->lockForUpdate()->get();
            $report = app(FifoHistoryAudit::class)->report();
            foreach ($report as $item) {
                if ($item['errors'] !== []) {
                    throw ValidationException::withMessages(['history' => implode('; ', $item['errors'])]);
                }
            }
            foreach ($report as $item) {
                if (app(InventoryStockService::class)->ready($item['item_id'])) {
                    continue;
                }
                $issues = BarangKeluar::where('barang_id', $item['item_id'])->get();
                // Mixed posted/reconstructed data needs a dedicated migration review.
                if ($issues->contains(fn ($entry) => $entry->fifo_processed_at !== null || $entry->alokasis()->exists())) {
                    throw ValidationException::withMessages(['history' => 'Mixed FIFO and historical data requires manual reconciliation.']);
                }
                foreach ($item['remaining'] as $id => $quantity) {
                    BarangMasuk::whereKey($id)->update(['remaining_quantity' => $quantity]);
                }
                foreach ($issues as $entry) {
                    $total = 0;
                    foreach ($item['allocations'] as $allocation) {
                        if ($allocation['outgoing_id'] !== $entry->id) {
                            continue;
                        }
                        $batch = BarangMasuk::findOrFail($allocation['incoming_id']);
                        $cost = InventoryMoney::total($batch->harga_beli, $allocation['quantity']);
                        $total += $cost;
                        $entry->alokasis()->create([
                            'barang_masuk_id' => $batch->id, 'quantity' => $allocation['quantity'],
                            'unit_cost' => $batch->harga_beli, 'total_cost' => InventoryMoney::decimal($cost),
                            'origin' => 'reconstructed',
                        ]);
                    }
                    $entry->update([
                        'original_hpp' => $entry->hpp, 'original_total_hpp' => $entry->total_hpp,
                        'hpp' => InventoryMoney::decimal(intdiv($total, $entry->jumlah_keluar) + (($total % $entry->jumlah_keluar) * 2 >= $entry->jumlah_keluar ? 1 : 0)),
                        'total_hpp' => InventoryMoney::decimal($total), 'fifo_processed_at' => now(),
                    ]);
                }
            }
        });
    }
}
