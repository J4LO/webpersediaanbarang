<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\InventoryAuditTrail;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryNotificationService;
use App\Services\InventoryStockEpisodes;
use App\Services\InventoryStockService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');

    $this->fullRole = Role::create([
        'name' => 'Super Admin Barang Test',
        'permissions' => Role::fullPermissions(),
    ]);
    $this->actor = User::factory()->create([
        'role_id' => $this->fullRole->id,
        'status' => 'active',
    ]);
    $this->actor->load('role');
    $this->actingAs($this->actor);

    Supplier::query()->whereKey('SUP-001')->update(['name' => 'PT Uji Supplier']);
    Barang::query()->whereKey('BRG-001')->update([
        'name' => 'Timbangan Digital Uji',
        'category' => 'Alat Ukur',
        'unit' => 'Unit',
        'price' => 500000,
        'minimum_stock' => 5,
        'is_active' => true,
    ]);
    Barang::query()->whereKey('BRG-002')->update([
        'name' => 'Timbangan Analitik Uji',
        'category' => 'Alat Laboratorium',
        'unit' => 'Unit',
        'price' => 750000,
        'minimum_stock' => 3,
        'is_active' => true,
    ]);

    $this->service = app(FifoInventoryService::class);
});

test('master barang CRUD, validation, price reference isolation, unit protection, and audit trails work cleanly', function () {
    // 1. Validation rejects negative price, negative minimum stock, and duplicate ID
    $this->from(route('barang.create'))->post(route('barang.store'), [
        'id' => 'BRG-001',
        'name' => '',
        'category' => 'Elektronik',
        'unit' => 'Unit',
        'price' => -100,
        'minimum_stock' => -1,
    ])->assertRedirect(route('barang.create'))
        ->assertSessionHasErrors(['id', 'name', 'price', 'minimum_stock']);

    // 2. Create new active barang
    $this->post(route('barang.store'), [
        'name' => 'Neraca Ohaus Baru',
        'category' => 'Alat Ukur',
        'unit' => 'Pcs',
        'price' => 425000,
        'minimum_stock' => 4,
    ])->assertRedirect(route('barang.index'))->assertSessionHas('success');

    $created = Barang::query()->where('name', 'Neraca Ohaus Baru')->firstOrFail();
    expect($created->is_active)->toBeTrue()
        ->and((int) $created->minimum_stock)->toBe(4)
        ->and((float) $created->price)->toBe(425000.0);

    expect(InventoryAuditTrail::query()
        ->where('transaction_type', 'barang')
        ->where('transaction_code', $created->id)
        ->where('action', 'create_item')
        ->exists())->toBeTrue();

    // 3. Create transaction on BRG-001 so HPP is established at 100.000
    $receipt = $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Uji Supplier',
        'jumlah_barang' => 10,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '100000.00',
    ]);
    $outgoing = $this->service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 4,
        'tanggal_keluar' => '2026-12-02',
    ]);

    // 4. Changing master price (Harga Referensi) must NOT change FIFO HPP or stock valuation
    $this->patch(route('barang.update', 'BRG-001'), [
        'name' => 'Timbangan Digital Uji v2',
        'category' => 'Alat Ukur Presisi',
        'unit' => 'Unit',
        'price' => 999000,
        'minimum_stock' => 8,
        'edit_reason' => 'Penyesuaian harga katalog dan stok minimum',
    ])->assertRedirect(route('barang.index'))->assertSessionHas('success');

    $receipt->refresh();
    $outgoing->refresh();
    $snap = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');

    expect((float) $receipt->harga_beli)->toBe(100000.0)
        ->and((float) $outgoing->hpp)->toBe(100000.0)
        ->and((float) $outgoing->total_hpp)->toBe(400000.0)
        ->and((int) $snap['stock'])->toBe(6)
        ->and((float) $snap['inventory_value'])->toBe(600000.0);

    // 5. Reject changing unit when transaction history exists & reject direct status tampering
    $this->from(route('barang.edit', 'BRG-001'))->patch(route('barang.update', 'BRG-001'), [
        'name' => 'Timbangan Digital Uji v2',
        'category' => 'Alat Ukur Presisi',
        'unit' => 'Box',
        'price' => 999000,
        'minimum_stock' => 8,
    ])->assertRedirect(route('barang.edit', 'BRG-001'))->assertSessionHasErrors('unit');

    $this->from(route('barang.edit', 'BRG-001'))->patch(route('barang.update', 'BRG-001'), [
        'name' => 'Timbangan Digital Uji v2',
        'category' => 'Alat Ukur Presisi',
        'unit' => 'Unit',
        'price' => 999000,
        'minimum_stock' => 8,
        'is_active' => 0,
    ])->assertRedirect(route('barang.edit', 'BRG-001'))->assertSessionHasErrors('status');

    // 6. Updating minimum stock triggers notification & episode evaluation for active item (stock 6 <= new min 8 -> Menipis)
    expect(DB::table('inventory_stock_episodes')
        ->where('barang_id', 'BRG-001')
        ->where('alert_type', 'low_stock')
        ->whereNull('closed_at')
        ->exists())->toBeTrue();

    expect(DB::table('notifications')
        ->where('data', 'like', '%Timbangan Digital Uji v2%')
        ->where('data', 'like', '%low_stock%')
        ->exists())->toBeTrue();
});

test('hard delete enforces zero history, zero stock, retains audit trail after deletion, and preserves DB FK restrictions', function () {
    // Clean item with zero transactions can be permanently deleted
    $clean = Barang::query()->create([
        'id' => 'BRG-990',
        'name' => 'Item Bersih Siap Hapus',
        'category' => 'Lainnya',
        'unit' => 'Pcs',
        'price' => 15000,
        'minimum_stock' => 2,
        'is_active' => true,
    ]);

    $this->delete(route('barang.destroy', $clean->id))
        ->assertRedirect(route('barang.index'))
        ->assertSessionHas('success', 'Barang berhasil dihapus.');

    expect(Barang::query()->find('BRG-990'))->toBeNull()
        ->and(InventoryAuditTrail::query()
            ->where('transaction_type', 'barang')
            ->where('transaction_code', 'BRG-990')
            ->where('action', 'delete_item')
            ->exists())->toBeTrue();

    // Item with cancelled receipt STILL cannot be deleted
    $withCancelledReceipt = Barang::query()->create([
        'id' => 'BRG-991',
        'name' => 'Item Pernah Masuk Batal',
        'category' => 'Alat',
        'unit' => 'Unit',
        'price' => 50000,
        'minimum_stock' => 1,
        'is_active' => true,
    ]);

    $receipt = $this->service->receive([
        'barang_id' => 'BRG-991',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Uji Supplier',
        'jumlah_barang' => 3,
        'tanggal_masuk' => '2026-12-03',
        'hpp' => '50000.00',
    ]);
    $this->service->cancelIncoming($receipt, 'Salah input penerimaan', $this->actor->id);

    $this->delete(route('barang.destroy', 'BRG-991'))
        ->assertRedirect(route('barang.index'))
        ->assertSessionHas('warning', 'Barang tidak dapat dihapus karena sudah memiliki riwayat transaksi.');

    expect(Barang::query()->find('BRG-991'))->not->toBeNull();

    // JSON endpoint rejects hard delete with 422
    $this->deleteJson(route('barang.destroy', 'BRG-991'))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Barang tidak dapat dihapus karena sudah memiliki riwayat transaksi.');

    // Verify DB FK RESTRICT prevents raw deletion
    DB::statement('PRAGMA foreign_keys = ON');
    expect(fn () => DB::table('barangs')->where('id', 'BRG-991')->delete())
        ->toThrow(QueryException::class);
});

test('deactivate/reactivate guards stock=0, hides inactive items safely, blocks new FIFO posts, and auto-reactivates on reversal', function () {
    // Stock > 0 blocks deactivation
    $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Uji Supplier',
        'jumlah_barang' => 2,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '100000.00',
    ]);

    $this->patch(route('barang.deactivate', 'BRG-001'), [
        'deactivation_reason' => 'Ingin nonaktifkan padahal ada stok',
    ])->assertRedirect(route('barang.index'))
        ->assertSessionHas('warning', 'Barang tidak dapat dinonaktifkan karena masih memiliki stok sebanyak 2 unit.');

    expect(Barang::query()->findOrFail('BRG-001')->is_active)->toBeTrue();

    // Issue all 2 units so stock becomes 0
    $outgoing = $this->service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2,
        'tanggal_keluar' => '2026-12-02',
    ]);

    // Deactivate succeeds when stock = 0
    $this->patch(route('barang.deactivate', 'BRG-001'), [
        'deactivation_reason' => 'Discontinue oleh supplier',
    ])->assertRedirect(route('barang.index'))->assertSessionHas('success');

    $item = Barang::query()->findOrFail('BRG-001');
    expect($item->is_active)->toBeFalse()
        ->and($item->deactivation_reason)->toBe('Discontinue oleh supplier')
        ->and((int) $item->deactivated_by)->toBe($this->actor->id);

    // Repeated deactivation rejected
    $this->patch(route('barang.deactivate', 'BRG-001'), [
        'deactivation_reason' => 'Coba ulang',
    ])->assertRedirect(route('barang.index'))
        ->assertSessionHas('warning', 'Barang sudah berstatus nonaktif.');

    // Inactive item hidden from Data Persediaan default listing, but still searchable
    $this->get(route('persediaan.index'))->assertOk()->assertDontSee('BRG-001');
    $this->get(route('persediaan.index', ['q' => 'BRG-001']))->assertOk()->assertSee('BRG-001');

    // Inactive item still visible for historical edit on BRG-001 outgoing
    $this->get(route('barang-keluar.edit', $outgoing))->assertOk()->assertSee('Nonaktif');

    // Inactive item hidden from new transaction create dropdowns and blocked in backend
    $this->get(route('barang-masuk.create'))->assertOk()->assertDontSee('value="BRG-001"', false);
    $this->get(route('barang-keluar.create'))->assertOk()->assertDontSee('value="BRG-001"', false);

    expect(fn () => $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Uji Supplier',
        'jumlah_barang' => 1,
        'tanggal_masuk' => '2026-12-03',
        'hpp' => '100000.00',
    ]))->toThrow(ValidationException::class);

    expect(fn () => $this->service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 1,
        'tanggal_keluar' => '2026-12-03',
    ]))->toThrow(ValidationException::class);

    // Editing inactive item metadata preserves historical state and doesn't auto-create notifications
    $notifCountBefore = DB::table('notifications')->count();
    $this->patch(route('barang.update', 'BRG-001'), [
        'name' => 'Timbangan Digital Arsip',
        'category' => 'Alat Ukur',
        'unit' => 'Unit',
        'price' => 520000,
        'minimum_stock' => 50,
    ])->assertRedirect(route('barang.index'))->assertSessionHas('success');
    app(InventoryNotificationService::class)->checkStock(Barang::query()->findOrFail('BRG-001'));
    expect(DB::table('notifications')->count())->toBe($notifCountBefore);

    // Cancelling old outgoing on INACTIVE item restores stock (+2) and auto-reactivates item atomically
    $this->delete(route('barang-keluar.destroy', $outgoing), [
        'cancel_reason' => 'Retur pembatalan barang keluar historis',
    ])->assertRedirect(route('barang-keluar.index'))
        ->assertSessionHas('success')
        ->assertSessionHas('info');

    $item->refresh();
    $restoredSnap = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($item->is_active)->toBeTrue()
        ->and((int) $restoredSnap['stock'])->toBe(2)
        ->and(InventoryAuditTrail::query()
            ->where('transaction_type', 'barang')
            ->where('transaction_code', 'BRG-001')
            ->where('action', 'auto_reactivate_item')
            ->exists())->toBeTrue();

    // Verify correctOutgoing reducing outgoing qty on an inactive item ALSO auto-reactivates atomically
    $secondOutgoing = $this->service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2,
        'tanggal_keluar' => '2026-12-04',
    ]);
    $this->patch(route('barang.deactivate', 'BRG-001'), [
        'deactivation_reason' => 'Uji koreksi reversal auto-reactivate',
    ])->assertRedirect(route('barang.index'))->assertSessionHas('success');

    $this->service->correctOutgoing($secondOutgoing, [
        'barang_id' => 'BRG-001',
        'jumlah_keluar' => 1,
        'tanggal_keluar' => '04-12-2026',
        'edit_reason' => 'Koreksi jumlah keluar dari 2 menjadi 1 unit',
    ], $this->actor->id);

    $item->refresh();
    $afterCorrectionSnap = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($item->is_active)->toBeTrue()
        ->and((int) $afterCorrectionSnap['stock'])->toBe(1);

    // Repeated activation on already active item returns warning
    $this->patch(route('barang.activate', 'BRG-001'), [
        'reactivation_reason' => 'Coba aktifkan lagi',
    ])->assertRedirect(route('barang.index'))
        ->assertSessionHas('warning', 'Barang sudah berstatus aktif.');
});

test('UI columns, status badges, filters, search, PDF export, and multi-role permissions work consistently', function () {
    $inactiveItem = Barang::query()->create([
        'id' => 'BRG-950',
        'name' => 'Alat Nonaktif Filter Uji',
        'category' => 'Khusus Filter',
        'unit' => 'Unit',
        'price' => 111000,
        'minimum_stock' => 3,
        'is_active' => false,
        'deactivated_at' => now(),
        'deactivated_by' => $this->actor->id,
        'deactivation_reason' => 'Arsip pengujian',
    ]);

    // Attach transaction to BRG-001 so its delete button becomes disabled with exact tooltip
    $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Uji Supplier',
        'jumlah_barang' => 1,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '100000.00',
    ]);

    // Index structure, badges, disabled tooltips (check page 1 active & page 2 inactive badges)
    $this->get(route('barang.index'))
        ->assertOk()
        ->assertSeeInOrder(['No', 'Nama Barang', 'ID Barang', 'Kategori Barang', 'Satuan', 'Harga Referensi', 'Stok Minimum', 'Status', 'Aksi'])
        ->assertSee('bg-[#DCFCE7] text-[#166534]', false)
        ->assertSee('Barang tidak dapat dihapus karena sudah memiliki riwayat transaksi.');

    $this->get(route('barang.index', ['status' => 'inactive']))
        ->assertOk()
        ->assertSee('bg-[#F1F5F9] text-[#64748B]', false)
        ->assertSee('Alat Nonaktif Filter Uji');

    // Combined status + category + search filter
    $this->get(route('barang.index', ['status' => 'inactive', 'category' => 'Khusus Filter', 'q' => 'BRG-950']))
        ->assertOk()
        ->assertSee('Alat Nonaktif Filter Uji')
        ->assertDontSee('Timbangan Digital Uji');

    // Pagination preserves status & search filter
    foreach (range(1, 12) as $idx) {
        Barang::query()->create([
            'id' => 'BRG-9'.str_pad((string) ($idx + 60), 2, '0', STR_PAD_LEFT),
            'name' => 'Barang Paginasi Uji '.$idx,
            'category' => 'Khusus Filter',
            'unit' => 'Pcs',
            'price' => 10000,
            'minimum_stock' => 2,
            'is_active' => false,
        ]);
    }
    $this->get(route('barang.index', ['status' => 'inactive', 'category' => 'Khusus Filter', 'page' => 2]))
        ->assertOk()
        ->assertSee('status=inactive')
        ->assertSee('Khusus');

    // Filtered PDF export produces valid PDF
    $pdf = $this->get(route('barang.export', ['status' => 'inactive', 'category' => 'Khusus Filter']))
        ->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('pdf');

    // Viewer role cannot mutate or delete/deactivate/activate
    $viewerRole = Role::create([
        'name' => 'Viewer Data Barang',
        'permissions' => [
            'data_barang' => ['read' => true, 'create' => false, 'update' => false, 'delete' => false],
        ],
    ]);
    $viewer = User::factory()->create(['role_id' => $viewerRole->id, 'status' => 'active']);
    $viewer->load('role');

    $this->actingAs($viewer)->get(route('barang.index'))
        ->assertOk()
        ->assertDontSee('Tambah Barang')
        ->assertSee('Lihat Detail');

    $this->actingAs($viewer)->get(route('barang.create'))->assertForbidden();
    $this->actingAs($viewer)->post(route('barang.store'), [
        'name' => 'Ilegal', 'category' => 'X', 'unit' => 'Pcs', 'price' => 1000, 'minimum_stock' => 1,
    ])->assertForbidden();
    $this->actingAs($viewer)->patch(route('barang.deactivate', $inactiveItem->id), [
        'deactivation_reason' => 'Ilegal',
    ])->assertForbidden();
    $this->actingAs($viewer)->patch(route('barang.activate', $inactiveItem->id), [
        'reactivation_reason' => 'Ilegal',
    ])->assertForbidden();
    $this->actingAs($viewer)->delete(route('barang.destroy', $inactiveItem->id))->assertForbidden();

    // Update-only role can deactivate/activate but cannot hard delete
    $editorRole = Role::create([
        'name' => 'Editor Tanpa Hapus',
        'permissions' => [
            'data_barang' => ['read' => true, 'create' => true, 'update' => true, 'delete' => false],
        ],
    ]);
    $editor = User::factory()->create(['role_id' => $editorRole->id, 'status' => 'active']);
    $editor->load('role');

    $this->actingAs($editor)->delete(route('barang.destroy', $inactiveItem->id))->assertForbidden();
    $this->actingAs($editor)->patch(route('barang.activate', $inactiveItem->id), [
        'reactivation_reason' => 'Diaktifkan kembali oleh editor resmi',
    ])->assertRedirect(route('barang.index'))->assertSessionHas('success');

    // Guest access redirects to login
    auth()->logout();
    $this->get(route('barang.index'))->assertRedirect(route('login'));
});

test('built-in roles, report history, empty filters, and atomic transaction rollback maintain strict integrity', function () {
    // 1. Seeded Admin Gudang and Petugas Gudang have read-only access to Data Barang
    foreach (['Admin Gudang', 'Petugas Gudang'] as $roleName) {
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $user->load('role');

        $this->actingAs($user)->get(route('barang.index'))
            ->assertOk()
            ->assertSee('Lihat Detail')
            ->assertDontSee('Tambah Barang');

        $this->actingAs($user)->get(route('barang.export'))->assertOk();
        $this->actingAs($user)->get(route('barang.create'))->assertForbidden();
        $this->actingAs($user)->get(route('barang.edit', 'BRG-001'))->assertForbidden();
        $this->actingAs($user)->patch(route('barang.deactivate', 'BRG-001'), [
            'deactivation_reason' => 'Unauthorized',
        ])->assertForbidden();
        $this->actingAs($user)->delete(route('barang.destroy', 'BRG-001'))->assertForbidden();
    }

    // 2. Reports still preserve transaction history for deactivated items and laporan.stock has no status columns
    $this->actingAs($this->actor);
    $receipt = $this->service->receive([
        'barang_id' => 'BRG-002',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Uji Supplier',
        'jumlah_barang' => 4,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '150000.00',
    ]);
    $issue = $this->service->issue([
        'barang_id' => 'BRG-002',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 4,
        'tanggal_keluar' => '2026-12-02',
    ]);
    $this->patch(route('barang.deactivate', 'BRG-002'), [
        'deactivation_reason' => 'Stok habis dan selesai diarsipkan',
    ])->assertRedirect(route('barang.index'))->assertSessionHas('success');

    $this->get(route('laporan.barang-masuk.index'))->assertOk()->assertSee($receipt->displayCode())->assertSee('Timbangan Analitik Uji');
    $this->get(route('laporan.barang-keluar.index'))->assertOk()->assertSee($issue->displayCode())->assertSee('Rp150.000');
    $this->get(route('laporan.stock.index'))->assertOk()
        ->assertDontSee('Status Stok')
        ->assertDontSee('>Status<', false);

    // 3. Empty filter search displays helpful empty state message
    $this->get(route('barang.index', ['q' => 'TIDAK-ADA-ITEM-99999']))
        ->assertOk()
        ->assertSee('Tidak ada data barang yang sesuai dengan filter atau pencarian.');

    // 4. Atomic rollback on deactivation failure: open stock episode + is_active stay intact if audit fails
    Barang::query()->whereKey('BRG-003')->update(['is_active' => true, 'minimum_stock' => 5]);
    DB::table('inventory_stock_episodes')->insert([
        'barang_id' => 'BRG-003',
        'alert_type' => 'out_of_stock',
        'opening_quantity' => 0,
        'opened_at' => now(),
    ]);

    InventoryAuditTrail::creating(function (): bool {
        throw new RuntimeException('Simulasi kegagalan audit penonaktifan');
    });

    try {
        try {
            $this->withoutExceptionHandling()->patch(route('barang.deactivate', 'BRG-003'), [
                'deactivation_reason' => 'Uji rollback penonaktifan',
            ]);
            test()->fail('Expected RuntimeException during audit insert.');
        } catch (RuntimeException $e) {
            expect($e->getMessage())->toBe('Simulasi kegagalan audit penonaktifan');
        }
    } finally {
        InventoryAuditTrail::flushEventListeners();
    }

    expect(Barang::query()->findOrFail('BRG-003')->is_active)->toBeTrue()
        ->and(DB::table('inventory_stock_episodes')
            ->where('barang_id', 'BRG-003')
            ->whereNull('closed_at')
            ->exists())->toBeTrue();
});

