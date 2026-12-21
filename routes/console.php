<?php

use App\Services\FifoHistoryAudit;
use App\Services\FifoHistoryBackfill;
use App\Services\InventoryNotificationService;
use App\Services\InventoryStockEpisodes;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('inventory:notify-aging', function (): int {
    return Artisan::call('inventory:check-aging-stock', [], $this->getOutput());
})->purpose('Alias untuk perintah pemeriksaan persediaan lama (inventory:check-aging-stock).');

Schedule::command('inventory:check-aging-stock')
    ->dailyAt('00:00')
    ->timezone(config('inventory.timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

Artisan::command('inventory:fifo-audit', function (): void {
    $this->line(json_encode(app(FifoHistoryAudit::class)->report(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
})->purpose('Read-only FIFO history reconstruction and reconciliation report.');

Artisan::command('inventory:fifo-backfill {--apply} {--approve-historical-repricing}', function (): int {
    if (! $this->option('apply')) {
        $this->line(json_encode(app(FifoHistoryAudit::class)->report(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return 0;
    }
    if (! $this->option('approve-historical-repricing') || ! $this->confirm('Backup verified, writers stopped, and historical repricing approved?', false)) {
        $this->error('Backfill requires explicit approval and a verified backup.');

        return 1;
    }
    app(FifoHistoryBackfill::class)->apply();
    $this->info('Reconstructed FIFO recorded; historical HPP snapshots retained. No notifications sent.');

    return 0;
})->purpose('Dry-run by default; approved historical FIFO reconstruction.');
