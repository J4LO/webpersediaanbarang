<?php

use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\User;
use App\Services\FifoInventoryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Standalone integration probe. Always uses a new temporary SQLite database.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$worker = ($argv[1] ?? '') === '--worker';
$path = $worker ? $argv[2] : tempnam(sys_get_temp_dir(), 'fifo-concurrency-');
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $path,
    'database.connections.sqlite.busy_timeout' => 5000, 'cache.default' => 'array']);
DB::purge();

if ($worker) {
    while (microtime(true) < (float) $argv[4]) {
        usleep(1000);
    }
    try {
        app(FifoInventoryService::class)->issue([
            'barang_id' => 'BRG-001', 'pengguna_id' => (int) $argv[3],
            'tanggal_keluar' => '2026-12-11', 'jumlah_keluar' => 7,
        ]);
        echo 'committed';
    } catch (ValidationException $exception) {
        echo 'insufficient';
    }
    exit;
}

Artisan::call('migrate', ['--force' => true]);
$user = User::factory()->create();
app(FifoInventoryService::class)->receive([
    'barang_id' => 'BRG-001', 'pengguna_id' => $user->id, 'supplier_id' => 'SUP-001',
    'supplier_name' => 'Supplier', 'tanggal_masuk' => '2026-12-01',
    'jumlah_barang' => 10, 'hpp' => '100000.00',
]);
$start = microtime(true) + 1;
$processes = [];
for ($i = 0; $i < 2; $i++) {
    $command = [PHP_BINARY, '-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3', __FILE__, '--worker', $path, (string) $user->id, (string) $start];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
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
$stock = (int) BarangMasuk::sum('remaining_quantity');
if ($results !== ['committed', 'insufficient'] || $stock !== 3 || BarangKeluar::count() !== 1) {
    throw new RuntimeException(json_encode(['results' => $results, 'stock' => $stock]));
}
echo "PASS: two concurrent SQLite writers, one committed, one insufficient, remaining stock 3.\n";
DB::disconnect();
unlink($path);
