<?php

use App\Services\InventoryStockService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$source = DB::connection();
$sourceName = $source->selectOne('SELECT DATABASE() AS name')->name;
$config = config('database.connections.'.config('database.default'));
if (! in_array($source->getDriverName(), ['mysql', 'mariadb'], true)) {
    throw new RuntimeException('MySQL/MariaDB required.');
}
$backup = json_decode(file_get_contents(storage_path('app/private/fifo-reconciliation/clone-result.json')), true, flags: JSON_THROW_ON_ERROR);
if ($backup['restore'] !== 'PASS' || ! $backup['source_unchanged']) {
    throw new RuntimeException('Verified backup required.');
}
$masters = [];
$source->statement('SET TRANSACTION READ ONLY');
$source->beginTransaction();
try {
    foreach (['roles', 'users', 'suppliers', 'barangs'] as $table) {
        $masters[$table] = $source->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }
} finally {
    $source->rollBack();
}
$name = 'persediaanbarang_fifo';
if ($source->table('information_schema.SCHEMATA')->where('SCHEMA_NAME', $name)->exists()) {
    $name .= '_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(2));
}
if (! preg_match('/^persediaanbarang_fifo(?:_[a-zA-Z0-9_]+)?$/D', $name) || $name === $sourceName) {
    throw new RuntimeException('Unsafe new database name.');
}
$source->statement('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$config['database'] = $name;
$config['url'] = null;
config(['database.connections.fifo_clean_init' => $config, 'database.default' => 'fifo_clean_init',
    'inventory.importing_master' => true, 'cache.default' => 'array', 'mail.default' => 'array', 'session.driver' => 'array']);
$target = DB::connection();
if ($target->selectOne('SELECT DATABASE() AS name')->name !== $name) {
    throw new RuntimeException('Target verification failed.');
}
$exit = Artisan::call('migrate', ['--database' => 'fifo_clean_init', '--force' => true]);
$migrationOutput = Artisan::output();
config(['inventory.importing_master' => false]);
if ($exit !== 0) {
    throw new RuntimeException('Initialization migration failed.');
}
$checks = [];
$counts = [];
$target->transaction(function () use ($target, $masters): void {
    foreach ($masters as $table => $rows) {
        if ($target->table($table)->exists()) {
            throw new RuntimeException('Target master table must be empty: '.$table);
        }
        foreach ($rows as $row) {
            // Remember tokens are temporary authentication state, not account identity.
            if ($table === 'users') {
                $row['remember_token'] = null;
            }
            if ($table === 'barangs' && ! array_key_exists('minimum_stock', $row)) {
                $row['minimum_stock'] = 0;
            }
            $target->table($table)->insert($row);
        }
    }
});
foreach ($masters as $table => $rows) {
    $copy = $target->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    $expected = array_map(function ($row) use ($table) {
        if ($table === 'users') {
            $row['remember_token'] = null;
        }
        if ($table === 'barangs' && ! array_key_exists('minimum_stock', $row)) {
            $row['minimum_stock'] = 0;
        }

        return $row;
    }, $rows);
    // Column order can differ after schema migrations; compare field/value identity.
    $checks['master_'.$table] = count($copy) === count($expected);
    foreach ($copy as $i => $row) {
        ksort($row);
        $entry = $expected[$i];
        ksort($entry);
        $checks['master_'.$table] = $checks['master_'.$table] && $row === $entry;
    }
    $counts[$table] = ['before' => count($rows), 'after' => count($copy)];
}
$transactions = [];
foreach (['barang_masuks', 'barang_keluars', 'barang_keluar_alokasis', 'notifications', 'sessions', 'password_reset_tokens', 'jobs', 'failed_jobs'] as $table) {
    $transactions[$table] = $target->table($table)->count();
}
$checks['empty_transactions'] = array_sum($transactions) === 0;
$checks['fifo_ready'] = app(InventoryStockService::class)->ready();
$stocks = app(InventoryStockService::class)->rows();
$checks['empty_stock_value'] = $stocks->sum('stock') === 0 && $stocks->sum('inventory_value') == 0;
$checks['source_masters_unchanged'] = true;
foreach ($masters as $table => $rows) {
    if ($source->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all() !== $rows) {
        $checks['source_masters_unchanged'] = false;
    }
}
$result = ['source' => $sourceName, 'new_database' => $name, 'counts' => $counts, 'checks' => $checks,
    'empty_tables' => $transactions, 'migrations' => $target->table('migrations')->orderBy('id')->pluck('migration')->all(),
    'migration_output' => $migrationOutput, 'backup_database' => $backup['clone']];
$directory = storage_path('app/private/fifo-activation');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/initialization.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(array_diff_key($result, ['migration_output' => true]), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (in_array(false, $checks, true)) {
    exit(1);
}
