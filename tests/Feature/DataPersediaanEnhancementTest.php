<?php

use App\Models\Barang;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');

    $this->fullRole = Role::query()->create([
        'name' => 'Super Admin Persediaan Test',
        'permissions' => Role::fullPermissions(),
    ]);
    $this->actor = User::factory()->create([
        'role_id' => $this->fullRole->id,
        'status' => 'active',
    ]);
    $this->actor->load('role');
    $this->actingAs($this->actor);

    Supplier::query()->whereKey('SUP-001')->update(['name' => 'PT Supplier Persediaan Uji']);
    $this->service = app(FifoInventoryService::class);
});

test('data persediaan renders standardized UI, 11 table columns, no CRUD/summary clutter, and keeps laporan stock separate', function () {
    Barang::query()->whereKey('BRG-001')->update([
        'name' => 'Timbangan Analitik Digital',
        'category' => 'Alat Ukur',
        'unit' => 'Unit',
        'minimum_stock' => 5,
        'is_active' => true,
    ]);

    $resp = $this->get(route('persediaan.index'))->assertOk();

    $resp->assertSee('Data Persediaan')
        ->assertSee('Monitoring stok barang dan nilai persediaan terkini.')
        ->assertSee('Cari nama atau ID barang...')
        ->assertDontSee('Tambah Persediaan')
        ->assertDontSee('Total Barang')
        ->assertDontSee('Total Nilai Persediaan')
        ->assertSeeInOrder([
            'No', 'ID Persediaan', 'ID Barang', 'Nama Barang',
            'Stok Tersedia', 'Satuan', 'Stok Minimum',
            'HPP Rata-rata Saldo', 'Nilai Persediaan', 'Status Stok', 'Aksi',
        ])
        ->assertSee('Lihat Detail Persediaan')
        ->assertSee('Rincian Stok Penerimaan')
        ->assertDontSee('Alokasi FIFO');

    // Laporan Persediaan remains strictly without Status or Status Stok columns
    $this->get(route('laporan.stock.index'))
        ->assertOk()
        ->assertDontSee('Status Stok')
        ->assertDontSee('>Status<', false);
});

test('stock status automatically follows all boundary rules and preserves negative anomalies without masking', function () {
    $svc = app(InventoryStockService::class);

    expect($svc->resolveStockState(0, 0))->toBe(['empty', 'Habis'])
        ->and($svc->resolveStockState(0, 5))->toBe(['empty', 'Habis'])
        ->and($svc->resolveStockState(2, 5))->toBe(['low', 'Menipis'])
        ->and($svc->resolveStockState(5, 5))->toBe(['low', 'Menipis'])
        ->and($svc->resolveStockState(6, 5))->toBe(['available', 'Tersedia'])
        ->and($svc->resolveStockState(10, 0))->toBe(['available', 'Tersedia'])
        ->and($svc->resolveStockState(-2, 5))->toBe(['anomaly', 'Anomali Saldo']);

    Barang::query()->whereKey('BRG-001')->update(['name' => 'Timbangan Status A', 'minimum_stock' => 5]);
    Barang::query()->whereKey('BRG-002')->update(['name' => 'Timbangan Status B', 'minimum_stock' => 5]);
    Barang::query()->whereKey('BRG-003')->update(['name' => 'Timbangan Status C', 'minimum_stock' => 0]);

    // BRG-001 -> 6 units (> min 5) => Tersedia
    $bm1 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 6, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);
    // BRG-002 -> 5 units (== min 5) => Menipis
    $this->service->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-01', 'hpp' => '50000.00',
    ]);
    // BRG-003 -> 0 units (min 0) => Habis

    $html = $this->get(route('persediaan.index'))->assertOk();
    $html->assertSee('bg-[#DCFCE7] text-[#166534]', false)
        ->assertSee('bg-[#FEF3C7] text-[#92400E]', false)
        ->assertSee('bg-[#FEE2E2] text-[#991B1B]', false);

    // Issuing 2 units of BRG-001 brings it from 6 -> 4 (Tersedia -> Menipis), and cancelling restores it -> Tersedia
    $bk = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id, 'jumlah_keluar' => 2, 'tanggal_keluar' => '2026-12-02',
    ]);
    expect($svc->rows()->firstWhere('item_id', 'BRG-001')['stock_status'])->toBe('Menipis');

    $this->service->cancelOutgoing($bk, 'Batalkan untuk pemulihan status Tersedia', $this->actor->id);
    expect($svc->rows()->firstWhere('item_id', 'BRG-001')['stock_status'])->toBe('Tersedia');

    // Simulate integrity anomaly (-1 remaining_quantity) on BRG-001 batch and ensure negative value is surfaced, not zeroed
    DB::table('barang_masuks')->where('id', $bm1->id)->update(['remaining_quantity' => -1]);
    $anomalyRow = $svc->rows()->firstWhere('item_id', 'BRG-001');
    expect($anomalyRow['stock'])->toBe(-1)
        ->and($anomalyRow['stock_state'])->toBe('anomaly')
        ->and($anomalyRow['stock_status'])->toBe('Anomali Saldo');
});

test('detail persediaan validates exact multi-batch FIFO math, chronological order, cancelled exclusion, and zero-stock state', function () {
    // Master price deliberately set different (Rp999.999) to prove batch acquisition cost is used instead
    Barang::query()->whereKey('BRG-010')->update([
        'name' => 'Timbangan Analitik Presisi',
        'category' => 'Alat Laboratorium',
        'unit' => 'Unit',
        'price' => 999999,
        'minimum_stock' => 5,
    ]);

    // Cancelled batch must NOT appear in active batch details or stock total
    $cancelled = $this->service->receive([
        'barang_id' => 'BRG-010', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 100, 'tanggal_masuk' => '2026-12-01', 'hpp' => '500000.00',
    ]);
    $this->service->cancelIncoming($cancelled, 'Batch dibatalkan sebelum dipakai', $this->actor->id);

    // Exact arithmetic scenario from spec Section 13:
    // Batch 1: 5 x 300.000 = 1.500.000 (originally 15, after issuing 10 => 5 remaining)
    $b1 = $this->service->receive([
        'barang_id' => 'BRG-010', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 15, 'tanggal_masuk' => '2026-12-02', 'hpp' => '300000.00',
    ]);
    $this->service->issue([
        'barang_id' => 'BRG-010', 'pengguna_id' => $this->actor->id, 'jumlah_keluar' => 10, 'tanggal_keluar' => '2026-12-03',
    ]);
    // Batch 2: 40 x 21.000 = 840.000
    $b2 = $this->service->receive([
        'barang_id' => 'BRG-010', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 40, 'tanggal_masuk' => '2026-12-05', 'hpp' => '21000.00',
    ]);
    // Batch 3: 10 x 12.000 = 120.000
    $b3 = $this->service->receive([
        'barang_id' => 'BRG-010', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-08', 'hpp' => '12000.00',
    ]);

    $detail = $this->getJson(route('persediaan.show', 'BRG-010'))
        ->assertOk()
        ->assertJsonPath('inventory_id', 'INV-010')
        ->assertJsonPath('stock', 55)
        ->assertJsonPath('total_batch_remaining', 55)
        ->assertJsonPath('inventory_value', '2460000.00')
        ->assertJsonPath('total_batch_value', '2460000.00')
        ->assertJsonPath('hpp', '44727.27')
        ->assertJsonPath('stock_status', 'Tersedia')
        ->json();

    expect($detail['batches'])->toHaveCount(3)
        ->and($detail['batches'][0]['id'])->toBe($b1->id)
        ->and($detail['batches'][0]['sisa_stok'])->toBe(5)
        ->and($detail['batches'][0]['nilai_sisa'])->toBe('1500000.00')
        ->and($detail['batches'][1]['id'])->toBe($b2->id)
        ->and($detail['batches'][1]['sisa_stok'])->toBe(40)
        ->and($detail['batches'][1]['nilai_sisa'])->toBe('840000.00')
        ->and($detail['batches'][2]['id'])->toBe($b3->id)
        ->and($detail['batches'][2]['sisa_stok'])->toBe(10)
        ->and($detail['batches'][2]['nilai_sisa'])->toBe('120000.00');

    // Out-of-stock item returns empty batches array & Habis status
    $this->getJson(route('persediaan.show', 'BRG-009'))
        ->assertOk()
        ->assertJsonPath('stock', 0)
        ->assertJsonPath('stock_status', 'Habis')
        ->assertJsonPath('hpp', '0.00')
        ->assertJsonPath('batches', []);
});

test('search, filters, pagination, multi-page export PDF, notification non-duplication, and permissions work cleanly', function () {
    Barang::query()->whereKey('BRG-001')->update(['name' => 'Timbangan Elektronik Beta', 'category' => 'Uji Kategori', 'minimum_stock' => 2]);
    $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 8, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);

    // Inactive item with stock > 0 stays visible; inactive zero-stock is hidden by default but searchable
    Barang::query()->whereKey('BRG-002')->update(['name' => 'Arsip Nonaktif Nol', 'category' => 'Uji Kategori', 'is_active' => false]);
    Barang::query()->whereKey('BRG-003')->update(['name' => 'Arsip Nonaktif Berstok', 'category' => 'Uji Kategori', 'minimum_stock' => 2, 'is_active' => true]);
    $this->service->receive([
        'barang_id' => 'BRG-003', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 4, 'tanggal_masuk' => '2026-12-01', 'hpp' => '80000.00',
    ]);
    Barang::query()->whereKey('BRG-003')->update(['is_active' => false]);

    // Search by nama barang, ID barang, ID persediaan
    $this->get(route('persediaan.index', ['q' => 'INV-001']))->assertOk()->assertSee('Timbangan Elektronik Beta');
    $this->get(route('persediaan.index', ['q' => 'BRG-002']))->assertOk()->assertSee('Arsip Nonaktif Nol');
    $this->get(route('persediaan.index'))->assertOk()
        ->assertDontSee('Arsip Nonaktif Nol')
        ->assertSee('Arsip Nonaktif Berstok');

    // Combine stock_state + category + search + pagination (add 12 available items in same category)
    foreach (range(1, 12) as $i) {
        $id = 'BRG-8'.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        Barang::query()->create([
            'id' => $id, 'name' => 'Item Ekspor Persediaan '.$i, 'category' => 'Uji Kategori',
            'unit' => 'Unit', 'price' => 25000, 'minimum_stock' => 2, 'is_active' => true,
        ]);
        $this->service->receive([
            'barang_id' => $id, 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
            'supplier_name' => 'PT Supplier Persediaan Uji', 'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-02', 'hpp' => '25000.00',
        ]);
    }

    $this->get(route('persediaan.index', ['stock_state' => 'available', 'category' => 'Uji Kategori', 'page' => 2]))
        ->assertOk()
        ->assertSee('stock_state=available')
        ->assertSee('Item Ekspor Persediaan');

    // Opening index, detail, and export MUST NOT create any new notifications
    $notifBefore = DB::table('notifications')->count();
    $this->get(route('persediaan.index'))->assertOk();
    $this->getJson(route('persediaan.show', 'BRG-001'))->assertOk();
    $pdf = $this->get(route('persediaan.export', ['stock_state' => 'available', 'category' => 'Uji Kategori']))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('pdf')
        ->and(DB::table('notifications')->count())->toBe($notifBefore);

    // Permissions check: Petugas Gudang has data_persediaan.read; Viewer without read gets 403
    $petugasRole = Role::query()->where('name', 'Petugas Gudang')->firstOrFail();
    $petugas = User::factory()->create(['role_id' => $petugasRole->id, 'status' => 'active']);
    $petugas->load('role');
    $this->actingAs($petugas)->get(route('persediaan.index'))->assertOk();
    $this->actingAs($petugas)->getJson(route('persediaan.show', 'BRG-001'))->assertOk();
    $this->actingAs($petugas)->get(route('persediaan.export'))->assertOk();

    $blockedRole = Role::query()->create(['name' => 'No Persediaan', 'permissions' => Role::emptyPermissions()]);
    $blocked = User::factory()->create(['role_id' => $blockedRole->id, 'status' => 'active']);
    $blocked->load('role');
    $this->actingAs($blocked)->get(route('persediaan.index'))->assertForbidden();
    $this->actingAs($blocked)->getJson(route('persediaan.show', 'BRG-001'))->assertForbidden();
    $this->actingAs($blocked)->get(route('persediaan.export'))->assertForbidden();

    auth()->logout();
    $this->get(route('persediaan.index'))->assertRedirect(route('login'));
});
