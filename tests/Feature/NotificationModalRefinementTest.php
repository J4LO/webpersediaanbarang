<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\User;
use App\Notifications\InventoryNotification;
use App\Services\FifoInventoryService;
use App\Support\InventoryDisplay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->fullRole = Role::create([
        'name' => 'Notif Modal Admin',
        'permissions' => Role::fullPermissions(),
    ]);
    $this->admin = User::factory()->create([
        'name' => 'Admin Modal Notifikasi',
        'role_id' => $this->fullRole->id,
        'status' => 'active',
    ]);
    $this->actingAs($this->admin);
    $this->service = app(FifoInventoryService::class);
});

test('unit formatter normalizes item units consistently without altering master data', function () {
    expect(InventoryDisplay::unitLabel('Kilogram'))->toBe('kg')
        ->and(InventoryDisplay::unitLabel('Kg'))->toBe('kg')
        ->and(InventoryDisplay::unitLabel('Unit'))->toBe('unit')
        ->and(InventoryDisplay::unitLabel('Pcs'))->toBe('pcs')
        ->and(InventoryDisplay::unitLabel('Liter'))->toBe('liter')
        ->and(InventoryDisplay::quantity(0, 'Kilogram'))->toBe('0 kg')
        ->and(InventoryDisplay::quantity(5, 'Kilogram'))->toBe('5 kg')
        ->and(InventoryDisplay::quantity(10, 'Unit'))->toBe('10 unit')
        ->and(InventoryDisplay::quantity(20, 'Pcs'))->toBe('20 pcs')
        ->and(InventoryDisplay::quantity(15, 'Liter'))->toBe('15 liter')
        ->and(InventoryDisplay::normalizeQuantityUnitsInText('Stok aktual saat ini 0 unit.', 'Kilogram'))->toBe('Stok aktual saat ini 0 kg.');
});

test('out of stock and low stock popups synchronize live conditions units and safe recovery advice without modifying history', function () {
    $itemKg = Barang::create([
        'id' => 'BRG-813',
        'name' => 'Timbangan Kilo',
        'category' => 'Timbangan',
        'unit' => 'Kilogram',
        'price' => 250000,
        'minimum_stock' => 5,
        'is_active' => true,
    ]);
    $itemLiter = Barang::create([
        'id' => 'BRG-814',
        'name' => 'Cairan Kalibrasi Presisi Sangat Panjang Sekali Untuk Menguji Wrapping UI',
        'category' => 'Chemical',
        'unit' => 'Liter',
        'price' => 95000,
        'minimum_stock' => 5,
        'is_active' => true,
    ]);

    $this->service->receive([
        'barang_id' => $itemKg->id,
        'pengguna_id' => $this->admin->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 6,
        'tanggal_masuk' => '2026-12-10',
        'hpp' => '150000.00',
    ]);
    $this->service->issue([
        'barang_id' => $itemKg->id,
        'pengguna_id' => $this->admin->id,
        'jumlah_keluar' => 6,
        'tanggal_keluar' => '2026-12-12',
    ]);

    $this->service->receive([
        'barang_id' => $itemLiter->id,
        'pengguna_id' => $this->admin->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 8,
        'tanggal_masuk' => '2026-12-10',
        'hpp' => '75000.00',
    ]);
    $this->service->issue([
        'barang_id' => $itemLiter->id,
        'pengguna_id' => $this->admin->id,
        'jumlah_keluar' => 5,
        'tanggal_keluar' => '2026-12-12',
    ]);

    // DB master units must never be altered automatically
    expect($itemKg->fresh()->unit)->toBe('Kilogram')
        ->and($itemLiter->fresh()->unit)->toBe('Liter');

    $emptyNotif = $this->admin->notifications()->where('data->type', 'out_of_stock')->where('data->barang_id', $itemKg->id)->firstOrFail();
    $lowNotif = $this->admin->notifications()->where('data->type', 'low_stock')->where('data->barang_id', $itemLiter->id)->firstOrFail();

    // New generated notifications already use consistent unit ('kg', 'liter') in summary/feed
    expect($emptyNotif->data['message'])->toContain('0 kg')
        ->and($lowNotif->data['message'])->toContain('3 liter')->toContain('5 liter');

    // Feed and modal detail match expected values while keeping unread count synced when opened
    $beforeDb = [
        BarangMasuk::orderBy('id')->get()->toJson(),
        BarangKeluar::orderBy('id')->get()->toJson(),
        DB::table('barang_keluar_alokasis')->orderBy('id')->get()->toJson(),
    ];

    $emptyRes = $this->postJson(route('notifications.read', $emptyNotif->id))->assertOk()->json();
    expect($emptyRes['unread'])->toBe(1)
        ->and($emptyRes['notification']['title'])->toBe('Persediaan Habis')
        ->and($emptyRes['notification']['action_url'])->toBe(route('persediaan.index', ['q' => $itemKg->id]))
        ->and($emptyRes['notification']['action_label'])->toBe('Lihat Persediaan')
        ->and($emptyRes['notification']['detail']['stock_label'])->toBe('0 kg')
        ->and($emptyRes['notification']['detail']['minimum_stock_label'])->toBe('5 kg')
        ->and($emptyRes['notification']['detail']['stock_condition'])->toBe('empty')
        ->and($emptyRes['notification']['detail']['stock_condition_label'])->toBe('Habis')
        ->and($emptyRes['notification']['detail']['advice_text'])->toBe('Segera lakukan penambahan stok agar barang kembali tersedia.');

    $lowRes = $this->postJson(route('notifications.read', $lowNotif->id))->assertOk()->json();
    expect($lowRes['unread'])->toBe(0)
        ->and($lowRes['notification']['detail']['stock_label'])->toBe('3 liter')
        ->and($lowRes['notification']['detail']['minimum_stock_label'])->toBe('5 liter')
        ->and($lowRes['notification']['detail']['stock_condition'])->toBe('low')
        ->and($lowRes['notification']['detail']['stock_condition_label'])->toBe('Menipis')
        ->and($lowRes['notification']['detail']['advice_text'])->toBe('Stok telah mencapai batas minimum. Segera lakukan penambahan persediaan.');

    // Opening modal must NEVER change stock, HPP, or FIFO allocations
    expect([
        BarangMasuk::orderBy('id')->get()->toJson(),
        BarangKeluar::orderBy('id')->get()->toJson(),
        DB::table('barang_keluar_alokasis')->orderBy('id')->get()->toJson(),
    ])->toBe($beforeDb);

    // Restock BRG-813 beyond minimum (0 -> 12): historical out_of_stock stays in DB, yet detail syncs to Aman!
    $originalRawMessage = $emptyNotif->data['message'];
    $this->service->receive([
        'barang_id' => $itemKg->id,
        'pengguna_id' => $this->admin->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 12,
        'tanggal_masuk' => '2026-12-15',
        'hpp' => '155000.00',
    ]);

    $recovered = $this->postJson(route('notifications.read', $emptyNotif->id))->assertOk()->json('notification');
    expect($emptyNotif->fresh()->data['message'])->toBe($originalRawMessage)
        ->and($recovered['title'])->toBe('Persediaan Habis')
        ->and($recovered['detail']['stock_label'])->toBe('12 kg')
        ->and($recovered['detail']['stock_condition'])->toBe('safe')
        ->and($recovered['detail']['stock_condition_label'])->toBe('Aman')
        ->and($recovered['detail']['advice_text'])->toBe('Persediaan telah kembali aman.')
        ->and($recovered['detail']['show_alert_history'])->toBeTrue()
        ->and($recovered['detail']['stock_at_alert_label'])->toBe('0 kg');
});

test('aging stock and transaction notifications reflect live batch status cancellation status and role permissions', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00', 'Asia/Jakarta'));

    $itemPcs = Barang::create([
        'id' => 'BRG-815',
        'name' => 'Sensor Timbangan',
        'category' => 'Komponen',
        'unit' => 'Pcs',
        'price' => 50000,
        'minimum_stock' => 2,
        'is_active' => true,
    ]);

    $oldBatch = $this->service->receive([
        'barang_id' => $itemPcs->id,
        'pengguna_id' => $this->admin->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 10,
        'tanggal_masuk' => '2026-09-01', // 112 days old
        'hpp' => '40000.00',
    ]);
    Artisan::call('inventory:check-aging-stock');

    $agingNotif = $this->admin->notifications()->where('data->type', 'aging_stock')->firstOrFail();
    expect($agingNotif->data['message'])->toContain('10 pcs');

    $agingRes = $this->getJson(route('notifications.show', $agingNotif->id))->assertOk()->json('notification');
    expect($agingRes['detail']['current_remaining_label'])->toBe('10 pcs')
        ->and($agingRes['detail']['age_days_label'])->toBe('112 hari')
        ->and($agingRes['detail']['tanggal_masuk'])->toBe('01-09-2026')
        ->and($agingRes['detail']['stock_condition'])->toBe('aging')
        ->and($agingRes['detail']['advice_text'])->toBe('Prioritaskan pengeluaran batch persediaan lama sesuai urutan FIFO.')
        ->and($agingRes['detail'])->not->toHaveKey('minimum_stock');

    // Issue all 10 pcs -> batch exhausted -> modal syncs cleanly to Batch Habis
    $issue = $this->service->issue([
        'barang_id' => $itemPcs->id,
        'pengguna_id' => $this->admin->id,
        'jumlah_keluar' => 10,
        'tanggal_keluar' => '2026-12-22',
    ]);

    $agingAfter = $this->getJson(route('notifications.show', $agingNotif->id))->assertOk()->json('notification');
    expect($agingAfter['detail']['current_remaining_label'])->toBe('0 pcs')
        ->and($agingAfter['detail']['stock_condition'])->toBe('safe')
        ->and($agingAfter['detail']['stock_condition_label'])->toBe('Batch Habis');

    // Cancel issue -> triggers transaction_cancelled, routine stock_in/stock_out remain disabled
    $this->service->cancelOutgoing($issue, 'Salah input jumlah pengiriman', $this->admin->id);
    expect($this->admin->notifications()->whereIn('data->type', ['stock_in', 'stock_out'])->count())->toBe(0);

    $cancelNotif = $this->admin->notifications()->where('data->type', 'transaction_cancelled')->firstOrFail();
    $cancelRes = $this->getJson(route('notifications.show', $cancelNotif->id))->assertOk()->json('notification');
    expect($cancelRes['detail']['transaction_code'])->toBe($issue->displayCode())
        ->and($cancelRes['detail']['quantity_display'])->toBe('10 pcs')
        ->and($cancelRes['detail']['tx_status_label'])->toBe('Dibatalkan')
        ->and($cancelRes['detail']['cancel_reason'])->toBe('Salah input jumlah pengiriman')
        ->and($cancelRes['action_label'])->toBe('Lihat Transaksi')
        ->and($cancelRes['action_url'])->toBe(route('barang-keluar.index', ['q' => $issue->displayCode()]));

    // Historical archived stock_out row normalizes unit and resolves live status without enabling new routine alerts
    $activeBatch = $this->service->receive([
        'barang_id' => $itemPcs->id,
        'pengguna_id' => $this->admin->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 5,
        'tanggal_masuk' => '2026-12-22',
        'hpp' => '45000.00',
    ]);
    $this->admin->notify(new InventoryNotification([
        'type' => 'stock_in',
        'transaction_id' => $activeBatch->id,
        'transaction_code' => $activeBatch->displayCode(),
        'barang_id' => $itemPcs->id,
        'barang_name' => $itemPcs->name,
        'quantity' => 5,
        'unit' => 'Pcs',
        'title' => 'Barang Masuk Berhasil',
        'message' => 'Sebanyak 5 unit Sensor Timbangan telah ditambahkan ke persediaan.',
    ]));
    $legacyNotif = $this->admin->notifications()->where('data->type', 'stock_in')->firstOrFail();
    $legacyRes = $this->getJson(route('notifications.show', $legacyNotif->id))->assertOk()->json('notification');
    expect($legacyRes['message'])->toContain('5 pcs')
        ->and($legacyRes['detail']['tx_status_label'])->toBe('Aktif')
        ->and($legacyRes['detail']['tx_tone'])->toBe('in');

    // Restricted user without data_persediaan or barang_keluar read permission gets null action_url & redacted cancel reason
    $limitedRole = Role::create([
        'name' => 'Viewer Tanpa Persediaan',
        'permissions' => ['dashboard' => ['read' => true]],
    ]);
    $viewer = User::factory()->create(['role_id' => $limitedRole->id, 'status' => 'active']);
    $viewer->notify(new InventoryNotification($cancelNotif->data));
    $viewerNotif = $viewer->notifications()->firstOrFail();
    $viewerRes = $this->actingAs($viewer)->getJson(route('notifications.show', $viewerNotif->id))->assertOk()->json('notification');
    expect($viewerRes['action_url'])->toBeNull()
        ->and($viewerRes['detail']['cancel_reason'])->toBeNull()
        ->and($viewerRes['detail']['cancelled_by'])->toBeNull();
});
