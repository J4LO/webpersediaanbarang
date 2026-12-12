<?php

use App\Http\Controllers\DashboardController;
use App\Models\User;
use App\Services\InventoryStockService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$directory = storage_path('app/private/fifo-activation');
$metadata = json_decode(file_get_contents($directory.'/initialization.json'), true, flags: JSON_THROW_ON_ERROR);
$db = DB::connection();
function databaseFingerprint($connection): array
{
    $result = [];
    $connection->statement('SET TRANSACTION READ ONLY');
    $connection->beginTransaction();
    try {
        foreach ($connection->select('SHOW TABLE STATUS') as $table) {
            if ($table->Engine === null) {
                continue;
            }
            $rows = $connection->table($table->Name)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->all();
            sort($rows);
            $result[$table->Name] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }
    } finally {
        $connection->rollBack();
    }
    ksort($result);

    return $result;
}
if (($argv[1] ?? '') === '--baseline') {
    if ($db->selectOne('SELECT DATABASE() AS name')->name !== $metadata['source']) {
        throw new RuntimeException('Expected old database before cutover.');
    }
    $baseline = ['archive_fingerprint' => databaseFingerprint($db), 'environment_sha256' => hash_file('sha256', base_path('.env')),
        'log_bytes' => is_file(storage_path('logs/laravel.log')) ? filesize(storage_path('logs/laravel.log')) : 0,
        'maintenance_before' => $app->maintenanceMode()->active(), 'maintenance_driver' => config('app.maintenance.driver')];
    file_put_contents($directory.'/cutover-baseline.json', json_encode($baseline, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo json_encode(['baseline_saved' => true, 'source_database' => $metadata['source'], 'maintenance_driver' => $baseline['maintenance_driver']], JSON_THROW_ON_ERROR);
    exit;
}
if ($db->selectOne('SELECT DATABASE() AS name')->name !== $metadata['new_database']) {
    throw new RuntimeException('Cutover connection mismatch.');
}
$baseline = json_decode(file_get_contents($directory.'/cutover-baseline.json'), true, flags: JSON_THROW_ON_ERROR);
$archiveConfig = config('database.connections.'.config('database.default'));
$archiveConfig['database'] = $metadata['source'];
$archiveConfig['url'] = null;
config(['database.connections.fifo_archive_verify' => $archiveConfig]);
$checks = ['archive_unchanged' => databaseFingerprint(DB::connection('fifo_archive_verify')) === $baseline['archive_fingerprint'],
    'migration_count' => $db->table('migrations')->count() === 14,
    'item_count' => $db->table('barangs')->count() === 12,
    'supplier_count' => $db->table('suppliers')->count() === 11,
    'user_count' => $db->table('users')->count() === 3,
    'role_count' => $db->table('roles')->count() === 3,
    'fifo_ready' => app(InventoryStockService::class)->ready()];
// Smoke requests share the real application DB, but never persist session/cache state.
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
// Process-local exemption only; the running web application remains in maintenance.
PreventRequestsDuringMaintenance::except(['*']);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
function smokeGet(string $uri, bool $json = false): array
{
    global $kernel;
    $request = Request::create($uri, 'GET', server: ['HTTP_ACCEPT' => $json ? 'application/json' : 'text/html']);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return ['status' => $response->getStatusCode(), 'body' => $response->getContent(), 'type' => $response->headers->get('content-type')];
}
$checks['health'] = smokeGet('/up')['status'] === 200;
$checks['login_page'] = smokeGet('/login')['status'] === 200;
$checks['guest_protected'] = smokeGet('/dashboard')['status'] === 302;
$user = User::with('role')->get()->first(fn ($user) => $user->hasPermission('dashboard', 'read') && $user->hasPermission('peran', 'read'));
if (! $user) {
    throw new RuntimeException('Existing authorized account required.');
}
Auth::login($user);
$statuses = [];
foreach (['/dashboard', '/barang', '/suppliers', '/users', '/roles', '/barang-masuk', '/barang-masuk/create', '/barang-keluar', '/barang-keluar/create', '/persediaan', '/laporan/barang-masuk', '/laporan/barang-keluar', '/laporan/stock', '/notifications'] as $uri) {
    $page = smokeGet($uri);
    $statuses[$uri] = $page['status'];
}
$checks['pages_ok'] = count(array_filter($statuses, fn ($status) => $status !== 200)) === 0;
$dashboard = app(DashboardController::class)->index()->getData();
$checks['dashboard_zero'] = array_column(array_slice($dashboard['summaryCards'], 3, 3), 'value') === [0, 0, 0];
$checks['outgoing_chart_empty'] = $dashboard['chartData']['outgoing']['labels'] === [];
$html = smokeGet('/dashboard')['body'];
$checks['fifo_label'] = str_contains($html, 'Metode FIFO Aktif');
$checks['notification_component'] = str_contains($html, 'notificationBell()') && str_contains($html, 'role="dialog"');
$feed = smokeGet('/notifications/feed', true);
$checks['notification_zero'] = $feed['status'] === 200 && json_decode($feed['body'], true)['unread'] === 0;
foreach (['/laporan/stock/export', '/laporan/barang-masuk/export', '/laporan/barang-keluar/export'] as $uri) {
    $pdf = smokeGet($uri);
    $checks['pdf_'.$uri] = $pdf['status'] === 200 && str_contains($pdf['type'], 'application/pdf');
}
$restricted = clone $user;
$restricted->setRelation('role', null);
Auth::login($restricted);
$checks['authorization_denied_without_role'] = smokeGet('/barang')['status'] === 403;
Auth::logout();
$checks['logout_guard'] = ! Auth::check();
$checks['scheduler_command'] = Artisan::call('inventory:notify-aging') === 0;
Artisan::call('schedule:list');
$checks['scheduler_registered'] = str_contains(Artisan::output(), 'inventory:notify-aging');
$counts = [];
foreach (['barang_masuks', 'barang_keluars', 'barang_keluar_alokasis', 'notifications', 'sessions'] as $table) {
    $counts[$table] = $db->table($table)->count();
}
$checks['no_test_data'] = array_sum($counts) === 0;
$logPath = storage_path('logs/laravel.log');
$log = is_file($logPath) ? file_get_contents($logPath, offset: $baseline['log_bytes']) : '';
$checks['no_new_error_log'] = ! preg_match('/(?:\.ERROR|\.CRITICAL|SQLSTATE|MissingColumn|Base table or view not found)/i', $log);
$result = ['checked_at' => Carbon::now('Asia/Bangkok')->toIso8601String(), 'maintenance_active' => $app->maintenanceMode()->active(), 'actual_database' => $db->selectOne('SELECT DATABASE() AS name')->name, 'version' => $db->selectOne('SELECT VERSION() AS version')->version,
    'checks' => $checks, 'http_statuses' => $statuses, 'empty_counts' => $counts,
    'password_login' => 'NOT TESTED', 'browser_manual' => 'NOT TESTED', 'scheduler_os' => 'NOT TESTED'];
file_put_contents($directory.'/cutover-smoke.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (in_array(false, $checks, true)) {
    exit(1);
}
