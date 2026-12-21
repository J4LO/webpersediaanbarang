<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangKeluarAlokasi;
use App\Models\BarangMasuk;
use App\Models\InventoryAuditTrail;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->fullRole = Role::create(['name' => 'Full Inventory Admin', 'permissions' => Role::fullPermissions()]);
    $this->actor = User::factory()->create(['role_id' => $this->fullRole->id, 'status' => 'active']);
    $this->actor->load('role');
    $this->actingAs($this->actor);

    Supplier::query()->whereKey('SUP-001')->update(['name' => 'Supplier Satu']);
    Supplier::query()->whereKey('SUP-002')->update(['name' => 'Supplier Dua']);

    Barang::query()->whereKey('BRG-001')->update(['name' => 'Timbangan Digital', 'category' => 'Alat', 'unit' => 'unit', 'minimum_stock' => 5]);
    Barang::query()->whereKey('BRG-002')->update(['name' => 'Timbangan Meja', 'category' => 'Alat', 'unit' => 'pcs', 'minimum_stock' => 2]);

    $this->service = app(FifoInventoryService::class);
    $this->fakeImage = fn (string $name = 'proof.png') => UploadedFile::fake()->createWithContent(
        $name,
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
    );
});

test('incoming unused batch edit supports qty up/down, cost, supplier, item change, and safe date with audit trail', function () {
    $receipt = $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 10,
        'tanggal_masuk' => '2026-12-05',
        'hpp' => '100000.00',
    ]);

    // 1. Edit jumlah bertambah + harga beli + supplier + keterangan
    $this->put(route('barang-masuk.update', $receipt), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'supplier_id' => 'SUP-002',
        'tanggal_masuk' => '06-12-2026',
        'jumlah_barang' => 15,
        'hpp' => '120000.00',
        'keterangan' => 'Revisi kuantitas dan harga faktur',
        'edit_reason' => 'Penyesuaian surat jalan supplier',
    ])->assertRedirect(route('barang-masuk.index'))->assertSessionHas('success');

    $receipt->refresh();
    expect($receipt->jumlah_barang)->toBe(15)
        ->and($receipt->remaining_quantity)->toBe(15)
        ->and($receipt->supplier_id)->toBe('SUP-002')
        ->and($receipt->supplier_name)->toBe('Supplier Dua')
        ->and($receipt->harga_beli)->toBe('120000.00')
        ->and($receipt->total_harga)->toBe('1800000.00')
        ->and($receipt->edited_by)->toBe($this->actor->id);

    $stock1 = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($stock1['stock'])->toBe(15)->and($stock1['inventory_value'])->toBe('1800000.00');

    // 2. Edit jumlah berkurang triggers low stock notification when dropping <= minimum_stock (5)
    $this->put(route('barang-masuk.update', $receipt), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'supplier_id' => 'SUP-002',
        'tanggal_masuk' => '06-12-2026',
        'jumlah_barang' => 4,
        'hpp' => '120000.00',
        'keterangan' => 'Sebagian retur saat bongkar',
        'edit_reason' => 'Koreksi fisik penerimaan',
    ])->assertRedirect(route('barang-masuk.index'));

    $stock1 = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($stock1['stock'])->toBe(4)->and($stock1['inventory_value'])->toBe('480000.00')
        ->and($this->actor->notifications()->where('data->type', 'low_stock')->count())->toBe(1);

    // 3. Edit barang memindahkan stok & nilai antar barang secara atomik
    $this->put(route('barang-masuk.update', $receipt), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-002',
        'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '07-12-2026',
        'jumlah_barang' => 4,
        'hpp' => '125000.00',
        'keterangan' => 'Dipindah ke master barang yang benar',
        'edit_reason' => 'Salah pilih item saat input awal',
    ])->assertRedirect(route('barang-masuk.index'));

    $stocks = app(InventoryStockService::class)->rows()->keyBy('item_id');
    expect($stocks['BRG-001']['stock'])->toBe(0)
        ->and($stocks['BRG-001']['inventory_value'])->toBe('0.00')
        ->and($stocks['BRG-002']['stock'])->toBe(4)
        ->and($stocks['BRG-002']['inventory_value'])->toBe('500000.00')
        ->and(InventoryAuditTrail::where('transaction_type', 'barang_masuk')->where('transaction_id', $receipt->id)->count())->toBe(3);
});

test('incoming edit rejects backdated date breaking FIFO history and blocks allocated or cancelled batches', function () {
    $b1 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);
    $out = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 5, 'tanggal_keluar' => '2026-12-10',
    ]);
    $b2 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-12', 'hpp' => '150000.00',
    ]);

    // Safe date (>= 2026-12-10) succeeds
    $this->put(route('barang-masuk.update', $b2), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '11-12-2026',
        'jumlah_barang' => 10,
        'hpp' => '150000.00',
        'edit_reason' => 'Revisi tanggal masih sesudah keluar terakhir',
    ])->assertRedirect(route('barang-masuk.index'));
    expect($b2->fresh()->tanggal_masuk->format('Y-m-d'))->toBe('2026-12-11');

    // Backdated before 2026-12-10 rejected
    $this->putJson(route('barang-masuk.update', $b2), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '05-12-2026',
        'jumlah_barang' => 10,
        'hpp' => '150000.00',
        'edit_reason' => 'Coba mundurkan sebelum pengeluaran',
    ])->assertUnprocessable()->assertJsonValidationErrors('barang_id');
    expect($b2->fresh()->tanggal_masuk->format('Y-m-d'))->toBe('2026-12-11');

    // Allocated batch b1 blocked from edit & cancel with exact message
    $this->get(route('barang-masuk.edit', $b1))
        ->assertRedirect(route('barang-masuk.index'))
        ->assertSessionHas('error', 'Transaksi tidak dapat diedit karena batch barang masuk sudah pernah digunakan dalam transaksi barang keluar.');

    $this->putJson(route('barang-masuk.update', $b1), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '01-12-2026', 'jumlah_barang' => 12, 'hpp' => '100000.00',
        'edit_reason' => 'Coba ubah batch yang sudah keluar',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.barang_id.0', 'Transaksi tidak dapat diedit karena batch barang masuk sudah pernah digunakan dalam transaksi barang keluar.');

    $this->deleteJson(route('barang-masuk.destroy', $b1), ['cancel_reason' => 'Coba batalkan batch terpakai'])
        ->assertUnprocessable();

    // Nonfinancial note edit on allocated batch succeeds with audit trail
    $this->patch(route('barang-masuk.note', $b1), [
        'keterangan' => 'Faktur asli tersimpan di arsip B2',
        'edit_reason' => 'Menambahkan referensi arsip nonfinansial',
    ])->assertRedirect(route('barang-masuk.index'))->assertSessionHas('success');
    expect($b1->fresh()->keterangan)->toBe('Faktur asli tersimpan di arsip B2')
        ->and($b1->fresh()->jumlah_barang)->toBe(10);

    // Cancel outgoing -> b1 allocation now reversed, yet b1 STILL protected from financial edit & cancellation!
    $this->delete(route('barang-keluar.destroy', $out), ['cancel_reason' => 'Uji reversal'])->assertRedirect();
    expect($b1->fresh()->remaining_quantity)->toBe(10);
    $this->putJson(route('barang-masuk.update', $b1), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '01-12-2026', 'jumlah_barang' => 12, 'hpp' => '100000.00',
        'edit_reason' => 'Coba ubah setelah outgoing direversal',
    ])->assertUnprocessable();
    $this->deleteJson(route('barang-masuk.destroy', $b1), ['cancel_reason' => 'Coba batal setelah reversal'])
        ->assertUnprocessable();

    // Cancel unused b2, then reject re-edit or re-cancel
    $this->delete(route('barang-masuk.destroy', $b2), ['cancel_reason' => 'Batch b2 batal dikirim'])->assertRedirect();
    expect($b2->fresh()->reversed_at)->not->toBeNull()
        ->and($b2->fresh()->remaining_quantity)->toBe(0);

    $this->get(route('barang-masuk.edit', $b2))
        ->assertRedirect(route('barang-masuk.index'))
        ->assertSessionHas('error');
    $this->deleteJson(route('barang-masuk.destroy', $b2), ['cancel_reason' => 'Coba batalkan ulang'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.cancel_reason.0', 'Transaksi sudah dibatalkan sebelumnya.');
});

test('outgoing correction handles qty increase, decrease, multi-batch, item change, rollback, and FIFO history guard', function () {
    $b1 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);
    $b2 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 15, 'tanggal_masuk' => '2026-12-02', 'hpp' => '120000.00',
    ]);
    $otherItemBatch = $this->service->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-002', 'supplier_name' => 'Supplier Dua',
        'jumlah_barang' => 8, 'tanggal_masuk' => '2026-12-01', 'hpp' => '50000.00',
    ]);

    $bk1 = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 8, 'tanggal_keluar' => '2026-12-10',
    ]);

    // 1. Koreksi jumlah bertambah lintas 2 batch: 8 -> 14 (takes 10 from b1 @100k + 4 from b2 @120k = 1.480.000)
    $this->getJson(route('barang-keluar.preview-correction', $bk1).'?'.http_build_query([
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '10-12-2026',
        'jumlah_keluar' => 14,
    ]))->assertOk()
        ->assertJsonPath('available', 25)
        ->assertJsonPath('stock_delta', -6)
        ->assertJsonPath('projected_stock', 11);

    $this->put(route('barang-keluar.update', $bk1), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '10-12-2026',
        'jumlah_keluar' => 14,
        'recipient_name' => 'Gudang Barat',
        'keterangan' => 'Tambah 6 unit pengiriman',
        'edit_reason' => 'Revisi permintaan gudang barat',
    ])->assertRedirect(route('barang-keluar.index'))->assertSessionHas('success');

    $bk1->refresh();
    $bk2 = BarangKeluar::findOrFail($bk1->replaced_by_id);
    expect($bk1->isCorrected())->toBeTrue()
        ->and($bk1->statusLabel())->toBe('Dikoreksi')
        ->and($bk1->alokasis()->count())->toBe(1) // historical allocations kept untouched!
        ->and($bk2->replaces_id)->toBe($bk1->id)
        ->and($bk2->jumlah_keluar)->toBe(14)
        ->and($bk2->total_hpp)->toBe('1480000.00')
        ->and($bk2->alokasis()->count())->toBe(2)
        ->and($b1->fresh()->remaining_quantity)->toBe(0)
        ->and($b2->fresh()->remaining_quantity)->toBe(11);

    // 2. Koreksi jumlah berkurang multi-batch -> single batch (14 -> 6)
    $this->put(route('barang-keluar.update', $bk2), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '10-12-2026',
        'jumlah_keluar' => 6,
        'recipient_name' => 'Gudang Barat',
        'keterangan' => 'Dikurangi sesuai DO final',
        'edit_reason' => 'Penyesuaian pengiriman aktual',
    ])->assertRedirect(route('barang-keluar.index'));

    $bk3 = BarangKeluar::findOrFail($bk2->fresh()->replaced_by_id);
    expect($bk3->jumlah_keluar)->toBe(6)
        ->and($bk3->total_hpp)->toBe('600000.00')
        ->and($b1->fresh()->remaining_quantity)->toBe(4)
        ->and($b2->fresh()->remaining_quantity)->toBe(15);

    // 3. Reject correction when stock is insufficient (rolls back completely!)
    $this->putJson(route('barang-keluar.update', $bk3), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '10-12-2026',
        'jumlah_keluar' => 99,
        'edit_reason' => 'Coba melebihi stok',
    ])->assertUnprocessable()->assertJsonValidationErrors('jumlah_keluar');
    expect($bk3->fresh()->reversed_at)->toBeNull()
        ->and($bk3->fresh()->replaced_by_id)->toBeNull()
        ->and($b1->fresh()->remaining_quantity)->toBe(4)
        ->and($b2->fresh()->remaining_quantity)->toBe(15);

    // 4. Reject if replacement allocation fails midway (atomic DB transaction rollback)
    BarangKeluarAlokasi::creating(function (): void {
        throw new RuntimeException('Simulated DB fault during replacement');
    });
    try {
        expect(fn () => $this->service->correctOutgoing($bk3, [
            'barang_id' => 'BRG-001',
            'tanggal_keluar' => '2026-12-10',
            'jumlah_keluar' => 7,
            'edit_reason' => 'Uji rollback atomik',
        ], $this->actor->id))->toThrow(RuntimeException::class);
        expect($bk3->fresh()->reversed_at)->toBeNull()
            ->and($bk3->fresh()->replaced_by_id)->toBeNull()
            ->and($b1->fresh()->remaining_quantity)->toBe(4)
            ->and($b2->fresh()->remaining_quantity)->toBe(15)
            ->and(BarangKeluar::count())->toBe(3); // bk1, bk2, bk3 only
    } finally {
        BarangKeluarAlokasi::flushEventListeners();
    }

    // 5. Koreksi ganti barang (BRG-001 -> BRG-002) restores BRG-001 to 25 and takes 3 from BRG-002
    $this->put(route('barang-keluar.update', $bk3), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-002',
        'tanggal_keluar' => '10-12-2026',
        'jumlah_keluar' => 3,
        'recipient_name' => 'Divisi QC',
        'edit_reason' => 'Salah pilih barang saat transaksi keluar',
    ])->assertRedirect(route('barang-keluar.index'));

    $bk4 = BarangKeluar::findOrFail($bk3->fresh()->replaced_by_id);
    expect($b1->fresh()->remaining_quantity)->toBe(10)
        ->and($b2->fresh()->remaining_quantity)->toBe(15)
        ->and($otherItemBatch->fresh()->remaining_quantity)->toBe(5)
        ->and($bk4->total_hpp)->toBe('150000.00');

    // 6. Newer active issue blocks FIFO correction of earlier active issue, while allowing non-financial edit
    $bkNewer = $this->service->issue([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2, 'tanggal_keluar' => '2026-12-12',
    ]);
    $this->putJson(route('barang-keluar.update', $bk4), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-002',
        'tanggal_keluar' => '10-12-2026',
        'jumlah_keluar' => 4,
        'edit_reason' => 'Coba ubah qty meski ada pengeluaran lebih baru',
    ])->assertUnprocessable()->assertJsonValidationErrors('barang_id');

    $this->put(route('barang-keluar.update', $bk4), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-002',
        'tanggal_keluar' => '10-12-2026',
        'jumlah_keluar' => 3,
        'recipient_name' => 'Divisi QC Lantai 2',
        'keterangan' => 'Pembaruan penerima nonfinansial',
        'edit_reason' => 'Koreksi nama penerima',
    ])->assertRedirect(route('barang-keluar.index'));
    expect($bk4->fresh()->recipient_name)->toBe('Divisi QC Lantai 2')
        ->and($bk4->fresh()->replaced_by_id)->toBeNull()
        ->and($otherItemBatch->fresh()->remaining_quantity)->toBe(3);

    // 7. Cancel newest multi-step & repeated cancellation rejection
    $this->delete(route('barang-keluar.destroy', $bkNewer), ['cancel_reason' => 'Batal pengiriman QC #2'])->assertRedirect();
    expect($otherItemBatch->fresh()->remaining_quantity)->toBe(5);
    $this->deleteJson(route('barang-keluar.destroy', $bkNewer), ['cancel_reason' => 'Batal ganda'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.cancel_reason.0', 'Transaksi sudah dibatalkan sebelumnya.');
});

test('multi-batch outgoing cancellation restores exact original batches without creating incoming batch', function () {
    $b1 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 4, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);
    $b2 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 6, 'tanggal_masuk' => '2026-12-02', 'hpp' => '200000.00',
    ]);
    $out = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 7, 'tanggal_keluar' => '2026-12-05',
    ]);

    expect($b1->fresh()->remaining_quantity)->toBe(0)
        ->and($b2->fresh()->remaining_quantity)->toBe(3);

    $this->delete(route('barang-keluar.destroy', $out), [
        'cancel_reason' => 'Order dibatalkan pelanggan',
    ])->assertRedirect(route('barang-keluar.index'));

    $out->refresh();
    expect(BarangMasuk::count())->toBe(2) // Never create new incoming batch!
        ->and($b1->fresh()->remaining_quantity)->toBe(4)
        ->and($b1->fresh()->harga_beli)->toBe('100000.00')
        ->and($b2->fresh()->remaining_quantity)->toBe(6)
        ->and($b2->fresh()->harga_beli)->toBe('200000.00')
        ->and($out->reversed_at)->not->toBeNull()
        ->and($out->cancel_reason)->toBe('Order dibatalkan pelanggan')
        ->and($out->alokasis()->count())->toBe(2);

    $stock = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($stock['stock'])->toBe(10)->and($stock['inventory_value'])->toBe('1600000.00');
});

test('double submit idempotency, immutable audit trail, report integration, and role permissions work end to end', function () {
    $b1 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);
    $out = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 4, 'tanggal_keluar' => '2026-12-05',
    ]);

    // Double submit on outgoing correction with same idempotency_key replays without double reversal
    $key = (string) Str::uuid();
    $payload = [
        'idempotency_key' => $key,
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '05-12-2026',
        'jumlah_keluar' => 6,
        'edit_reason' => 'Uji idempotency double submit',
    ];
    $firstResp = $this->put(route('barang-keluar.update', $out), $payload);
    $firstResp->assertRedirect(route('barang-keluar.index'));
    $firstCode = $firstResp->headers->get('X-Transaction-Code');

    $secondResp = $this->put(route('barang-keluar.update', $out), $payload);
    $secondResp->assertRedirect(route('barang-keluar.index'))
        ->assertHeader('X-Transaction-Code', $firstCode);

    expect(BarangKeluar::count())->toBe(2)
        ->and($b1->fresh()->remaining_quantity)->toBe(4);

    // Different payload with same idempotency_key triggers 409 Conflict
    $this->putJson(route('barang-keluar.update', $out), array_replace($payload, ['jumlah_keluar' => 7]))
        ->assertConflict();

    // Reports show Dikoreksi status & active summary excludes reversed original row without double counting
    $this->get(route('laporan.barang-keluar.index'))->assertOk()
        ->assertSee('Dikoreksi')
        ->assertSee($out->displayCode())
        ->assertSee($firstCode)
        ->assertViewHas('summary', fn (array $summary): bool => $summary['active_count'] === 1
            && $summary['cancelled_count'] === 1
            && (int) round((float) $summary['active_total']) === 600000);
    $this->get(route('laporan.barang-keluar.index', ['status' => 'corrected']))->assertOk()
        ->assertSee($out->displayCode())
        ->assertDontSee('>'.$firstCode.'<', false);

    // Audit trail immutability
    $trail = InventoryAuditTrail::firstOrFail();
    expect(fn () => $trail->update(['reason' => 'Tampered']))->toThrow(LogicException::class);
    expect(fn () => $trail->delete())->toThrow(LogicException::class);

    // Role permission boundary checks (Read-only, Update-only, Delete-only)
    $readOnlyPerms = Role::emptyPermissions();
    $readOnlyPerms['barang_masuk']['read'] = true;
    $readOnlyPerms['barang_keluar']['read'] = true;
    $readRole = Role::create(['name' => 'Audit Viewer', 'permissions' => $readOnlyPerms]);
    $viewer = User::factory()->create(['role_id' => $readRole->id, 'status' => 'active']);
    $viewer->load('role');
    $this->actingAs($viewer);

    $this->get(route('barang-masuk.index'))->assertOk()
        ->assertSee('Detail Transaksi')
        ->assertDontSee('lucide-trash-2', false)
        ->assertDontSee('title="Edit Transaksi"', false)
        ->assertDontSee('title="Batalkan Transaksi"', false);
    $this->get(route('barang-masuk.edit', $b1))->assertForbidden();
    $this->delete(route('barang-masuk.destroy', $b1), ['cancel_reason' => 'Akses ilegal'])->assertForbidden();
    $this->get(route('barang-keluar.edit', BarangKeluar::findOrFail(2)))->assertForbidden();
    $this->delete(route('barang-keluar.destroy', BarangKeluar::findOrFail(2)), ['cancel_reason' => 'Akses ilegal'])->assertForbidden();

    // Update-only role can access edit/note, but gets 403 on delete
    $updateOnlyPerms = Role::emptyPermissions();
    $updateOnlyPerms['barang_masuk']['read'] = true;
    $updateOnlyPerms['barang_masuk']['update'] = true;
    $updateOnlyPerms['barang_keluar']['read'] = true;
    $updateOnlyPerms['barang_keluar']['update'] = true;
    $updateRole = Role::create(['name' => 'Audit Editor', 'permissions' => $updateOnlyPerms]);
    $editor = User::factory()->create(['role_id' => $updateRole->id, 'status' => 'active']);
    $editor->load('role');
    $this->actingAs($editor);
    $this->get(route('barang-keluar.edit', BarangKeluar::findOrFail(2)))->assertOk();
    $this->delete(route('barang-keluar.destroy', BarangKeluar::findOrFail(2)), ['cancel_reason' => 'Tidak berhak batal'])->assertForbidden();

    // Never uses trash icon on transaction pages
    $this->actingAs($this->actor);
    $this->get(route('barang-masuk.index'))->assertOk()->assertDontSee('M3 6h18'); // SVG path of lucide trash-2
    $this->get(route('barang-keluar.index'))->assertOk()->assertDontSee('M3 6h18');

    // Incoming edit double submit idempotency check
    $bUnused = $this->service->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-06', 'hpp' => '50000.00',
    ]);
    $inEditKey = (string) Str::uuid();
    $inEditPayload = [
        'idempotency_key' => $inEditKey,
        'barang_id' => 'BRG-002',
        'supplier_id' => 'SUP-002',
        'tanggal_masuk' => '06-12-2026',
        'jumlah_barang' => 8,
        'hpp' => '60000.00',
        'edit_reason' => 'Uji idempotency edit masuk',
    ];
    $this->put(route('barang-masuk.update', $bUnused), $inEditPayload)->assertRedirect(route('barang-masuk.index'));
    $this->put(route('barang-masuk.update', $bUnused), $inEditPayload)->assertRedirect(route('barang-masuk.index'));
    $this->putJson(route('barang-masuk.update', $bUnused), array_replace($inEditPayload, ['jumlah_barang' => 9]))->assertConflict();
    expect($bUnused->fresh()->jumlah_barang)->toBe(8)
        ->and($bUnused->fresh()->auditTrails()->count())->toBe(1);

    // Reconciliation check across all items: InventoryStockService matches SUM(remaining_quantity) and SUM(remaining_quantity * harga_beli)
    $rows = app(InventoryStockService::class)->rows()->keyBy('item_id');
    foreach (Barang::all() as $item) {
        $batches = BarangMasuk::where('barang_id', $item->id)->whereNull('reversed_at')->get();
        $expectedStock = (int) $batches->sum('remaining_quantity');
        expect($rows[$item->id]['stock'])->toBe($expectedStock)
            ->and($rows[$item->id]['stock'])->toBeGreaterThanOrEqual(0);
    }
});

test('all built-in application roles enforce UI and endpoint access and notifications respect commit boundaries', function () {
    $batch = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 8, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);
    $out = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2, 'tanggal_keluar' => '2026-12-05',
    ]);
    $unused = $this->service->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-06', 'hpp' => '50000.00',
    ]);

    $superAdmin = User::factory()->create(['role_id' => Role::where('name', 'Super Admin')->firstOrFail()->id, 'status' => 'active'])->load('role');
    $adminGudang = User::factory()->create(['role_id' => Role::where('name', 'Admin Gudang')->firstOrFail()->id, 'status' => 'active'])->load('role');
    $petugasGudang = User::factory()->create(['role_id' => Role::where('name', 'Petugas Gudang')->firstOrFail()->id, 'status' => 'active'])->load('role');
    $viewer = User::factory()->create(['role_id' => Role::where('name', 'Viewer')->firstOrFail()->id, 'status' => 'active'])->load('role');

    // Viewer: read detail only
    $this->actingAs($viewer)->get(route('barang-masuk.index'))->assertOk()
        ->assertSee('Detail Transaksi')
        ->assertDontSee('title="Edit Transaksi"', false)
        ->assertDontSee('title="Batalkan Transaksi"', false);
    $this->get(route('barang-masuk.edit', $unused))->assertForbidden();
    $this->delete(route('barang-keluar.destroy', $out), ['cancel_reason' => 'Dilarang'])->assertForbidden();

    // Petugas Gudang: can edit, cannot cancel (delete)
    $this->actingAs($petugasGudang)->get(route('barang-masuk.edit', $unused))->assertOk();
    $this->get(route('barang-keluar.edit', $out))->assertOk();
    $this->get(route('barang-keluar.index'))->assertOk()
        ->assertSee('aria-label="Edit Transaksi"', false)
        ->assertDontSee('title="Batalkan Transaksi"', false);
    $this->delete(route('barang-masuk.destroy', $unused), ['cancel_reason' => 'Tidak diizinkan'])->assertForbidden();

    // Admin Gudang & Super Admin: can edit & cancel
    foreach ([$adminGudang, $superAdmin] as $privileged) {
        $this->actingAs($privileged)->get(route('barang-masuk.index'))->assertOk()
            ->assertSee('title="Edit Transaksi"', false)
            ->assertSee('title="Batalkan Transaksi"', false);
        $this->get(route('barang-keluar.index'))->assertOk()
            ->assertSee('title="Batalkan Transaksi"', false);
    }

    // Notification isolation on rollback vs commit when crossing minimum_stock (5)
    $this->actingAs($this->actor);
    $notifCountBefore = DB::table('notifications')->count();
    $this->putJson(route('barang-keluar.update', $out), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '05-12-2026',
        'jumlah_keluar' => 999, // will fail and rollback
        'edit_reason' => 'Simulasi gagal stok kurang',
    ])->assertUnprocessable();
    expect(DB::table('notifications')->count())->toBe($notifCountBefore);

    // Now valid correction 2 -> 5 triggers stock 3 (<= minimum_stock 5) and emits low_stock alert on commit
    $this->put(route('barang-keluar.update', $out), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '05-12-2026',
        'jumlah_keluar' => 5,
        'edit_reason' => 'Turun di bawah stok minimum',
    ])->assertRedirect(route('barang-keluar.index'));
    expect(DB::table('inventory_stock_episodes')->where('barang_id', 'BRG-001')->where('alert_type', 'low_stock')->whereNull('closed_at')->count())->toBe(1)
        ->and(DB::table('notifications')->where('data', 'like', '%low_stock%')->count())->toBeGreaterThan(0);
});
