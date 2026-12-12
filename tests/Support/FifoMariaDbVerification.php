<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoHistoryBackfill;
use App\Services\FifoInventoryService;
use App\Services\InventoryStockService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$worker = ($argv[1] ?? '') === '--worker';
$resultPath = storage_path('app/private/fifo-reconciliation/clone-result.json');
$cloneName = $worker || ($argv[1] ?? '') === '--database' ? $argv[2] : json_decode(file_get_contents($resultPath), true, flags: JSON_THROW_ON_ERROR)['clone'];
$config = config('database.connections.'.config('database.default'));
if (! preg_match('/^fifo_clone_[a-zA-Z0-9_]+$/D', $cloneName) || $config['database'] === $cloneName) {
    throw new RuntimeException('Clone guard rejected connection.');
}
$config['database'] = $cloneName;
$config['url'] = null;
config(['database.connections.fifo_qa' => $config, 'database.default' => 'fifo_qa', 'cache.default' => 'array', 'mail.default' => 'array']);
$db = DB::connection();
if ($db->selectOne('SELECT DATABASE() AS name')->name !== $cloneName) {
    throw new RuntimeException('Destination mismatch.');
}
Notification::fake();
if ($worker) {
    while (microtime(true) < (float) $argv[5]) {
        usleep(1000);
    }
    if ($argv[3] === 'issue') {
        try {
            app(FifoInventoryService::class)->issue(['barang_id' => $argv[4], 'pengguna_id' => 1, 'tanggal_keluar' => '2026-12-11', 'jumlah_keluar' => 7]);
            echo 'committed';
        } catch (ValidationException $exception) {
            echo 'insufficient';
        }
    } else {
        [$first, $second] = explode(',', $argv[4]);
        $attempts = 0;
        $db->transaction(function () use ($db, $first, $second, &$attempts): void {
            $attempts++;
            $db->table('barangs')->where('id', $first)->lockForUpdate()->first();
            if ($attempts === 1) {
                usleep(300000);
            }
            $db->table('barangs')->where('id', $second)->lockForUpdate()->first();
        }, 3);
        echo (string) $attempts;
    }
    exit;
}

$checks = [];
$notificationCountBefore = $db->table('notifications')->count();
$service = app(FifoInventoryService::class);
$suffix = substr(bin2hex(random_bytes(4)), 0, 8);
$itemId = 'QA-FIFO-'.$suffix;
$concurrentId = 'QA-CONC-'.$suffix;
foreach ([$itemId, $concurrentId] as $id) {
    Barang::create(['id' => $id, 'name' => 'Synthetic FIFO QA', 'category' => 'QA-SYNTHETIC', 'unit' => 'Unit', 'price' => '1.00']);
}
$supplier = Supplier::firstOrFail();
$receive = fn ($id, $qty, $date, $cost) => $service->receive(['barang_id' => $id, 'pengguna_id' => 1, 'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name, 'jumlah_barang' => $qty, 'tanggal_masuk' => $date, 'hpp' => $cost]);
$a = $receive($itemId, 10, '2026-12-01', '100000.00');
$b = $receive($itemId, 15, '2026-12-05', '120000.00');
$c = $receive($itemId, 20, '2026-12-10', '150000.00');
$issue = $service->issue(['barang_id' => $itemId, 'pengguna_id' => 1, 'tanggal_keluar' => '2026-12-11', 'jumlah_keluar' => 18]);
$checks['multi_batch_costing'] = $issue->total_hpp === '1960000.00' && $issue->alokasis()->pluck('quantity')->all() === [10, 8];
$row = app(InventoryStockService::class)->rows()->firstWhere('item_id', $itemId);
$checks['remaining_value'] = $row['inventory_value'] === '3840000.00' && $row['stock'] === 27;
$beforeCount = BarangKeluar::count();
try {
    $service->issue(['barang_id' => $itemId, 'pengguna_id' => 1, 'tanggal_keluar' => '2026-12-11', 'jumlah_keluar' => 99]);
    $checks['rollback_shortage'] = false;
} catch (ValidationException $exception) {
    $checks['rollback_shortage'] = BarangKeluar::count() === $beforeCount && BarangMasuk::where('barang_id', $itemId)->sum('remaining_quantity') === '27';
}
$service->reverse($issue, 1);
$checks['reversal'] = (int) BarangMasuk::where('barang_id', $itemId)->sum('remaining_quantity') === 45 && $issue->fresh()->reversed_by === 1;
foreach (['remaining' => fn () => $db->table('barang_masuks')->where('id', $a->id)->update(['remaining_quantity' => 11]),
    'foreign_key' => fn () => $db->table('barang_keluar_alokasis')->insert(['barang_keluar_id' => 999999999, 'barang_masuk_id' => $a->id, 'quantity' => 1, 'unit_cost' => '0.01', 'total_cost' => '0.01']),
    'positive_quantity' => fn () => $db->table('barang_keluar_alokasis')->insert(['barang_keluar_id' => $issue->id, 'barang_masuk_id' => $c->id, 'quantity' => 0, 'unit_cost' => '0.01', 'total_cost' => '0.01'])] as $name => $action) {
    try {
        $action();
        $checks[$name] = false;
    } catch (QueryException $exception) {
        $checks[$name] = true;
    }
}
$checks['decimal_precision'] = $receive($concurrentId, 10, '2026-12-01', '123.45')->harga_beli === '123.45';
function parallelWorkers(string $cloneName, string $mode, array $arguments): array
{
    $start = microtime(true) + 1;
    $processes = [];
    foreach ($arguments as $argument) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $cloneName, $mode, $argument, (string) $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $processes[] = [$process, $pipes];
    }
    $results = [];
    foreach ($processes as [$process, $pipes]) {
        $results[] = trim(stream_get_contents($pipes[1]));
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || $error !== '') {
            throw new RuntimeException($error);
        }
    }
    sort($results);

    return $results;
}
$workers = parallelWorkers($cloneName, 'issue', [$concurrentId, $concurrentId]);
$checks['concurrency'] = $workers === ['committed', 'insufficient'] && (int) BarangMasuk::where('barang_id', $concurrentId)->sum('remaining_quantity') === 3;
$deadlocks = parallelWorkers($cloneName, 'deadlock', [$itemId.','.$concurrentId, $concurrentId.','.$itemId]);
$checks['deadlock_retry'] = $deadlocks === ['1', '2'];
$checks['notifications_unchanged'] = $db->table('notifications')->count() === $notificationCountBefore;
// Successful reconstruction is tested on a separate, clean synthetic database.
$cleanName = $cloneName.'_qa_'.bin2hex(random_bytes(2));
if (strlen($cleanName) > 64 || ! str_starts_with($cleanName, 'fifo_clone_')) {
    throw new RuntimeException('Unsafe QA schema.');
}
$db->statement('CREATE DATABASE `'.$cleanName.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$config['database'] = $cleanName;
config(['database.connections.fifo_clean' => $config, 'database.default' => 'fifo_clean']);
Artisan::call('migrate', ['--database' => 'fifo_clean', '--force' => true]);
$actor = User::factory()->create();
$receipt = BarangMasuk::create(['kode_barang_masuk' => 'QA-LEGACY-IN', 'barang_id' => 'BRG-001', 'pengguna_id' => $actor->id, 'supplier_id' => 'SUP-001', 'supplier_name' => 'Synthetic', 'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-01', 'harga_beli' => '100.01', 'hpp' => '100.01', 'total_harga' => '1000.10']);
$legacy = BarangKeluar::create(['kode_barang_keluar' => 'QA-LEGACY-OUT', 'barang_id' => 'BRG-001', 'pengguna_id' => $actor->id, 'jumlah_keluar' => 2, 'tanggal_keluar' => '2026-12-11', 'hpp' => '999.99', 'total_hpp' => '1999.98']);
app(FifoHistoryBackfill::class)->apply();
app(FifoHistoryBackfill::class)->apply();
$checks['synthetic_backfill_idempotent'] = $legacy->fresh()->total_hpp === '200.02' && $legacy->fresh()->original_total_hpp === '1999.98' && $legacy->alokasis()->count() === 1 && $receipt->fresh()->remaining_quantity === 8;
$checks['synthetic_backfill_no_notifications'] = DB::table('notifications')->count() === 0;
$result = ['clone' => $cloneName, 'clean_qa_database' => $cleanName, 'checks' => $checks, 'concurrent_results' => $workers, 'deadlock_attempts' => $deadlocks, 'synthetic_items' => [$itemId, $concurrentId]];
file_put_contents(storage_path('app/private/fifo-reconciliation/mariadb-result.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (in_array(false, $checks, true)) {
    exit(1);
}
