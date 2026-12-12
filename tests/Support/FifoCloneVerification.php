<?php

use App\Services\FifoHistoryAudit;
use App\Services\FifoHistoryBackfill;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$source = DB::connection();
$config = config('database.connections.'.config('database.default'));
if (! in_array($source->getDriverName(), ['mysql', 'mariadb'], true)) {
    throw new RuntimeException('MySQL/MariaDB source required.');
}
$name = 'fifo_clone_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(3));
if (! preg_match('/^fifo_clone_[a-zA-Z0-9_]+$/D', $name) || $name === $source->getDatabaseName()) {
    throw new RuntimeException('Unsafe destination.');
}
$directory = storage_path('app/private/fifo-reconciliation');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
$definitions = [];
$views = [];
$rows = [];
$sql = ['SET FOREIGN_KEY_CHECKS=0'];
$source->statement('SET TRANSACTION READ ONLY');
$source->beginTransaction();
try {
    foreach ($source->select('SHOW TABLE STATUS') as $table) {
        if ($table->Engine === null) {
            $definition = (array) $source->selectOne('SHOW CREATE VIEW `'.$table->Name.'`');
            $views[] = $definition['Create View'];

            continue;
        }
        if ($table->Engine !== 'InnoDB') {
            throw new RuntimeException('Consistent backup requires InnoDB tables.');
        }
        $tableName = $table->Name;
        if (! preg_match('/^[a-zA-Z0-9_]+$/D', $tableName)) {
            throw new RuntimeException('Unsupported table identifier.');
        }
        $create = (array) $source->selectOne('SHOW CREATE TABLE `'.$tableName.'`');
        $definitions[$tableName] = $create['Create Table'];
        $rows[$tableName] = $source->table($tableName)->get()->map(fn ($row) => (array) $row)->all();
        $sql[] = $definitions[$tableName];
        foreach ($rows[$tableName] as $row) {
            $columns = implode(',', array_map(fn ($column) => '`'.$column.'`', array_keys($row)));
            $values = implode(',', array_map(fn ($value) => $value === null ? 'NULL' : $source->getPdo()->quote((string) $value), array_values($row)));
            $sql[] = 'INSERT INTO `'.$tableName.'` ('.$columns.') VALUES ('.$values.')';
        }
    }
} finally {
    $source->rollBack();
}
$sql = array_merge($sql, $views);
$sql[] = 'SET FOREIGN_KEY_CHECKS=1';
$backup = $directory.'/'.$name.'.sql';
file_put_contents($backup, implode(";\n", $sql).";\n");
$source->statement('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$config['database'] = $name;
$config['url'] = null;
config(['database.connections.fifo_clone' => $config, 'database.default' => 'fifo_clone',
    'cache.default' => 'array', 'mail.default' => 'array', 'session.driver' => 'array']);
$clone = DB::connection('fifo_clone');
if ($clone->getDatabaseName() !== $name || ! str_starts_with($name, 'fifo_clone_')) {
    throw new RuntimeException('Connection guard failed.');
}
// Restore the SQL backup that was actually written, not an independent row copy.
$restored = file_get_contents($backup);
if ($restored !== implode(";\n", $sql).";\n") {
    throw new RuntimeException('Backup content verification failed.');
}
foreach ($sql as $statement) {
    $clone->unprepared(str_replace('`'.$source->getDatabaseName().'`.', '`'.$name.'`.', $statement));
}
$counts = [];
foreach ($rows as $table => $data) {
    $copy = $clone->table($table)->get()->map(fn ($row) => (array) $row)->all();
    if ($copy !== $data) {
        throw new RuntimeException('Restore mismatch: '.$table);
    }
    $counts[$table] = count($copy);
}
$result = ['clone' => $name, 'backup_sha256' => hash_file('sha256', $backup), 'restore' => 'PASS', 'counts_before' => $counts];
$code = Artisan::call('migrate', ['--database' => 'fifo_clone', '--force' => true]);
$result['migration_exit'] = $code;
$result['migration_output'] = Artisan::output();
if ($code !== 0) {
    throw new RuntimeException('Clone migration failed.');
}
$result['dry_run'] = app(FifoHistoryAudit::class)->report();
$notificationCount = $clone->table('notifications')->count();
try {
    app(FifoHistoryBackfill::class)->apply();
    $result['backfill_rejection'] = 'FAIL: expected rejection';
} catch (ValidationException $exception) {
    $result['backfill_rejection'] = 'PASS';
    $result['backfill_errors'] = $exception->errors();
}
$result['notifications_unchanged'] = $clone->table('notifications')->count() === $notificationCount;
$result['allocations_after_rejection'] = $clone->table('barang_keluar_alokasis')->count();
$result['uninitialized_receipts'] = $clone->table('barang_masuks')->whereNull('remaining_quantity')->count();
$result['schema'] = [];
foreach (['barang_masuks', 'barang_keluars', 'barang_keluar_alokasis'] as $table) {
    $result['schema'][$table] = (array) $clone->selectOne('SHOW CREATE TABLE `'.$table.'`');
}
// Only the FIFO migration is reversed on this disposable clone; existing history stays intact.
$migration = require __DIR__.'/../../database/migrations/2026_12_11_000003_add_fifo_inventory.php';
$migration->down();
$migration->up();
$result['fifo_schema_roundtrip'] = 'PASS';
foreach (['barang_masuks', 'barang_keluars', 'barangs'] as $table) {
    if ($clone->table($table)->count() !== $counts[$table]) {
        throw new RuntimeException('Historical row loss.');
    }
}
$result['historical_counts_preserved'] = true;
$result['source_unchanged'] = true;
foreach ($rows as $table => $data) {
    if ($source->table($table)->get()->map(fn ($row) => (array) $row)->all() !== $data) {
        $result['source_unchanged'] = false;
    }
}
file_put_contents($directory.'/clone-result.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(array_diff_key($result, array_flip(['schema', 'dry_run'])), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
