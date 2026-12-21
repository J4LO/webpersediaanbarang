<?php

namespace App\Services;

use App\Models\BarangMasuk;
use App\Support\InventoryTime;
use Carbon\CarbonImmutable;

final class InventoryAgingService
{
    public function ageDays(BarangMasuk $batch, ?CarbonImmutable $today = null): int
    {
        $tz = InventoryTime::businessTimezone();
        $reference = $today ?? InventoryTime::businessToday();
        $entryDate = CarbonImmutable::parse($batch->tanggal_masuk->format('Y-m-d'), $tz)->startOfDay();

        return (int) $entryDate->diffInDays($reference, false);
    }

    /**
     * Distribusi stok batch FIFO aktif per kelompok umur tetap.
     * Independen dari status toggle notifikasi atau task scheduler.
     *
     * @return array{
     *   business_date: string,
     *   timezone: string,
     *   groups: list<array{key: string, label: string, color: string, quantity: int, batches: int}>,
     *   total_aged_stock: int,
     *   total_batch_stock: int,
     *   future_stock: int,
     *   future_batches: int,
     *   has_stock: bool
     * }
     */
    public function distribution(?CarbonImmutable $today = null): array
    {
        $reference = $today ?? InventoryTime::businessToday();

        $buckets = [
            '0_30' => ['key' => '0_30', 'label' => '0–30 hari', 'color' => '#284034', 'quantity' => 0, 'batches' => 0],
            '31_60' => ['key' => '31_60', 'label' => '31–60 hari', 'color' => '#508064', 'quantity' => 0, 'batches' => 0],
            '61_89' => ['key' => '61_89', 'label' => '61–89 hari', 'color' => '#EAB308', 'quantity' => 0, 'batches' => 0],
            '90_plus' => ['key' => '90_plus', 'label' => '90 hari atau lebih', 'color' => '#EA580C', 'quantity' => 0, 'batches' => 0],
        ];

        $totalAgedStock = 0;
        $totalBatchStock = 0;
        $futureStock = 0;
        $futureBatches = 0;

        BarangMasuk::query()
            ->whereNull('reversed_at')
            ->where('remaining_quantity', '>', 0)
            ->orderBy('id')
            ->chunkById(200, function ($batches) use ($reference, &$buckets, &$totalAgedStock, &$totalBatchStock, &$futureStock, &$futureBatches): void {
                foreach ($batches as $batch) {
                    $qty = (int) $batch->remaining_quantity;
                    if ($qty <= 0) {
                        continue;
                    }

                    $totalBatchStock += $qty;
                    $age = $this->ageDays($batch, $reference);

                    if ($age < 0) {
                        $futureStock += $qty;
                        $futureBatches++;

                        continue;
                    }

                    $totalAgedStock += $qty;
                    $key = match (true) {
                        $age <= 30 => '0_30',
                        $age <= 60 => '31_60',
                        $age <= 89 => '61_89',
                        default => '90_plus',
                    };

                    $buckets[$key]['quantity'] += $qty;
                    $buckets[$key]['batches']++;
                }
            });

        return [
            'business_date' => $reference->format('d-m-Y'),
            'timezone' => InventoryTime::businessTimezone(),
            'groups' => array_values($buckets),
            'total_aged_stock' => $totalAgedStock,
            'total_batch_stock' => $totalBatchStock,
            'future_stock' => $futureStock,
            'future_batches' => $futureBatches,
            'has_stock' => $totalBatchStock > 0,
        ];
    }
}
