<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $role = Role::create(['name' => 'Filter Standardizer', 'permissions' => Role::fullPermissions()]);
    $this->actor = User::factory()->create([
        'name' => 'Petugas Gudang Alpha',
        'email' => 'gudang.alpha@example.com',
        'role_id' => $role->id,
        'status' => 'active',
    ]);
    $this->otherUser = User::factory()->create([
        'name' => 'Admin Audit Beta',
        'email' => 'audit.beta@example.com',
        'role_id' => $role->id,
        'status' => 'active',
    ]);
    $this->actingAs($this->actor);

    $this->inactiveSupplier = Supplier::create([
        'id' => 'SUP-901',
        'name' => 'CV Historis Nonaktif',
        'contact_name' => 'Budi Santoso',
        'email' => 'budi.historis@supplier901.test',
        'phone' => '081999888777',
        'address' => 'Jl. Arsip Industri No. 99',
        'is_active' => true,
    ]);

    Supplier::whereKey('SUP-001')->update([
        'email' => 'cs@bintangaktif.test',
        'phone' => '081234560001',
    ]);

    Barang::whereKey('BRG-001')->update(['name' => 'Timbangan Standar Satu', 'category' => 'Kategori Alpha']);
    Barang::whereKey('BRG-002')->update(['name' => 'Timbangan Standar Dua', 'category' => 'Kategori Beta']);

    $service = app(FifoInventoryService::class);
    $this->bmActive = $service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-901',
        'supplier_name' => $this->inactiveSupplier->name,
        'jumlah_barang' => 15,
        'hpp' => '10000.00',
        'tanggal_masuk' => '2026-12-02',
    ]);
    $this->inactiveSupplier->update(['is_active' => false]);

    $this->bmCancelled = $service->receive([
        'barang_id' => 'BRG-002',
        'pengguna_id' => $this->otherUser->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier 1',
        'jumlah_barang' => 8,
        'hpp' => '25000.00',
        'tanggal_masuk' => '2026-12-06',
    ]);
    $service->cancelIncoming($this->bmCancelled, 'Kesalahan pencatatan uji filter', $this->actor->id);

    $this->bkOriginal = $service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2,
        'tanggal_keluar' => '2026-12-04',
    ]);
    $this->bkCorrectedReplacement = $service->correctOutgoing($this->bkOriginal, [
        'barang_id' => 'BRG-001',
        'jumlah_keluar' => 3,
        'tanggal_keluar' => '2026-12-05',
        'edit_reason' => 'Revisi jumlah standar uji filter',
    ], $this->actor->id);

    $this->bkCancelled = $service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->otherUser->id,
        'jumlah_keluar' => 4,
        'tanggal_keluar' => '2026-12-08',
    ]);
    $service->cancelOutgoing($this->bkCancelled, 'Pembatalan uji filter', $this->actor->id);
});

test('all menu search placeholders match standardized global specification', function () {
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('placeholder="Cari menu..."', false);

    $this->get(route('roles.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari nama peran..."', false);

    $this->get(route('users.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari nama atau email pengguna..."', false);

    $this->get(route('suppliers.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari nama atau ID supplier..."', false);

    $this->get(route('barang.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari nama atau ID barang..."', false);

    $this->get(route('persediaan.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari nama atau ID barang..."', false);

    $this->get(route('barang-masuk.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari ID transaksi, barang, atau supplier..."', false)
        ->assertSee('Jumlah Masuk', false);

    $this->get(route('barang-keluar.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari ID transaksi atau nama barang..."', false);

    $this->get(route('laporan.barang-masuk.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari ID transaksi, barang, atau supplier..."', false);

    $this->get(route('laporan.barang-keluar.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari ID transaksi atau nama barang..."', false);

    $this->get(route('laporan.stock.index'))
        ->assertOk()
        ->assertSee('placeholder="Cari nama atau ID barang..."', false)
        ->assertDontSee('Status Stok');
});

test('barang masuk filters combine date range supplier including inactive and status cleanly', function () {
    $before = [BarangMasuk::all()->toJson(), BarangKeluar::all()->toJson(), DB::table('barang_keluar_alokasis')->get()->toJson()];

    // Inactive historical supplier must be selectable and filterable.
    $response = $this->get(route('barang-masuk.index', [
        'start_date' => '01-12-2026',
        'end_date' => '03-12-2026',
        'supplier_id' => 'SUP-901',
        'status' => 'active',
        'q' => 'Standar Satu',
    ]))->assertOk();

    expect($response->viewData('entries')->pluck('id')->all())->toBe([$this->bmActive->id]);
    $response->assertSee('CV Historis Nonaktif (Nonaktif)', false);

    // Cancelled status filter works independently.
    $cancelledResponse = $this->get(route('barang-masuk.index', ['status' => 'cancelled']))->assertOk();
    expect($cancelledResponse->viewData('entries')->pluck('id')->all())->toBe([$this->bmCancelled->id]);

    // Invalid date range rejected.
    $this->getJson(route('barang-masuk.index', [
        'start_date' => '10-12-2026',
        'end_date' => '01-12-2026',
    ]))->assertUnprocessable();

    expect([BarangMasuk::all()->toJson(), BarangKeluar::all()->toJson(), DB::table('barang_keluar_alokasis')->get()->toJson()])->toBe($before);
});

test('barang keluar table places pengguna after nama barang and supports date and status filters', function () {
    $html = $this->get(route('barang-keluar.index'))->assertOk()->getContent();

    preg_match('/<thead[^>]*>(.*?)<\/thead>/s', $html, $thead);
    $theadHtml = $thead[1] ?? '';
    $posItemId = strpos($theadHtml, '>ID Barang<');
    $posItemName = strpos($theadHtml, '>Nama Barang<');
    $posPengguna = strpos($theadHtml, '>Pengguna<');
    $posQty = strpos($theadHtml, '>Jumlah Keluar<');
    expect($posItemId)->not->toBeFalse()
        ->and($posItemName)->toBeGreaterThan($posItemId)
        ->and($posPengguna)->toBeGreaterThan($posItemName)
        ->and($posQty)->toBeGreaterThan($posPengguna);

    // Does not expose unwanted supplier/price/qty filter inputs on barang-keluar.
    expect($html)->not->toContain('name="supplier_id"');

    $active = $this->get(route('barang-keluar.index', ['status' => 'active']))->assertOk();
    expect($active->viewData('entries')->pluck('id')->all())->toBe([$this->bkCorrectedReplacement->id]);

    $corrected = $this->get(route('barang-keluar.index', ['status' => 'corrected']))->assertOk();
    expect($corrected->viewData('entries')->pluck('id')->all())->toBe([$this->bkOriginal->id]);

    $cancelled = $this->get(route('barang-keluar.index', ['status' => 'cancelled']))->assertOk();
    expect($cancelled->viewData('entries')->pluck('id')->all())->toBe([$this->bkCancelled->id]);

    $dateFiltered = $this->get(route('barang-keluar.index', [
        'start_date' => '05-12-2026',
        'end_date' => '05-12-2026',
    ]))->assertOk();
    expect($dateFiltered->viewData('entries')->pluck('id')->all())->toBe([$this->bkCorrectedReplacement->id]);
});

test('reset filter button preserves search query and clears active filters across menus', function () {
    $incoming = $this->get(route('barang-masuk.index', ['q' => 'Timbangan', 'status' => 'active']))->assertOk();
    $incoming->assertSee(route('barang-masuk.index', ['q' => 'Timbangan']), false);

    $outgoing = $this->get(route('barang-keluar.index', ['q' => 'Timbangan', 'status' => 'cancelled']))->assertOk();
    $outgoing->assertSee(route('barang-keluar.index', ['q' => 'Timbangan']), false);

    $report = $this->get(route('laporan.barang-masuk.index', ['q' => 'Timbangan', 'status' => 'active']))->assertOk();
    $report->assertSee(route('laporan.barang-masuk.index', ['q' => 'Timbangan']), false);

    $barang = $this->get(route('barang.index', ['q' => 'Timbangan', 'status' => 'active']))->assertOk();
    $barang->assertSee(route('barang.index', ['q' => 'Timbangan']), false);
});

test('barang masuk and barang keluar exports synchronize active search filters and standardized headers', function () {
    $capturedIn = null;
    $renderer = app('dompdf.wrapper');
    Pdf::shouldReceive('loadView')->twice()->andReturnUsing(function ($view, $data) use (&$capturedIn, $renderer) {
        $capturedIn[] = $data;

        return $renderer->loadView($view, $data);
    });

    $this->get(route('barang-masuk.export', [
        'q' => 'Standar Dua',
        'start_date' => '06-12-2026',
        'end_date' => '06-12-2026',
        'supplier_id' => 'SUP-001',
        'status' => 'cancelled',
    ]))->assertOk();

    $inPdf = $capturedIn[0];
    expect($inPdf['headers'])->toBe([
        'ID Barang Masuk', 'ID Barang', 'Nama Barang', 'Pengguna', 'Supplier', 'Jumlah Masuk', 'Tanggal Masuk', 'Total Harga', 'Status',
    ])
        ->and($inPdf['rows'])->toHaveCount(1)
        ->and($inPdf['rows'][0][6])->toBe('06-12-2026')
        ->and($inPdf['rows'][0][7])->toBe('Rp200.000')
        ->and($inPdf['rows'][0][8])->toBe('Dibatalkan');

    $this->get(route('barang-keluar.export', [
        'q' => 'Standar Satu',
        'start_date' => '08-12-2026',
        'end_date' => '08-12-2026',
        'status' => 'cancelled',
    ]))->assertOk();

    $outPdf = $capturedIn[1];
    expect($outPdf['headers'])->toBe([
        'ID Barang Keluar', 'ID Barang', 'Nama Barang', 'Pengguna', 'Jumlah Keluar', 'Tanggal Keluar', 'HPP per Unit', 'Total HPP', 'Status',
    ])
        ->and($outPdf['rows'])->toHaveCount(1)
        ->and($outPdf['rows'][0][3])->toBe('Admin Audit Beta')
        ->and($outPdf['rows'][0][5])->toBe('08-12-2026')
        ->and($outPdf['rows'][0][7])->toBe('Rp40.000')
        ->and($outPdf['rows'][0][8])->toBe('Dibatalkan');
});

test('supplier users roles and persediaan searches support all documented fields safely', function () {
    // Supplier searches by email and phone while keeping status restriction active (no OR bypass).
    $emailMatch = $this->get(route('suppliers.index', ['q' => 'budi.historis@supplier901.test', 'status' => 'inactive']))->assertOk();
    expect($emailMatch->viewData('suppliers')->pluck('id')->all())->toBe(['SUP-901']);

    $phoneBlockedByActiveFilter = $this->get(route('suppliers.index', ['q' => '081999888777', 'status' => 'active']))->assertOk();
    expect($phoneBlockedByActiveFilter->viewData('suppliers')->total())->toBe(0);

    // Users search by name and email.
    $userMatch = $this->get(route('users.index', ['q' => 'audit.beta@example.com']))->assertOk();
    expect($userMatch->viewData('users')->pluck('id')->all())->toBe([$this->otherUser->id]);

    // Roles search by name.
    $roleMatch = $this->get(route('roles.index', ['q' => 'Filter Standardizer']))->assertOk();
    expect($roleMatch->viewData('roles')->pluck('name')->all())->toContain('Filter Standardizer');

    // Persediaan searches by inventory id and keeps filter state.
    $stockMatch = $this->get(route('persediaan.index', ['q' => 'Timbangan Standar Satu', 'stock_state' => 'available']))->assertOk();
    expect($stockMatch->viewData('stocks')->pluck('item_id')->all())->toBe(['BRG-001']);
});

test('transaction filters and exports enforce existing role permissions', function () {
    $restrictedRole = Role::create([
        'name' => 'No Transaction Access',
        'permissions' => ['dashboard' => ['read' => true]],
    ]);
    $restrictedUser = User::factory()->create(['role_id' => $restrictedRole->id, 'status' => 'active']);

    $this->actingAs($restrictedUser)
        ->get(route('barang-masuk.index', ['status' => 'active']))
        ->assertForbidden();

    $this->actingAs($restrictedUser)
        ->get(route('barang-keluar.export', ['status' => 'active']))
        ->assertForbidden();
});
