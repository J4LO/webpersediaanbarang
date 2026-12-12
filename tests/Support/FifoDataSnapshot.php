<?php

use App\Services\FifoHistoryAudit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
$metadata = $db->selectOne('SELECT DATABASE() AS db, VERSION() AS version, @@tx_isolation AS isolation_level');
$tables = $db->select('SHOW TABLE STATUS');
$objects = ['triggers' => count($db->select('SHOW TRIGGERS')), 'routines' => $db->table('information_schema.ROUTINES')->where('ROUTINE_SCHEMA', $metadata->db)->count(), 'events' => $db->table('information_schema.EVENTS')->where('EVENT_SCHEMA', $metadata->db)->count()];
$snapshot = ['metadata' => $metadata, 'database_objects' => $objects, 'engines' => array_map(fn ($table) => ['table' => $table->Name, 'engine' => $table->Engine], $tables)];
$db->statement('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    foreach (['barangs', 'suppliers', 'users', 'barang_masuks', 'barang_keluars', 'notifications', 'migrations', 'barang', 'barang_masuk', 'barang_keluar', 'persediaan'] as $table) {
        if (! Schema::hasTable($table)) {
            $snapshot[$table] = null;

            continue;
        }
        $query = $db->table($table);
        $snapshot[$table] = $table === 'users' ? $query->pluck('id')->all()
            : ($table === 'suppliers' ? $query->pluck('id')->all() : $query->get()->all());
    }
    $snapshot['audit'] = app(FifoHistoryAudit::class)->report();
} finally {
    $db->rollBack();
}
$directory = storage_path('app/private/fifo-reconciliation');
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/snapshot.json', json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(['metadata' => $metadata, 'incoming' => $snapshot['barang_masuks'], 'outgoing' => $snapshot['barang_keluars'], 'items' => $snapshot['barangs']], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
