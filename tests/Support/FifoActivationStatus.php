<?php

use App\Models\Barang;
use App\Services\InventoryNotificationService;
use App\Services\InventoryStockService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$source = DB::connection();
$metadata = json_decode(file_get_contents(storage_path('app/private/fifo-activation/initialization.json')), true, flags: JSON_THROW_ON_ERROR);
$checks = ['main_connection_unchanged' => $source->selectOne('SELECT DATABASE() AS name')->name === $metadata['source'],
    'environment_unchanged' => hash_file('sha256', base_path('.env')) === hash_file('sha256', storage_path('app/private/fifo-activation/environment.pre-cutover'))];
$sourceCounts = [];
foreach (['barang_masuks', 'barang_keluars', 'migrations'] as $table) {
    $sourceCounts[$table] = $source->table($table)->count();
}
$config = config('database.connections.'.config('database.default'));
$config['database'] = $metadata['new_database'];
$config['url'] = null;
config(['database.connections.fifo_preflight' => $config, 'database.default' => 'fifo_preflight', 'cache.default' => 'array']);
$target = DB::connection();
if ($target->selectOne('SELECT DATABASE() AS name')->name !== $metadata['new_database']) {
    throw new RuntimeException('Target mismatch.');
}
foreach (['roles', 'users', 'suppliers', 'barangs'] as $table) {
    $original = $source->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    $copy = $target->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    foreach ($original as &$row) {
        if ($table === 'users') {
            $row['remember_token'] = null;
        }
        if ($table === 'barangs' && ! array_key_exists('minimum_stock', $row)) {
            $row['minimum_stock'] = 0;
        }
        ksort($row);
    }
    unset($row);
    foreach ($copy as &$row) {
        ksort($row);
    }
    unset($row);
    $checks['master_'.$table] = $original === $copy;
}
$counts = [];
foreach (['barang_masuks', 'barang_keluars', 'barang_keluar_alokasis', 'notifications', 'sessions', 'password_reset_tokens'] as $table) {
    $counts[$table] = $target->table($table)->count();
}
$checks['empty_transactions'] = array_sum($counts) === 0;
$checks['ready'] = app(InventoryStockService::class)->ready();
$checks['stock_zero'] = app(InventoryStockService::class)->rows()->sum('stock') === 0;
foreach (Barang::all() as $item) {
    app(InventoryNotificationService::class)->checkStock($item);
}
$checks['no_initialization_alerts'] = $target->table('notifications')->count() === 0;
$result = ['source' => $metadata['source'], 'prepared' => $metadata['new_database'], 'checks' => $checks,
    'source_counts' => $sourceCounts, 'prepared_counts' => $counts, 'target_version' => $target->selectOne('SELECT VERSION() AS version')->version];
file_put_contents(storage_path('app/private/fifo-activation/final-status.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (in_array(false, $checks, true)) {
    exit(1);
}
