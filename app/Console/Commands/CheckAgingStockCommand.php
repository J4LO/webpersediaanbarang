<?php

namespace App\Console\Commands;

use App\Services\InventoryNotificationService;
use App\Services\InventoryStockEpisodes;
use App\Support\InventoryTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckAgingStockCommand extends Command
{
    protected $signature = 'inventory:check-aging-stock';

    protected $description = 'Periksa batch penerimaan FIFO yang telah mencapai batas umur persediaan lama secara idempoten.';

    public function handle(InventoryNotificationService $notificationService): int
    {
        try {
            app(InventoryStockEpisodes::class)->retryPending();
            $summary = $notificationService->agingBatches();

            Log::info('Pemeriksaan persediaan lama selesai dijalankan.', $summary + [
                'timezone' => InventoryTime::businessTimezone(),
                'business_date' => InventoryTime::businessToday()->format('Y-m-d'),
            ]);

            $this->info(sprintf(
                'Pemeriksaan persediaan lama selesai (status: %s, batas: %d hari, episode dibuka: %d, episode diselesaikan: %d, notifikasi baru: %d).',
                $summary['enabled'] ? 'aktif' : 'nonaktif',
                $summary['threshold_days'],
                $summary['opened'],
                $summary['closed'],
                $summary['delivered']
            ));

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            Log::error('Pemeriksaan persediaan lama gagal dijalankan.', [
                'error' => $exception->getMessage(),
                'timezone' => InventoryTime::businessTimezone(),
            ]);

            $this->error('Pemeriksaan persediaan lama gagal: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
