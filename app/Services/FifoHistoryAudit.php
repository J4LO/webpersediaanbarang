<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use Illuminate\Support\Facades\Schema;

class FifoHistoryAudit
{
    /** Read-only reconstruction; never treats reconstructed allocation as physical evidence. */
    public function report(): array
    {
        $report = [];
        foreach (Barang::orderBy('id')->get() as $item) {
            $batches = BarangMasuk::where('barang_id', $item->id)->when(Schema::hasColumn('barang_masuks', 'reversed_at'), fn ($query) => $query->whereNull('reversed_at'))
                ->orderBy('tanggal_masuk')->orderBy('id')->get();
            $remaining = $batches->pluck('jumlah_barang', 'id')->all();
            $errors = [];
            $allocations = [];
            $issues = BarangKeluar::where('barang_id', $item->id)->when(Schema::hasColumn('barang_keluars', 'reversed_at'), fn ($query) => $query->whereNull('reversed_at'))
                ->orderBy('tanggal_keluar')->orderBy('id')->get();
            foreach ($batches as $batch) {
                if ($batch->jumlah_barang < 1 || $batch->tanggal_masuk === null) {
                    $errors[] = 'Invalid receipt '.$batch->id;
                }
                try {
                    InventoryMoney::cents($batch->harga_beli);
                    if ($batch->harga_beli !== $batch->hpp) {
                        $errors[] = 'Acquisition cost differs from HPP for receipt '.$batch->id;
                    }
                } catch (\Throwable $exception) {
                    $errors[] = 'Invalid acquisition cost for receipt '.$batch->id;
                }
            }
            foreach ($issues as $issue) {
                $needed = (int) $issue->jumlah_keluar;
                if ($needed < 1 || $issue->tanggal_keluar === null) {
                    $errors[] = 'Invalid issue '.$issue->id;
                }
                foreach ($batches as $batch) {
                    if ($needed <= 0) {
                        break;
                    }
                    if ($batch->tanggal_masuk > $issue->tanggal_keluar) {
                        continue;
                    }
                    $take = min($needed, $remaining[$batch->id]);
                    if ($take <= 0) {
                        continue;
                    }
                    $allocations[] = ['outgoing_id' => $issue->id, 'incoming_id' => $batch->id, 'quantity' => $take, 'origin' => 'reconstructed'];
                    $remaining[$batch->id] -= $take;
                    $needed -= $take;
                }
                if ($needed > 0) {
                    $errors[] = 'Historical shortage for issue '.$issue->id.': '.$needed;
                }
            }
            $report[] = [
                'item_id' => $item->id, 'incoming' => $batches->sum('jumlah_barang'),
                'outgoing' => $issues->sum('jumlah_keluar'),
                'aggregate_stock' => $batches->sum('jumlah_barang') - $issues->sum('jumlah_keluar'),
                'reconstructed_stock' => array_sum($remaining), 'remaining' => $remaining,
                'allocations' => $allocations, 'errors' => $errors,
            ];
        }

        return $report;
    }
}
