<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\User;
use App\Services\InventoryNotificationService;
use App\Services\InventoryStockService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$initialization = json_decode(file_get_contents(storage_path('app/private/fifo-activation/initialization.json')), true, flags: JSON_THROW_ON_ERROR);
$originalConfig = config('database.connections.'.config('database.default'));
if ($originalConfig['database'] === $initialization['new_database'] && ($argv[1] ?? '') !== '--post-cutover') {
    throw new RuntimeException('Main connection must not be switched for QA.');
}
$config = $originalConfig;
$config['database'] = $initialization['new_database'];
$config['url'] = null;
config(['database.connections.fifo_prepared' => $config]);
$prepared = DB::connection('fifo_prepared');
if ($prepared->selectOne('SELECT DATABASE() AS name')->name !== $initialization['new_database']) {
    throw new RuntimeException('Prepared connection mismatch.');
}
$qaName = 'fifo_clone_clean_qa_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(2));
$prepared->statement('CREATE DATABASE `'.$qaName.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$config['database'] = $qaName;
config(['database.connections.fifo_activation_qa' => $config, 'database.default' => 'fifo_activation_qa',
    'cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array']);
$qa = DB::connection();
if ($qa->selectOne('SELECT DATABASE() AS name')->name !== $qaName) {
    throw new RuntimeException('QA connection mismatch.');
}
$qa->statement('SET FOREIGN_KEY_CHECKS=0');
foreach ($prepared->select('SHOW TABLE STATUS') as $table) {
    $name = $table->Name;
    $definition = (array) $prepared->selectOne('SHOW CREATE TABLE `'.$name.'`');
    $qa->unprepared($definition['Create Table']);
    foreach ($prepared->table($name)->get() as $row) {
        $qa->table($name)->insert((array) $row);
    }
}
$qa->statement('SET FOREIGN_KEY_CHECKS=1');
$app['env'] = 'testing';
// Exemption is local to this QA process; production maintenance remains active.
PreventRequestsDuringMaintenance::except(['*']);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
function requestQa(string $method, string $uri, array $data = [], bool $json = false): array
{
    global $kernel;
    $request = Request::create($uri, $method, $data, server: ['HTTP_ACCEPT' => $json ? 'application/json' : 'text/html']);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return ['status' => $response->getStatusCode(), 'body' => $response->getContent(), 'content_type' => $response->headers->get('content-type')];
}
$checks = [];
$checks['login_page'] = requestQa('GET', '/login')['status'] === 200;
$user = User::with('role')->get()->first(fn ($user) => $user->hasPermission('barang_masuk', 'create') && $user->hasPermission('barang_keluar', 'create') && $user->hasPermission('dashboard', 'read'));
if (! $user) {
    throw new RuntimeException('Existing account with inventory permissions required.');
}
Auth::login($user);
$checks['existing_account_authenticated'] = Auth::id() === $user->id;
$pages = ['/dashboard', '/barang', '/suppliers', '/users', '/roles', '/barang-masuk', '/barang-keluar', '/persediaan', '/laporan/stock', '/notifications'];
foreach ($pages as $uri) {
    $checks['empty_page_'.$uri] = requestQa('GET', $uri)['status'] === 200;
}
foreach (Barang::all() as $item) {
    app(InventoryNotificationService::class)->checkStock($item);
}
$checks['no_unused_master_alerts'] = $qa->table('notifications')->count() === 0;
$checks['empty_inventory'] = app(InventoryStockService::class)->rows()->sum('stock') === 0;
$item = Barang::create(['id' => 'QA-ACTIVATION', 'name' => 'FIFO activation QA', 'category' => 'QA-SYNTHETIC', 'unit' => 'Unit', 'price' => '999999.00', 'minimum_stock' => 30]);
$supplier = $qa->table('suppliers')->first();
foreach ([['2026-12-01', 10, '100000.00'], ['2026-12-05', 15, '120000.00'], ['2026-12-10', 20, '150000.00']] as [$date, $quantity, $cost]) {
    $response = requestQa('POST', '/barang-masuk', ['idempotency_key' => (string) Str::uuid(), 'barang_id' => $item->id, 'pengguna_id' => $user->id, 'supplier_id' => $supplier->id, 'tanggal_masuk' => $date, 'jumlah_barang' => $quantity, 'hpp' => $cost], true);
    if ($response['status'] !== 302) {
        throw new RuntimeException('Receipt failed: '.$response['body']);
    }
}
$response = requestQa('POST', '/barang-keluar', ['idempotency_key' => (string) Str::uuid(), 'barang_id' => $item->id, 'pengguna_id' => $user->id, 'tanggal_keluar' => '2026-12-11', 'jumlah_keluar' => 18], true);
if ($response['status'] !== 302) {
    throw new RuntimeException('Issue failed: '.$response['body']);
}
$entry = BarangKeluar::where('barang_id', $item->id)->firstOrFail();
$checks['fifo_allocation'] = $entry->alokasis()->pluck('quantity')->all() === [10, 8];
$checks['fifo_cost'] = $entry->total_hpp === '1960000.00';
$checks['remaining_batches'] = BarangMasuk::where('barang_id', $item->id)->orderBy('id')->pluck('remaining_quantity')->all() === [0, 7, 20];
$row = app(InventoryStockService::class)->rows()->firstWhere('item_id', $item->id);
$checks['valuation'] = $row['stock'] === 27 && $row['inventory_value'] === '3840000.00';
$detail = requestQa('GET', '/barang-keluar');
$checks['detail_cost'] = str_contains($detail['body'], '1.960.000') && str_contains($detail['body'], 'Alokasi FIFO');
$checks['report_value'] = str_contains(requestQa('GET', '/laporan/stock?q=QA-ACTIVATION')['body'], '3.840.000');
$checks['dashboard'] = requestQa('GET', '/dashboard')['status'] === 200;
$pdf = requestQa('GET', '/laporan/stock/export');
$checks['pdf_export'] = $pdf['status'] === 200 && str_contains($pdf['content_type'], 'application/pdf');
$types = $user->notifications()->get()->pluck('data.type')->all();
$checks['transaction_stock_alerts'] = in_array('stock_in', $types, true) && in_array('stock_out', $types, true) && in_array('low_stock', $types, true);
$feed = requestQa('GET', '/notifications/feed', json: true);
$checks['notification_feed'] = $feed['status'] === 200 && json_decode($feed['body'], true)['unread'] > 0;
$notification = $user->notifications()->firstOrFail();
$checks['mark_read'] = requestQa('POST', '/notifications/'.$notification->id.'/read', json: true)['status'] === 200;
$checks['mark_all_read'] = requestQa('POST', '/notifications/read-all', json: true)['status'] === 200 && $user->unreadNotifications()->count() === 0;
$checks['reversal'] = requestQa('DELETE', '/barang-keluar/'.$entry->id, json: true)['status'] === 302 && $entry->fresh()->reversed_at !== null;
$checks['logout'] = requestQa('POST', '/logout')['status'] === 302;
$checks['prepared_database_untouched'] = $prepared->table('barang_masuks')->count() === 0 && $prepared->table('barang_keluars')->count() === 0 && $prepared->table('notifications')->count() === 0;
$result = ['prepared_database' => $initialization['new_database'], 'qa_database' => $qaName, 'checks' => $checks, 'password_login' => 'NOT TESTED: credentials not supplied; hashes and account fields preserved exactly', 'browser' => 'NOT TESTED: HTTP kernel checks only'];
file_put_contents(storage_path('app/private/fifo-activation/qa-result.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (in_array(false, $checks, true)) {
    exit(1);
}
