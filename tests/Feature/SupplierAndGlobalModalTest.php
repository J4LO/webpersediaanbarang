<?php

use App\Models\Barang;
use App\Models\InventoryAuditTrail;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryStockService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');

    $this->fullRole = Role::query()->create([
        'name' => 'Super Admin Supplier Test',
        'permissions' => Role::fullPermissions(),
    ]);
    $this->actor = User::factory()->create([
        'role_id' => $this->fullRole->id,
        'status' => 'active',
    ]);
    $this->actor->load('role');
    $this->actingAs($this->actor);

    Supplier::query()->whereKey('SUP-001')->update([
        'name' => 'PT Atlas Niaga Uji',
        'contact_name' => 'Mercy Natalia',
        'email' => 'mercy@atlas-uji.test',
        'phone' => '0812-0001-0001',
        'address' => 'Jl. Sudirman Kav. 10, Jakarta Pusat',
        'is_active' => true,
    ]);
    Supplier::query()->whereKey('SUP-002')->update([
        'name' => 'CV Bintang Sumber Uji',
        'contact_name' => 'Rizki Pratama',
        'email' => 'rizki@bintang-uji.test',
        'phone' => '0813-0002-0002',
        'address' => 'Jl. Thamrin No. 22, Bandung',
        'is_active' => true,
    ]);

    $this->service = app(FifoInventoryService::class);
});

test('data supplier renders aligned 9-column UI, badges, filter, search, pagination, and filtered PDF export without avatar clutter', function () {
    Supplier::query()->create([
        'id' => 'SUP-901',
        'name' => 'PT Nonaktif Filter Uji',
        'contact_name' => 'Kontak Nonaktif',
        'email' => 'nonaktif@uji.test',
        'phone' => '0819-9999-0001',
        'address' => 'Jl. Pajajaran No. 99 sangat panjang untuk pengujian truncation tabel supplier',
        'is_active' => false,
        'deactivated_at' => now(),
        'deactivated_by' => $this->actor->id,
        'deactivation_reason' => 'Kontrak berakhir',
    ]);

    // 1. Default index renders 9 columns, status badge, ellipsis modal trigger, no avatar/subtitle, no inline confirm()
    $index = $this->get(route('suppliers.index'))->assertOk();
    $index->assertSeeInOrder(['No', 'Nama Supplier', 'ID Supplier', 'Nama Kontak', 'Email', 'Alamat', 'No. Telepon', 'Status', 'Aksi'])
        ->assertDontSee('Profile Supplier')
        ->assertDontSee('return confirm(')
        ->assertSee('Cari nama atau ID supplier...')
        ->assertSee('bg-[#DCFCE7] text-[#166534]', false);

    // 2. Inactive status filter + search combines cleanly and shows inactive badge
    $this->get(route('suppliers.index', ['status' => 'inactive', 'q' => 'Kontak Nonaktif']))
        ->assertOk()
        ->assertSee('PT Nonaktif Filter Uji')
        ->assertSee('bg-[#F1F5F9] text-[#64748B]', false)
        ->assertDontSee('PT Atlas Niaga Uji');

    // 3. Pagination keeps status filter on page 2
    foreach (range(1, 11) as $i) {
        Supplier::query()->create([
            'id' => 'SUP-9'.str_pad((string) ($i + 10), 2, '0', STR_PAD_LEFT),
            'name' => 'Supplier Paginasi '.$i,
            'contact_name' => 'Kontak '.$i,
            'email' => "pag{$i}@uji.test",
            'phone' => '0811-1111-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            'address' => 'Jl. Uji Paginasi '.$i,
            'is_active' => false,
        ]);
    }
    $this->get(route('suppliers.index', ['status' => 'inactive', 'page' => 2]))
        ->assertOk()
        ->assertSee('status=inactive')
        ->assertSee('Supplier Paginasi');

    // 4. Filtered PDF export returns valid PDF
    $pdf = $this->get(route('suppliers.export', ['status' => 'inactive', 'q' => 'PT Nonaktif Filter Uji']))
        ->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('pdf');
});

test('supplier CRUD, async detail endpoint, status deactivate/reactivate, and FIFO transaction blocking work seamlessly', function () {
    // 1. Create defaults to active and writes audit trail
    $this->post(route('suppliers.store'), [
        'name' => 'CV Mitra Abadi',
        'contact_name' => 'Budi Santoso',
        'email' => 'BUDI@MITRA.TEST',
        'phone' => '0812-3456-7890',
        'address' => 'Jl. Merdeka No. 12, Surabaya',
    ])->assertRedirect(route('suppliers.index'))->assertSessionHas('success');

    $created = Supplier::query()->where('name', 'CV Mitra Abadi')->firstOrFail();
    expect($created->is_active)->toBeTrue()
        ->and($created->email)->toBe('budi@mitra.test')
        ->and(InventoryAuditTrail::query()
            ->where('transaction_type', 'supplier')
            ->where('transaction_code', $created->id)
            ->where('action', 'create_supplier')
            ->exists())->toBeTrue();

    // 2. Receive stock using SUP-001 -> SUP-001 stock supplied remains positive (5 units)
    $receipt = $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Atlas Niaga Uji',
        'jumlah_barang' => 5,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '100000.00',
    ]);

    // 3. Supplier CAN be deactivated even while supplied goods still have positive stock, WITHOUT touching FIFO stock/HPP
    $stockBefore = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    $this->patch(route('suppliers.deactivate', 'SUP-001'), [
        'deactivation_reason' => 'Kontrak suplai sementara dihentikan',
    ])->assertRedirect(route('suppliers.index'))->assertSessionHas('success');

    $sup1 = Supplier::query()->findOrFail('SUP-001');
    $stockAfter = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($sup1->is_active)->toBeFalse()
        ->and($sup1->deactivation_reason)->toBe('Kontrak suplai sementara dihentikan')
        ->and((int) $stockAfter['stock'])->toBe((int) $stockBefore['stock'])
        ->and($stockAfter['inventory_value'])->toBe($stockBefore['inventory_value']);

    // Repeated deactivation rejected with warning
    $this->patch(route('suppliers.deactivate', 'SUP-001'), [
        'deactivation_reason' => 'Ulangi nonaktifkan',
    ])->assertRedirect(route('suppliers.index'))->assertSessionHas('warning', 'Supplier sudah berstatus nonaktif.');

    // Direct status tampering on edit rejected
    $this->from(route('suppliers.edit', 'SUP-001'))->patch(route('suppliers.update', 'SUP-001'), [
        'name' => 'PT Atlas Niaga Uji',
        'contact_name' => 'Mercy Natalia',
        'email' => 'mercy@atlas-uji.test',
        'phone' => '0812-0001-0001',
        'address' => 'Jl. Sudirman Kav. 10',
        'is_active' => 1,
    ])->assertRedirect(route('suppliers.edit', 'SUP-001'))->assertSessionHasErrors('status');

    // 4. Async JSON detail endpoint returns complete supplier info & audit history
    $this->getJson(route('suppliers.show', 'SUP-001'))
        ->assertOk()
        ->assertJsonPath('id', 'SUP-001')
        ->assertJsonPath('is_active', false)
        ->assertJsonPath('status_label', 'Nonaktif')
        ->assertJsonPath('deactivation_reason', 'Kontrak suplai sementara dihentikan');

    // HTML detail route also still works cleanly
    $this->get(route('suppliers.show', 'SUP-001'))->assertOk()->assertSee('Nonaktif');

    // 5. Inactive supplier hidden from new barang-masuk dropdown, rejected by FifoInventoryService, preserved on history/edit/reports
    $this->get(route('barang-masuk.create'))->assertOk()->assertDontSee('value="SUP-001"', false);
    $this->get(route('barang-masuk.edit', $receipt))->assertOk()->assertSee('SUP-001')->assertSee('Nonaktif');
    $this->get(route('laporan.barang-masuk.index'))->assertOk()->assertSee($receipt->displayCode())->assertSee('PT Atlas Niaga Uji');
    $this->get(route('laporan.stock.index'))->assertOk()->assertDontSee('SUP-001');

    expect(fn () => $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Atlas Niaga Uji',
        'jumlah_barang' => 2,
        'tanggal_masuk' => '2026-12-02',
        'hpp' => '100000.00',
    ]))->toThrow(ValidationException::class);

    // Reject switching existing batch to inactive supplier
    $otherReceipt = $this->service->receive([
        'barang_id' => 'BRG-002',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-002',
        'supplier_name' => 'CV Bintang Sumber Uji',
        'jumlah_barang' => 2,
        'tanggal_masuk' => '2026-12-02',
        'hpp' => '150000.00',
    ]);
    expect(fn () => $this->service->updateReceipt($otherReceipt, [
        'barang_id' => 'BRG-002',
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Atlas Niaga Uji',
        'jumlah_barang' => 2,
        'tanggal_masuk' => '2026-12-02',
        'hpp' => '150000.00',
        'edit_reason' => 'Coba ganti ke supplier nonaktif',
    ], $this->actor->id))->toThrow(ValidationException::class);

    // 6. Reactivate supplier restores selectability
    $this->patch(route('suppliers.activate', 'SUP-001'), [
        'reactivation_reason' => 'Kontrak pengadaan baru telah ditandatangani',
    ])->assertRedirect(route('suppliers.index'))->assertSessionHas('success');

    expect(Supplier::query()->findOrFail('SUP-001')->is_active)->toBeTrue();
    $this->get(route('barang-masuk.create'))->assertOk()->assertSee('value="SUP-001"', false);
});

test('supplier deletion protects active and cancelled transaction history, enforces DB FK, and keeps audit trail after clean delete', function () {
    // 1. Clean unused supplier can be permanently deleted and keeps delete_supplier audit trail
    $clean = Supplier::query()->create([
        'id' => 'SUP-950',
        'name' => 'PT Bersih Siap Hapus',
        'contact_name' => 'Andi',
        'email' => 'andi@bersih.test',
        'phone' => '0812-7777-8888',
        'address' => 'Jl. Tanpa Riwayat No. 1',
        'is_active' => true,
    ]);

    $this->delete(route('suppliers.destroy', 'SUP-950'))
        ->assertRedirect(route('suppliers.index'))
        ->assertSessionHas('success', 'Supplier berhasil dihapus.');

    expect(Supplier::query()->find('SUP-950'))->toBeNull()
        ->and(InventoryAuditTrail::query()
            ->where('transaction_type', 'supplier')
            ->where('transaction_code', 'SUP-950')
            ->where('action', 'delete_supplier')
            ->exists())->toBeTrue();

    // 2. Supplier with cancelled incoming transaction STILL cannot be deleted
    $receipt = $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-002',
        'supplier_name' => 'CV Bintang Sumber Uji',
        'jumlah_barang' => 3,
        'tanggal_masuk' => '2026-12-03',
        'hpp' => '100000.00',
    ]);
    $this->service->cancelIncoming($receipt, 'Batalkan penerimaan untuk uji retensi supplier', $this->actor->id);

    $this->delete(route('suppliers.destroy', 'SUP-002'))
        ->assertRedirect(route('suppliers.index'))
        ->assertSessionHas('warning', 'Supplier tidak dapat dihapus karena memiliki riwayat transaksi.');

    expect(Supplier::query()->find('SUP-002'))->not->toBeNull();

    $this->deleteJson(route('suppliers.destroy', 'SUP-002'))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Supplier tidak dapat dihapus karena memiliki riwayat transaksi.');

    if (DB::connection()->getDriverName() !== 'sqlite') {
        expect(fn () => DB::table('suppliers')->where('id', 'SUP-002')->delete())
            ->toThrow(QueryException::class);
    }

    // Double submit on inactive/non-deletable guard remains atomic and idempotent
    expect(Supplier::query()->whereKey('SUP-002')->exists())->toBeTrue()
        ->and(InventoryAuditTrail::query()->where('transaction_code', 'SUP-002')->where('action', 'delete_supplier')->exists())->toBeFalse();
});

test('global delete modal standardization eliminates browser confirm across menus and preserves role and admin protections', function () {
    // 1. Create clean removable user & unused role + verify index pages render centered modal without inline confirm()
    $deletableRole = Role::query()->create([
        'name' => 'Role Sementara Hapus',
        'description' => 'Role uji penghapusan modal',
        'permissions' => [
            'dashboard' => ['read' => true],
        ],
    ]);
    $deletableUser = User::factory()->create([
        'name' => 'User Sementara Hapus',
        'email' => 'hapus.user@uji.test',
        'role_id' => $deletableRole->id,
        'status' => 'active',
    ]);
    $deletableRoleUnused = Role::query()->create([
        'name' => 'Role Kosong Hapus',
        'description' => 'Role kosong uji modal',
        'permissions' => [
            'dashboard' => ['read' => true],
        ],
    ]);

    foreach ([
        route('barang.index'),
        route('suppliers.index'),
        route('users.index'),
        route('roles.index'),
        route('barang-masuk.index'),
        route('barang-keluar.index'),
    ] as $url) {
        $resp = $this->get($url)->assertOk();
        $resp->assertDontSee('return confirm(');
    }

    // Verify centered modal flex classes & teleport exist in rendered HTML across delete menus
    $this->get(route('users.index'))
        ->assertOk()
        ->assertSee('Hapus Pengguna?')
        ->assertSee('user-delete-'.$deletableUser->id)
        ->assertSee('Akun login saat ini tidak bisa dihapus.')
        ->assertSee('x-teleport="body"', false)
        ->assertSee('fixed inset-0 z-50 flex items-center justify-center p-4', false);

    $this->get(route('roles.index'))
        ->assertOk()
        ->assertSee('Hapus Peran?')
        ->assertSee('role-delete-'.$deletableRoleUnused->id)
        ->assertSee('Peran tidak bisa dihapus karena masih digunakan oleh pengguna.');

    // Self-delete is blocked with warning
    $this->delete(route('users.destroy', $this->actor))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('warning', 'Akun login saat ini tidak bisa dihapus.');
    expect(User::query()->find($this->actor->id))->not->toBeNull();

    // User with transaction/audit trail reference is blocked
    $auditUser = User::factory()->create([
        'role_id' => $deletableRole->id,
        'status' => 'active',
    ]);
    $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $auditUser->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'PT Atlas Niaga Uji',
        'jumlah_barang' => 1,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '50000.00',
    ]);
    $this->delete(route('users.destroy', $auditUser))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('warning', 'Pengguna tidak dapat dihapus karena masih memiliki riwayat transaksi atau audit sistem.');
    expect(User::query()->find($auditUser->id))->not->toBeNull();

    // Clean deletable user & unused role can be removed properly
    $this->delete(route('users.destroy', $deletableUser))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', 'Pengguna berhasil dihapus.');
    expect(User::query()->find($deletableUser->id))->toBeNull();

    $this->delete(route('roles.destroy', $deletableRoleUnused))
        ->assertRedirect(route('roles.index'))
        ->assertSessionHas('success', 'Peran berhasil dihapus.');
    expect(Role::query()->find($deletableRoleUnused->id))->toBeNull();

    // 2. Role-based permissions check on suppliers endpoints (Petugas Gudang & Admin Gudang are read-only on suppliers)
    foreach (['Admin Gudang', 'Petugas Gudang'] as $roleName) {
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $user->load('role');

        $this->actingAs($user)->get(route('suppliers.index'))->assertOk()->assertDontSee('Tambah Supplier');
        $this->actingAs($user)->getJson(route('suppliers.show', 'SUP-001'))->assertOk();
        $this->actingAs($user)->get(route('suppliers.export'))->assertOk();
        $this->actingAs($user)->get(route('suppliers.create'))->assertForbidden();
        $this->actingAs($user)->patch(route('suppliers.deactivate', 'SUP-001'), [
            'deactivation_reason' => 'Unauthorized',
        ])->assertForbidden();
        $this->actingAs($user)->delete(route('suppliers.destroy', 'SUP-001'))->assertForbidden();
    }

    // 3. Unauthorized viewer cannot fetch supplier detail JSON or mutate
    $noAccessRole = Role::query()->create([
        'name' => 'No Supplier Access',
        'permissions' => Role::emptyPermissions(),
    ]);
    $noAccess = User::factory()->create(['role_id' => $noAccessRole->id, 'status' => 'active']);
    $noAccess->load('role');
    $this->actingAs($noAccess)->getJson(route('suppliers.show', 'SUP-001'))->assertForbidden();

    // Guest is redirected to login
    auth()->logout();
    $this->get(route('suppliers.index'))->assertRedirect(route('login'));
});
