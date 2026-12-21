<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangKeluarAlokasi;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoHistoryBackfill;
use App\Services\FifoInventoryService;
use App\Services\InventoryNotificationService;
use App\Services\InventoryStockService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->service = app(FifoInventoryService::class);
    foreach (['2026-12-01', '2026-12-05', '2026-12-10'] as $i => $date) {
        $this->service->receive([
            'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id,
            'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier',
            'jumlah_barang' => [10, 15, 20][$i], 'tanggal_masuk' => $date,
            'hpp' => ['100000.00', '120000.00', '150000.00'][$i],
        ]);
    }
    $this->payload = ['barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id,
        'tanggal_keluar' => '2026-12-11', 'jumlah_keluar' => 18];
});

test('multi batch FIFO costs and inventory value reconcile', function () {
    $entry = $this->service->issue($this->payload);
    expect($entry->total_hpp)->toBe('1960000.00');
    expect($entry->alokasis()->pluck('quantity')->all())->toBe([10, 8]);
    expect(BarangMasuk::orderBy('id')->pluck('remaining_quantity')->all())->toBe([0, 7, 20]);
    $row = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($row['stock'])->toBe(27)->and($row['inventory_value'])->toBe('3840000.00');
});

test('partial batch and exhausted batch are handled', function () {
    $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 7]));
    expect(BarangMasuk::orderBy('id')->pluck('remaining_quantity')->all())->toBe([3, 15, 20]);
    $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 3]));
    $next = $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 1]));
    expect($next->alokasis->first()->barang_masuk_id)->toBe(BarangMasuk::orderBy('id')->skip(1)->first()->id);
});

test('insufficient stock rolls back the whole transaction', function () {
    try {
        $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 50]));
        $this->fail('Expected stock rejection');
    } catch (ValidationException $exception) {
        expect(BarangKeluar::count())->toBe(0);
        expect(BarangMasuk::sum('remaining_quantity'))->toBe(45);
    }
});

test('future batches cannot supply backdated issues', function () {
    expect(fn () => $this->service->issue(array_merge($this->payload, ['tanggal_keluar' => '2026-12-02'])))
        ->toThrow(ValidationException::class);
});

test('latest issue reversal restores exact batches and preserves allocations', function () {
    $entry = $this->service->issue($this->payload);
    $this->service->reverse($entry, $this->user->id);
    $this->service->reverse($entry, $this->user->id);
    expect(BarangMasuk::sum('remaining_quantity'))->toBe(45);
    expect($entry->fresh()->reversed_by)->toBe($this->user->id);
    expect($entry->alokasis()->count())->toBe(2);
});

test('earlier reversal and backdated receipt are rejected', function () {
    $first = $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 1]));
    $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 1]));
    expect(fn () => $this->service->reverse($first, $this->user->id))->toThrow(ValidationException::class);
});

test('unreconciled history blocks new allocation', function () {
    BarangMasuk::first()->update(['remaining_quantity' => null]);
    expect(fn () => $this->service->issue($this->payload))->toThrow(ValidationException::class);
});

test('same date batch order is deterministic', function () {
    BarangMasuk::query()->update(['tanggal_masuk' => '2026-12-01']);
    $entry = $this->service->issue($this->payload);
    expect($entry->alokasis()->orderBy('id')->pluck('barang_masuk_id')->all())
        ->toBe(BarangMasuk::orderBy('id')->limit(2)->pluck('id')->all());
});

test('allocation persistence failure restores stock and outgoing row', function () {
    BarangKeluarAlokasi::creating(function (): void {
        throw new RuntimeException('Injected persistence failure');
    });
    try {
        expect(fn () => $this->service->issue($this->payload))->toThrow(RuntimeException::class);
        expect(BarangKeluar::count())->toBe(0);
        expect(BarangMasuk::sum('remaining_quantity'))->toBe(45);
    } finally {
        BarangKeluarAlokasi::flushEventListeners();
    }
});

test('posted receipt cannot be backdated and consumed receipt cannot be reversed', function () {
    $this->service->issue($this->payload);
    expect(fn () => $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier',
        'jumlah_barang' => 1, 'tanggal_masuk' => '2026-12-02', 'hpp' => '1.00',
    ]))->toThrow(ValidationException::class);
    expect(fn () => $this->service->reverse(BarangMasuk::first(), $this->user->id))->toThrow(ValidationException::class);
});

test('historical backfill preserves original costs and is idempotent', function () {
    $entry = BarangKeluar::create(array_merge($this->payload, ['kode_barang_keluar' => 'OLD-1', 'hpp' => '150000.00', 'total_hpp' => '2700000.00']));
    BarangMasuk::query()->update(['remaining_quantity' => null]);
    app(FifoHistoryBackfill::class)->apply();
    expect($entry->fresh()->original_total_hpp)->toBe('2700000.00');
    expect($entry->fresh()->total_hpp)->toBe('1960000.00');
    expect($entry->alokasis()->pluck('origin')->unique()->all())->toBe(['reconstructed']);
    app(FifoHistoryBackfill::class)->apply();
    expect($entry->alokasis()->count())->toBe(2);
});

test('stock alerts and aging use actual remaining batches without duplicates', function () {
    $role = Role::create(['name' => 'Inventory Auditor', 'permissions' => array_map(
        fn ($actions) => array_fill_keys(array_keys($actions), true), Role::emptyPermissions()
    )]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $service = app(InventoryNotificationService::class);
    $item = Barang::findOrFail('BRG-001');
    $item->update(['minimum_stock' => 50]);
    $service->checkStock($item);
    $service->checkStock($item);
    expect($this->user->notifications()->where('data->type', 'low_stock')->count())->toBe(1);
    $this->travelTo(Carbon::parse('2027-04-01'));
    $service->agingBatches();
    $service->agingBatches();
    expect($this->user->notifications()->where('data->type', 'aging_stock')->count())->toBe(3);
    $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 45]));
    $service->checkStock($item);
    expect($this->user->notifications()->where('data->type', 'out_of_stock')->count())->toBe(1);
    $this->user->notifications()->where('data->type', 'aging_stock')->delete();
    $service->agingBatches();
    expect($this->user->notifications()->where('data->type', 'aging_stock')->count())->toBe(0);
});

test('routine incoming and outgoing transactions do not create inbox notifications and failed allocations emit nothing', function () {
    $role = Role::create(['name' => 'Transaction Auditor', 'permissions' => array_map(
        fn ($actions) => array_fill_keys(array_keys($actions), true), Role::emptyPermissions()
    )]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $entry = $this->service->issue($this->payload);
    expect($this->user->notifications()->whereIn('data->type', ['stock_in', 'stock_out'])->count())->toBe(0);
    expect(fn () => $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 50])))->toThrow(ValidationException::class);
    expect($this->user->notifications()->count())->toBe(0);
    app(InventoryNotificationService::class)->transaction('stock_out', $entry);
    expect($this->user->notifications()->where('data->type', 'stock_out')->count())->toBe(0);
    $this->service->cancelOutgoing($entry, 'Pembatalan uji notifikasi commit', $this->user->id);
    expect($this->user->notifications()->where('data->type', 'transaction_cancelled')->count())->toBe(1);
});

test('HTTP inventory views use FIFO totals and posted updates are rejected', function () {
    $role = Role::create(['name' => 'FIFO Operator', 'permissions' => array_map(
        fn ($actions) => array_fill_keys(array_keys($actions), true), Role::emptyPermissions()
    )]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    Storage::fake('public');
    $this->actingAs($this->user)->post(route('barang-keluar.store'), $this->payload + ['bukti_keluar' => UploadedFile::fake()->createWithContent('issue.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')), 'idempotency_key' => (string) Str::uuid()])->assertRedirect(route('barang-keluar.index'));
    $entry = BarangKeluar::firstOrFail();
    $this->get(route('barang-keluar.index'))->assertOk()->assertSee('Alokasi FIFO')->assertSee('1.960.000');
    $this->get(route('persediaan.index'))->assertOk()->assertSee('3.840.000');
    $this->get(route('laporan.stock.index'))->assertOk()->assertSee('3.840.000');
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Total Persediaan')
        ->assertDontSee('Metode FIFO Aktif');
    $this->patch(route('barang-keluar.update', $entry), $this->payload)->assertSessionHasErrors('edit_reason');
    $this->delete(route('barang-keluar.destroy', $entry), ['cancel_reason' => 'Pembatalan uji FIFO'])->assertRedirect();
    expect($entry->fresh()->reversed_at)->not->toBeNull();
});

test('unused masters do not produce stock exhausted notifications', function () {
    $role = Role::create(['name' => 'Empty Stock Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $item = Barang::findOrFail('BRG-002');
    $before = $this->user->notifications()->count();
    app(InventoryNotificationService::class)->checkStock($item);
    expect($this->user->notifications()->count())->toBe($before);
    expect(app(InventoryStockService::class)->rows()->firstWhere('item_id', $item->id)['stock'])->toBe(0);
});

test('schema only initialization creates empty master and inventory tables', function () {
    $original = config('database.default');
    config(['database.connections.fifo_schema_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
        'database.default' => 'fifo_schema_test', 'inventory.importing_master' => true]);
    try {
        expect(Artisan::call('migrate', ['--database' => 'fifo_schema_test', '--force' => true]))->toBe(0);
        foreach (['barangs', 'suppliers', 'roles', 'users', 'barang_masuks', 'barang_keluars', 'notifications'] as $table) {
            expect(DB::connection('fifo_schema_test')->table($table)->count())->toBe(0);
        }
        expect(app(InventoryStockService::class)->ready())->toBeTrue();
    } finally {
        config(['database.default' => $original, 'inventory.importing_master' => false]);
        DB::purge('fifo_schema_test');
    }
});

test('outgoing detail modal displays stored FIFO values and names without inline allocations', function () {
    $role = Role::create(['name' => 'Outgoing Reader', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $entry = $this->service->issue($this->payload);
    $before = $entry->fresh()->getRawOriginal();
    $response = $this->actingAs($this->user)->get(route('barang-keluar.index'));
    $response->assertOk()->assertSee('Detail Transaksi')->assertSee('Detail Barang Keluar')
        ->assertSee('HPP per Unit')->assertSee($this->user->name)->assertSee(Barang::findOrFail('BRG-001')->name)
        ->assertSee($entry->displayCode())->assertSee($entry->kode_barang_keluar)
        ->assertSee('Rp1.960.000')->assertDontSee('Rp1.960.000,00')->assertSee('108.888,89')->assertSee('Subtotal HPP')
        ->assertSee('Batalkan Transaksi')->assertDontSee('<details', false);
    foreach ($entry->alokasis()->with('barangMasuk')->get() as $allocation) {
        $response->assertSee($allocation->barangMasuk->kode_barang_masuk)
            ->assertSee(number_format((float) $allocation->total_cost, str_ends_with($allocation->total_cost, '.00') ? 0 : 2, ',', '.'));
    }
    expect($entry->fresh()->getRawOriginal())->toBe($before);
    $this->get(route('barang-keluar.index', ['q' => $entry->displayCode()]))->assertOk()->assertSee($entry->kode_barang_keluar);
    $this->get(route('barang-keluar.index', ['q' => Barang::findOrFail('BRG-001')->name]))->assertOk()->assertSee($entry->displayCode());
});

test('outgoing read permission allows detail but hides reversal action', function () {
    $permissions = Role::emptyPermissions();
    $permissions['barang_keluar']['read'] = true;
    $role = Role::create(['name' => 'Outgoing Read Only', 'permissions' => $permissions]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $entry = $this->service->issue($this->payload);
    $this->actingAs($this->user)->get(route('barang-keluar.index'))
        ->assertOk()->assertSee('Detail Transaksi')->assertDontSee('title="Batalkan Transaksi"', false);
    $this->delete(route('barang-keluar.destroy', $entry))->assertForbidden();
    $role->update(['permissions' => Role::emptyPermissions()]);
    $this->user->unsetRelation('role');
    $this->get(route('barang-keluar.index'))->assertForbidden();
});

test('reversed outgoing detail keeps allocation history and hides cancellation', function () {
    $role = Role::create(['name' => 'Outgoing Supervisor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $entry = $this->service->issue($this->payload);
    $this->service->reverse($entry, $this->user->id);
    $this->actingAs($this->user)->get(route('barang-keluar.index'))
        ->assertOk()->assertSee('Dibatalkan')->assertSee('Rp1.960.000')->assertDontSee('Rp1.960.000,00')
        ->assertDontSee('title="Batalkan Transaksi"', false);
    expect($entry->alokasis()->count())->toBe(2);
});

test('outgoing modal query count stays constant as the page grows', function () {
    $role = Role::create(['name' => 'Query Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $this->user->load('role');
    $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 1]));
    $this->actingAs($this->user);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('barang-keluar.index'))->assertOk();
    $first = count(DB::getQueryLog());
    DB::disableQueryLog();
    for ($i = 0; $i < 4; $i++) {
        $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 1]));
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('barang-keluar.index'))->assertOk();
    $second = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($second)->toBe($first);
});

test('outgoing table separates item identity and confirms stock restoration', function () {
    $role = Role::create(['name' => 'Table Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $entry = $this->service->issue($this->payload);
    $response = $this->actingAs($this->user)->get(route('barang-keluar.index'));
    $response->assertOk()->assertSee('ID Barang')->assertSee('Nama Barang')
        ->assertSee('Status')->assertSee('Aktif')
        ->assertSee('11-12-2026')->assertSee('01-12-2026')
        ->assertSee('Rp1.960.000')->assertDontSee('Rp1.960.000,00')->assertSee('Rp108.888,89')
        ->assertSee('mengembalikan stok sebesar +18')
        ->assertSee('Histori transaksi, riwayat alokasi FIFO, serta audit trail tetap tersimpan')
        ->assertSee('title="Batalkan Transaksi"', false)->assertSee('Detail Transaksi');
    preg_match('/<table[^>]*>(.*?)<\/table>/s', $response->getContent(), $table);
    preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $table[1], $headers);
    expect(count($headers[1]))->toBe(11);
    expect(trim(strip_tags($headers[1][2])))->toBe('ID Barang');
    expect(trim(strip_tags($headers[1][3])))->toBe('Nama Barang');
    expect(trim(strip_tags($headers[1][4])))->toBe('Pengguna');
    expect(trim(strip_tags($headers[1][9])))->toBe('Status');
    preg_match('/<tbody[^>]*>.*?<tr[^>]*>(.*?)<\/tr>/s', $table[1], $row);
    preg_match_all('/<td\b[^>]*>(.*?)<\/td>/s', $row[1], $cells);
    expect(trim(strip_tags($cells[1][2])))->toBe('BRG-001');
    expect(trim(strip_tags($cells[1][3])))->toBe(Barang::findOrFail('BRG-001')->name);
    expect(trim(strip_tags($cells[1][4])))->toBe($this->user->name);
    $this->delete(route('barang-keluar.destroy', $entry), ['cancel_reason' => 'Pembatalan uji pemulihan stok'])->assertRedirect();
    expect($entry->fresh()->reversed_at)->not->toBeNull();
    expect(BarangMasuk::where('barang_id', 'BRG-001')->sum('remaining_quantity'))->toBe(45);
});

test('outgoing Rupiah presentation preserves fractional cents and omits whole cents', function () {
    $role = Role::create(['name' => 'Currency Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $this->service->receive(['barang_id' => 'BRG-002', 'pengguna_id' => $this->user->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier', 'tanggal_masuk' => '2026-12-11',
        'jumlah_barang' => 3, 'hpp' => '12.50']);
    $entry = $this->service->issue(array_merge($this->payload, ['barang_id' => 'BRG-002', 'jumlah_keluar' => 2]));
    $this->actingAs($this->user)->get(route('barang-keluar.index'))
        ->assertOk()->assertSee('Rp12,50')->assertSee('Rp25')->assertDontSee('Rp25,00');
    expect($entry->fresh()->hpp)->toBe('12.50')->and($entry->fresh()->total_hpp)->toBe('25.00');
});

test('incoming UI shows separate identity columns, names and batch stock without changing records', function () {
    $role = Role::create(['name' => 'Incoming Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $this->service->issue($this->payload);
    $before = BarangMasuk::orderBy('id')->get()->map(fn ($batch) => $batch->getRawOriginal())->all();
    $batches = BarangMasuk::orderBy('id')->get();
    $response = $this->actingAs($this->user)->get(route('barang-masuk.index'));
    $response->assertOk()->assertSee('Nama Barang')->assertSee('Detail Barang Masuk')
        ->assertSee($this->user->name)->assertSee(Supplier::findOrFail('SUP-001')->name)
        ->assertSee(Barang::findOrFail('BRG-001')->name)->assertSee('01-12-2026')
        ->assertSee('Rp1.000.000')->assertDontSee('Rp1.000.000,00')
        ->assertSee('Stok Batch Terpakai')->assertSee('Sisa Stok Batch FIFO');
    foreach ($batches as $batch) {
        $response->assertSee($batch->displayCode())->assertSee($batch->kode_barang_masuk);
    }
    $response->assertViewHas('entries', function ($entries) use ($batches): bool {
        $used = $entries->keyBy('id');

        return (int) $used[$batches[0]->id]->used_quantity === 10
            && (int) $used[$batches[1]->id]->used_quantity === 8
            && (int) $used[$batches[2]->id]->used_quantity === 0
            && $used[$batches[1]->id]->remaining_quantity === 7;
    });
    preg_match('/<table[^>]*>(.*?)<\/table>/s', $response->getContent(), $table);
    preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $table[1], $headers);
    expect(count($headers[1]))->toBe(11);
    expect(trim(strip_tags($headers[1][2])))->toBe('ID Barang');
    expect(trim(strip_tags($headers[1][3])))->toBe('Nama Barang');
    expect(trim(strip_tags($headers[1][9])))->toBe('Status');
    expect(BarangMasuk::orderBy('id')->get()->map(fn ($batch) => $batch->getRawOriginal())->all())->toBe($before);
    foreach ([$batches[0]->displayCode(), Barang::findOrFail('BRG-001')->name, $this->user->name, Supplier::findOrFail('SUP-001')->name] as $search) {
        $this->get(route('barang-masuk.index', ['q' => $search]))->assertOk()->assertSee($batches[0]->displayCode());
    }
});

test('incoming cancellation protects used batches even after outgoing reversal', function () {
    $role = Role::create(['name' => 'Receipt Supervisor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $issue = $this->service->issue($this->payload);
    $batch = BarangMasuk::orderBy('id')->firstOrFail();
    $this->actingAs($this->user)->deleteJson(route('barang-masuk.destroy', $batch), ['cancel_reason' => 'Uji proteksi batch'])->assertUnprocessable()->assertJsonValidationErrors('cancel_reason');
    expect($batch->fresh()->remaining_quantity)->toBe(0)->and($issue->alokasis()->count())->toBe(2);
    $this->service->reverse($issue, $this->user->id);
    $this->get(route('barang-masuk.index'))->assertOk()->assertSee('Batch barang masuk sudah pernah digunakan dalam transaksi barang keluar dan tidak dapat dibatalkan.')
        ->assertViewHas('entries', fn ($entries) => (int) $entries->firstWhere('id', $batch->id)->used_quantity === 0
            && $entries->firstWhere('id', $batch->id)->remaining_quantity === 10
            && $entries->firstWhere('id', $batch->id)->alokasis_exists);
    $this->deleteJson(route('barang-masuk.destroy', $batch), ['cancel_reason' => 'Uji proteksi setelah reversal'])->assertUnprocessable();
    expect($batch->fresh()->reversed_at)->toBeNull();
});

test('unused incoming cancellation retains history and reports zero used stock', function () {
    $role = Role::create(['name' => 'Receipt Operator', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $batch = BarangMasuk::firstOrFail();
    $this->actingAs($this->user)->get(route('barang-masuk.index'))->assertOk()->assertSee('mengurangi stok tersedia sebesar 10');
    $this->delete(route('barang-masuk.destroy', $batch), ['cancel_reason' => 'Uji pembatalan batch belum dipakai'])->assertRedirect();
    expect($batch->fresh()->reversed_at)->not->toBeNull();
    expect(BarangMasuk::count())->toBe(3);
    $this->get(route('barang-masuk.index'))->assertOk()->assertSee('Dibatalkan')
        ->assertViewHas('entries', fn ($entries) => (int) $entries->firstWhere('id', $batch->id)->used_quantity === 0
            && $entries->firstWhere('id', $batch->id)->remaining_quantity === 0);
});

test('incoming read permission protects detail and cancellation', function () {
    $permissions = Role::emptyPermissions();
    $permissions['barang_masuk']['read'] = true;
    $role = Role::create(['name' => 'Receipt Reader', 'permissions' => $permissions]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $batch = BarangMasuk::firstOrFail();
    $this->actingAs($this->user)->get(route('barang-masuk.index'))
        ->assertOk()->assertSee('Detail Transaksi')->assertDontSee('title="Batalkan Transaksi"', false);
    $this->delete(route('barang-masuk.destroy', $batch))->assertForbidden();
    $role->update(['permissions' => Role::emptyPermissions()]);
    $this->user->unsetRelation('role');
    $this->get(route('barang-masuk.index'))->assertForbidden();
});

test('incoming query count remains constant with additional receipt detail modals', function () {
    $role = Role::create(['name' => 'Receipt Query Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $this->user->load('role');
    $this->actingAs($this->user);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('barang-masuk.index'))->assertOk();
    $before = count(DB::getQueryLog());
    DB::disableQueryLog();
    for ($i = 0; $i < 4; $i++) {
        $this->service->receive(['barang_id' => 'BRG-002', 'pengguna_id' => $this->user->id,
            'supplier_id' => 'SUP-002', 'supplier_name' => 'Supplier', 'jumlah_barang' => 2,
            'tanggal_masuk' => '2026-12-11', 'hpp' => '12.50']);
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('barang-masuk.index'))->assertOk()->assertSee('Rp12,50')->assertSee('Rp25')->assertDontSee('Rp25,00');
    $after = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($after)->toBe($before);
});

test('inventory tables share compact layout and matching column alignment', function () {
    $role = Role::create(['name' => 'Layout Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active', 'name' => 'Petugas Gudang Utama']);
    Barang::findOrFail('BRG-001')->update(['name' => 'Timbangan Digital Laboratorium']);
    $this->service->issue($this->payload);
    $this->actingAs($this->user);
    foreach (['masuk' => [0, 6, 9, 10], 'keluar' => [0, 5, 9, 10]] as $kind => $centerColumns) {
        $response = $this->get(route('barang-'.$kind.'.index'));
        $response->assertOk()->assertSee('app-table inventory-table', false)->assertSee('01-12-2026');
        preg_match('/<table[^>]*>(.*?)<\/table>/s', $response->getContent(), $table);
        preg_match_all('/<th\b([^>]*)>(.*?)<\/th>/s', $table[1], $headers);
        expect(count($headers[1]))->toBe(11);
        foreach ($headers[1] as $index => $attributes) {
            expect($attributes)->toContain('whitespace-nowrap');
            if (in_array($index, $centerColumns, true)) {
                expect($attributes)->toContain('text-center');
            }
        }
        preg_match('/<tbody[^>]*>.*?<tr[^>]*>(.*?)<\/tr>/s', $table[1], $row);
        preg_match_all('/<td\b([^>]*)>/', $row[1], $cells);
        foreach ($centerColumns as $index) {
            expect($cells[1][$index])->toContain('text-center');
        }
        $moneyColumns = $kind === 'masuk' ? [8] : [7, 8];
        foreach ($moneyColumns as $index) {
            expect($headers[1][$index])->toContain('text-right');
            expect($cells[1][$index])->toContain('text-right');
        }
        if (getenv('FIFO_TABLE_SNAPSHOTS') === '1') {
            $directory = storage_path('app/private/table-visual');
            if (! is_dir($directory)) {
                mkdir($directory, 0700, true);
            }
            file_put_contents($directory.'/'.$kind.'-raw.html', $response->getContent());
        }
    }
});

test('report tables retain transaction data without rendering summaries', function () {
    $role = Role::create(['name' => 'Report Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $cancelled = $this->service->issue($this->payload);
    $this->service->reverse($cancelled, $this->user->id);
    $active = $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 2]));
    $receipt = BarangMasuk::orderByDesc('id')->firstOrFail();
    $this->service->reverse($receipt, $this->user->id);
    $before = DB::table('barang_keluars')->get()->toJson();
    $this->actingAs($this->user);
    foreach (['masuk', 'keluar'] as $kind) {
        $response = $this->get(route('laporan.barang-'.$kind.'.index'));
        $response->assertOk()->assertSee('app-table inventory-table', false)->assertSee('Nama Barang')
            ->assertSee('Pengguna')->assertDontSee('ID Pengguna')->assertDontSee('ID Supplier')
            ->assertSee('Dibatalkan')->assertSee($this->user->name)->assertSee(Barang::findOrFail('BRG-001')->name)
            ->assertDontSee('Transaksi Aktif')->assertDontSee('Total Harga Aktif')->assertDontSee('Total HPP Aktif')
            ->assertDontSee('<dl', false);
        expect($response->getContent())->toMatch('/<\/table>\s*<\/div>\s*<div class="border-t border-slate-200 bg-white px-4 py-3">/');
        preg_match('/<table[^>]*>(.*?)<\/table>/s', $response->getContent(), $table);
        preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $table[1], $headers);
        expect(count($headers[1]))->toBe(10);
        expect(trim(strip_tags($headers[1][9])))->toBe('Status');
    }
    $this->get(route('laporan.barang-masuk.index'))->assertSee('Total Harga')
        ->assertSee(Supplier::findOrFail('SUP-001')->name)
        ->assertViewHas('summary', fn ($summary) => $summary['active_count'] === 2 && $summary['cancelled_count'] === 1 && (float) $summary['active_total'] === 2800000.0);
    $this->get(route('laporan.barang-keluar.index'))->assertSee('HPP per Unit')->assertSee('Rp108.888,89')
        ->assertSee('11-12-2026')->assertSee('Rp1.960.000')->assertDontSee('Rp1.960.000,00')
        ->assertViewHas('summary', fn ($summary) => $summary['active_count'] === 1 && $summary['cancelled_count'] === 1 && (float) $summary['active_total'] === 200000.0);
    $this->get(route('laporan.barang-keluar.index', ['q' => $active->displayCode()]))->assertSee($active->displayCode())->assertDontSee($cancelled->displayCode());
    $this->get(route('laporan.barang-masuk.index', ['q' => $receipt->displayCode()]))->assertSee($receipt->displayCode());
    expect(DB::table('barang_keluars')->get()->toJson())->toBe($before);
});

test('report PDF exports match rows and keep table cells within the page', function (string $kind) {
    $role = Role::create(['name' => 'PDF Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active', 'name' => 'Petugas Gudang Utama']);
    Barang::findOrFail('BRG-001')->update(['name' => 'Timbangan Digital Laboratorium']);
    $issue = $this->service->issue($this->payload);
    $this->service->reverse($issue, $this->user->id);
    $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 2]));
    $renderer = app('dompdf.wrapper');
    $bounds = [];
    $renderedText = [];
    $renderer->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$bounds, &$renderedText): void {
        if ($frame->get_node()->nodeName === '#text') {
            $renderedText[] = trim($frame->get_node()->textContent);
        }
        if (in_array($frame->get_node()->nodeName, ['th', 'td'], true) || ($frame->get_node()->nodeName === '#text' && trim($frame->get_node()->textContent) !== '')) {
            $bounds[] = [$frame->get_position('x'), $frame->get_margin_width()];
        }
    }]]);
    $captured = null;
    Pdf::shouldReceive('loadView')->once()->andReturnUsing(function ($view, $data) use ($renderer, &$captured) {
        $captured = $data;

        return $renderer->loadView($view, $data);
    });
    $response = $this->actingAs($this->user)->get(route('laporan.barang-'.$kind.'.export'));
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
    expect(count($captured['headers']))->toBe(9);
    expect($captured['headers'][8])->toBe('Status');
    foreach ($captured['rows'] as $row) {
        expect(count($row))->toBe(9);
        expect($row[0])->toMatch('/^'.($kind === 'masuk' ? 'BM' : 'BK').'-[0-9]{6,}$/');
        expect(implode(' ', $row))->toContain('Timbangan Digital Laboratorium')->toContain('Petugas Gudang Utama');
    }
    if ($kind === 'keluar') {
        $cancelledRow = collect($captured['rows'])->first(fn ($row) => $row[0] === $issue->displayCode());
        expect($cancelledRow[5])->toBe('11-12-2026');
        expect($cancelledRow[8])->toBe('Dibatalkan');
        expect($cancelledRow[6])->toBe('Rp108.888,89')->and($cancelledRow[7])->toBe('Rp1.960.000');
        expect($captured['summary']['active_count'])->toBe(1);
        expect((float) $captured['summary']['active_total'])->toBe(200000.0);
    } else {
        expect($captured['headers'])->toBe(['ID Barang Masuk', 'ID Barang', 'Nama Barang', 'Pengguna', 'Supplier', 'Jumlah Barang', 'Tanggal Masuk', 'Total Harga', 'Status']);
        expect($captured['rows'][0][4])->toBe(Supplier::findOrFail('SUP-001')->name);
        expect($captured['rows'][0][6])->toBe('10-12-2026');
        expect($captured['rows'][0][8])->toBe('Aktif');
    }
    $pdfText = implode(' ', $renderedText);
    expect($pdfText)->not->toContain('Transaksi aktif:')->not->toContain('Total Harga Aktif')->not->toContain('Total HPP Aktif');
    expect($pdfText)->toContain('Total data:')->toContain('Sistem Persediaan Barang');
    if ($kind === 'keluar') {
        expect($pdfText)->toContain('Dibatalkan')->toContain('1.960.000');
    }
    $dompdf = $renderer->getDomPDF();
    expect($dompdf->getCanvas()->get_page_count())->toBe(1);
    $pageWidth = $dompdf->getCanvas()->get_width();
    expect(count($bounds))->toBeGreaterThan(8);
    foreach ($bounds as [$left, $width]) {
        expect($left)->toBeGreaterThanOrEqual(0);
        expect($left + $width)->toBeLessThanOrEqual($pageWidth + 0.5);
    }
    if (getenv('FIFO_REPORT_SNAPSHOTS') === '1') {
        $directory = storage_path('app/private/report-visual');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($directory.'/'.$kind.'.pdf', $response->getContent());
        file_put_contents($directory.'/'.$kind.'-pdf.html', view('exports.pdf-table', $captured)->render());
        file_put_contents($directory.'/'.$kind.'-raw.html', $this->get(route('laporan.barang-'.$kind.'.index'))->getContent());
    }
})->with(['masuk', 'keluar']);

test('report names are eager loaded for all rows', function () {
    $role = Role::create(['name' => 'Report Query Auditor', 'permissions' => Role::fullPermissions()]);
    $this->user->update(['role_id' => $role->id, 'status' => 'active']);
    $this->user->load('role');
    $this->actingAs($this->user);
    $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 1]));
    $countQueries = function (string $kind): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('laporan.barang-'.$kind.'.index'))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $before = [$countQueries('masuk'), $countQueries('keluar')];
    for ($i = 0; $i < 3; $i++) {
        $this->service->receive(['barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id,
            'supplier_id' => 'SUP-002', 'supplier_name' => 'Supplier', 'jumlah_barang' => 1,
            'tanggal_masuk' => '2026-12-11', 'hpp' => '12.50']);
        $this->service->issue(array_merge($this->payload, ['jumlah_keluar' => 1]));
    }
    expect([$countQueries('masuk'), $countQueries('keluar')])->toBe($before);
});
