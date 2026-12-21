<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\User;
use App\Notifications\InventoryNotification;
use App\Services\FifoInventoryService;
use App\Services\InventoryNotificationService;
use App\Services\InventorySettingService;
use App\Support\InventoryTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->fullRole = Role::create([
        'name' => 'Notif Full Admin',
        'permissions' => Role::fullPermissions(),
    ]);
    $this->admin = User::factory()->create([
        'name' => 'Admin Notifikasi',
        'role_id' => $this->fullRole->id,
        'status' => 'active',
    ]);
    $this->actingAs($this->admin);
});

test('aging stock follows exact calendar age boundaries 89 vs 90 vs 111 and handles multiple batches without duplicates', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));

    $service = app(FifoInventoryService::class);
    $item = Barang::findOrFail('BRG-001');
    $item->update(['name' => 'Timbangan Kilo', 'is_active' => true, 'minimum_stock' => 0]);

    // 111 days old, 5 units remaining -> NOTIFY
    $bm1 = $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 5, 'tanggal_masuk' => '2026-09-01', 'hpp' => '50000.00',
    ]);
    // 81 days old -> NO
    $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 10, 'tanggal_masuk' => '2026-10-01', 'hpp' => '50000.00',
    ]);
    // 111 days old, 0 units remaining -> NO
    $bmZero = $service->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 4, 'tanggal_masuk' => '2026-09-01', 'hpp' => '60000.00',
    ]);
    $service->issue([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->admin->id, 'jumlah_keluar' => 4, 'tanggal_keluar' => '2026-09-02',
    ]);
    // Exactly 90 days old -> NOTIFY (2026-12-21 minus 90 days = 2026-09-22)
    $bm4 = $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 20, 'tanggal_masuk' => '2026-09-22', 'hpp' => '50000.00',
    ]);
    // 89 days old -> NO
    $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 20, 'tanggal_masuk' => '2026-09-23', 'hpp' => '50000.00',
    ]);

    // Cancelled batch & inactive item -> NO
    $bmCancelled = $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 3, 'tanggal_masuk' => '2026-09-01', 'hpp' => '50000.00',
    ]);
    $service->cancelIncoming($bmCancelled, 'Batal uji', $this->admin->id);

    $inactiveItem = Barang::create([
        'id' => 'BRG-999', 'name' => 'Barang Nonaktif Tua', 'category' => 'Uji', 'unit' => 'Unit', 'price' => 1000, 'minimum_stock' => 0, 'is_active' => true,
    ]);
    $bmInactive = $service->receive([
        'barang_id' => 'BRG-999', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 6, 'tanggal_masuk' => '2026-09-01', 'hpp' => '1000.00',
    ]);
    // Manually mark inactive without stock check just to test inactive aging exclusion guard
    Barang::whereKey('BRG-999')->update(['is_active' => false]);

    $stockBefore = BarangMasuk::whereNull('reversed_at')->sum('remaining_quantity');

    // Run scheduler command twice to verify idempotency and non-duplication
    Artisan::call('inventory:check-aging-stock');
    Artisan::call('inventory:check-aging-stock');
    Artisan::call('inventory:notify-aging');

    expect(BarangMasuk::whereNull('reversed_at')->sum('remaining_quantity'))->toBe($stockBefore);

    $agingNotifications = $this->admin->notifications()->where('data->type', 'aging_stock')->get();
    expect($agingNotifications)->toHaveCount(2);

    $messages = $agingNotifications->pluck('data.message')->all();
    expect($messages)->toContain('Timbangan Kilo (BRG-001) memiliki sisa persediaan sebanyak 5 unit yang telah tersimpan selama 111 hari.')
        ->and($messages)->toContain('Timbangan Kilo (BRG-001) memiliki sisa persediaan sebanyak 20 unit yang telah tersimpan selama 90 hari.');

    $batchIds = $agingNotifications->pluck('data.batch_id')->all();
    expect($batchIds)->toContain($bm1->id)->toContain($bm4->id)
        ->and($batchIds)->not->toContain($bmZero->id)->not->toContain($bmCancelled->id)->not->toContain($bmInactive->id);

    // Marking read MUST NOT close the aging episode or create another notification
    $firstNotif = $agingNotifications->first();
    $this->postJson(route('notifications.read', $firstNotif->id))->assertOk();
    $this->travel(6)->hours();
    Artisan::call('inventory:check-aging-stock');
    expect($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(2);

    // Advancing to next business day causes the 89-day batch to cross 90 days without re-notifying open ones
    $this->travelTo(CarbonImmutable::parse('2026-12-22 00:05:00', 'Asia/Jakarta'));
    Artisan::call('inventory:check-aging-stock');
    expect($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(3);
});

test('aging episode closes on stock zero or deactivation and reopens cleanly when reversed outgoing restores old batch', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));

    $service = app(FifoInventoryService::class);
    $item = Barang::findOrFail('BRG-001');
    $item->update(['minimum_stock' => 0]);

    $bmOld = $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 10, 'tanggal_masuk' => '2026-08-01', 'hpp' => '10000.00',
    ]);

    Artisan::call('inventory:check-aging-stock');
    $ep1 = DB::table('inventory_stock_episodes')->where('alert_type', 'aging_stock')->where('barang_masuk_id', $bmOld->id)->first();
    expect($ep1)->not->toBeNull()->and($ep1->closed_at)->toBeNull();

    // Partial issue (10 -> 4): episode stays open, no new duplicate notification
    $issue1 = $service->issue(['barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'jumlah_keluar' => 6, 'tanggal_keluar' => '2026-12-21']);
    Artisan::call('inventory:check-aging-stock');
    expect(DB::table('inventory_stock_episodes')->where('id', $ep1->id)->value('closed_at'))->toBeNull()
        ->and($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(1);

    // Exhaust batch (4 -> 0): closes open aging episode
    $issue2 = $service->issue(['barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'jumlah_keluar' => 4, 'tanggal_keluar' => '2026-12-21']);
    expect(DB::table('inventory_stock_episodes')->where('id', $ep1->id)->value('closed_at'))->not->toBeNull();

    // Reversal restores aged batch stock (> 0): opens NEW episode & emits NEW aging notification
    $service->cancelOutgoing($issue2, 'Retur pelanggan ke gudang', $this->admin->id);
    $openCount = DB::table('inventory_stock_episodes')->where('alert_type', 'aging_stock')->where('barang_masuk_id', $bmOld->id)->whereNull('closed_at')->count();
    expect($openCount)->toBe(1)
        ->and($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(2);

    // Detail endpoint preserves historical quantity (10) while reporting live stock (4)
    $latestAgingNotif = $this->admin->notifications()->where('data->type', 'aging_stock')->latest()->first();
    $detail = $this->getJson(route('notifications.show', $latestAgingNotif->id))->assertOk()->json('notification.detail');
    expect($detail['remaining_at_alert'])->toBe(4)
        ->and($detail['current_remaining_stock'])->toBe(4)
        ->and($detail['is_episode_active'])->toBeTrue();
});

test('notification settings UI validates input, re-evaluates aging episodes without duplication, and preserves history when disabled', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
    $service = app(FifoInventoryService::class);
    Barang::whereKey('BRG-001')->update(['minimum_stock' => 0]);

    $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 8, 'tanggal_masuk' => '2026-10-12', 'hpp' => '12000.00', // 70 days old
    ]);

    // Validation bounds check
    $this->patchJson(route('profile.inventory-notifications.update'), ['aging_stock_enabled' => true, 'aging_stock_days' => 0])->assertUnprocessable();
    $this->patchJson(route('profile.inventory-notifications.update'), ['aging_stock_enabled' => true, 'aging_stock_days' => 3651])->assertUnprocessable();

    // Lower threshold 90 -> 60 triggers notification cleanly
    $this->patch(route('profile.inventory-notifications.update'), ['aging_stock_enabled' => '1', 'aging_stock_days' => 60])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('success', 'Pengaturan notifikasi persediaan berhasil disimpan.');

    expect(InventorySettingService::agingDays())->toBe(60)
        ->and($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(1);

    // Re-saving same settings does NOT re-create notification
    $this->patch(route('profile.inventory-notifications.update'), ['aging_stock_enabled' => '1', 'aging_stock_days' => 60])->assertRedirect();
    expect($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(1);

    // Raising threshold 60 -> 100 closes episode
    $this->patch(route('profile.inventory-notifications.update'), ['aging_stock_enabled' => '1', 'aging_stock_days' => 100])->assertRedirect();
    expect(DB::table('inventory_stock_episodes')->where('alert_type', 'aging_stock')->whereNull('closed_at')->count())->toBe(0);

    // Lower back to 60 opens new episode; then disabling preserves history & closes open episodes
    $this->patch(route('profile.inventory-notifications.update'), ['aging_stock_enabled' => '1', 'aging_stock_days' => 60])->assertRedirect();
    expect($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(2);

    $this->patch(route('profile.inventory-notifications.update'), ['aging_stock_enabled' => '0', 'aging_stock_days' => 60])->assertRedirect();
    expect(InventorySettingService::agingEnabled())->toBeFalse()
        ->and(DB::table('inventory_stock_episodes')->where('alert_type', 'aging_stock')->whereNull('closed_at')->count())->toBe(0)
        ->and($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(2);

    Artisan::call('inventory:check-aging-stock');
    expect($this->admin->notifications()->where('data->type', 'aging_stock')->count())->toBe(2);
});

test('routine stock_in and stock_out produce toast instead of inbox notifications while cancellation and stock thresholds alert authorized users', function () {
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');

    $item = Barang::find('BRG-013') ?? Barang::findOrFail('BRG-001');
    $item->update(['name' => 'Timbangan Kilo', 'minimum_stock' => 5]);

    $this->post(route('barang-masuk.store'), [
        'barang_id' => $item->id, 'supplier_id' => 'SUP-001', 'jumlah_barang' => 10,
        'tanggal_masuk' => '01-12-2026', 'hpp' => '10000.00', 'idempotency_key' => (string) Str::uuid(),
        'bukti_masuk' => UploadedFile::fake()->createWithContent('in.png', $png),
    ])->assertRedirect(route('barang-masuk.index'))->assertSessionHas('success', 'Barang masuk berhasil disimpan.');

    $this->post(route('barang-keluar.store'), [
        'barang_id' => $item->id, 'jumlah_keluar' => 8, 'tanggal_keluar' => '02-12-2026',
        'idempotency_key' => (string) Str::uuid(),
        'bukti_keluar' => UploadedFile::fake()->createWithContent('out.png', $png),
    ])->assertRedirect(route('barang-keluar.index'))->assertSessionHas('success', 'Barang keluar berhasil disimpan.');

    expect($this->admin->notifications()->whereIn('data->type', ['stock_in', 'stock_out'])->count())->toBe(0);

    $low = $this->admin->notifications()->where('data->type', 'low_stock')->first();
    expect($low)->not->toBeNull()
        ->and($low->data['message'])->toBe("Persediaan Timbangan Kilo ({$item->id}) tersisa 2 unit. Stok minimum adalah 5 unit. Segera lakukan penambahan persediaan.");

    // Exhausted stock -> out_of_stock
    $out2 = BarangKeluar::latest('id')->first();
    $this->post(route('barang-keluar.store'), [
        'barang_id' => $item->id, 'jumlah_keluar' => 2, 'tanggal_keluar' => '03-12-2026',
        'idempotency_key' => (string) Str::uuid(),
        'bukti_keluar' => UploadedFile::fake()->createWithContent('out2.png', $png),
    ])->assertRedirect();

    expect($this->admin->notifications()->where('data->type', 'out_of_stock')->count())->toBe(1);

    // Rejected incoming cancellation (allocated batch) produces 0 transaction_cancelled notifications
    $inEntry = BarangMasuk::firstOrFail();
    expect(fn () => app(FifoInventoryService::class)->cancelIncoming($inEntry, 'Ditolak karena terpakai', $this->admin->id))
        ->toThrow(ValidationException::class);
    expect($this->admin->notifications()->where('data->type', 'transaction_cancelled')->count())->toBe(0);

    // Cancel unused incoming creates transaction_cancelled with exact message
    $unusedIn = app(FifoInventoryService::class)->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->admin->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 7, 'tanggal_masuk' => '04-12-2026', 'hpp' => '5000.00',
    ]);
    $this->delete(route('barang-masuk.destroy', $unusedIn), ['cancel_reason' => 'Salah supplier'])->assertRedirect();
    $cancelNotif = $this->admin->notifications()->where('data->type', 'transaction_cancelled')->first();
    expect($cancelNotif)->not->toBeNull()
        ->and($cancelNotif->data['message'])->toContain("Transaksi Barang Masuk {$unusedIn->displayCode()} dibatalkan.")
        ->and($cancelNotif->data['message'])->toContain('7 unit');
});

test('redesigned notifications UI combines tabs and filters, uses Indonesian timestamps, syncs bell, and enforces user authorization', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 15:00:00', 'Asia/Jakarta'));

    // Historical archived stock_in preserved in DB & isolated from main feed
    $this->admin->notify(new InventoryNotification([
        'type' => 'stock_in', 'title' => 'Barang Masuk Berhasil', 'message' => 'Arsip lama', 'created_at' => now()->toIso8601String(),
    ]));
    $this->admin->notify(new InventoryNotification([
        'type' => 'low_stock', 'title' => 'Persediaan Menipis', 'message' => 'Peringatan menipis', 'barang_id' => 'BRG-001', 'created_at' => now()->toIso8601String(),
    ]));
    $this->admin->notify(new InventoryNotification([
        'type' => 'aging_stock', 'title' => 'Persediaan Lama', 'message' => 'Peringatan lama', 'barang_id' => 'BRG-001', 'created_at' => now()->toIso8601String(),
    ]));

    // Relative time localization sanity
    expect(InventoryTime::relativeHuman(now()->subSeconds(10)))->toBe('Baru saja')
        ->and(InventoryTime::relativeHuman(now()->subMinutes(10)))->toBe('10 menit yang lalu')
        ->and(InventoryTime::relativeHuman(now()->subHours(4)))->toBe('4 jam yang lalu')
        ->and(InventoryTime::relativeHuman(now()->subDays(1)))->toBe('1 hari yang lalu');

    // Default /notifications excludes routine legacy notifications while showing actionable ones + Indonesian text
    $page = $this->get(route('notifications.index'))->assertOk();
    $page->assertSee('Pantau informasi penting dan kondisi persediaan.')
        ->assertSee('Peringatan menipis')
        ->assertSee('Peringatan lama')
        ->assertDontSee('Arsip lama')
        ->assertDontSee('seconds ago')
        ->assertDontSee('hours ago');

    // Category + status tab combination works
    $this->get(route('notifications.index', ['status' => 'unread', 'type' => 'aging_stock']))->assertOk()
        ->assertSee('Peringatan lama')
        ->assertDontSee('Peringatan menipis');

    // Legacy category lets user inspect old archived activity rows
    $this->get(route('notifications.index', ['type' => 'legacy']))->assertOk()->assertSee('Arsip lama');

    // Bell feed excludes legacy rows & matches unread count (2)
    $this->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 2);

    // Authorization: another user cannot view or mark admin notification read, and read-all only affects current user
    $restrictedRole = Role::create(['name' => 'No Settings Access', 'permissions' => ['dashboard' => ['read' => true]]]);
    $otherUser = User::factory()->create(['role_id' => $restrictedRole->id, 'status' => 'active']);
    $otherUser->notify(new InventoryNotification([
        'type' => 'low_stock', 'title' => 'Notif Lain', 'message' => 'Milik user lain',
    ]));

    $adminNotif = $this->admin->notifications()->where('data->type', 'low_stock')->first();
    $this->actingAs($otherUser)->getJson(route('notifications.show', $adminNotif->id))->assertForbidden();
    $this->actingAs($otherUser)->postJson(route('notifications.read', $adminNotif->id))->assertForbidden();
    $this->actingAs($otherUser)->patch(route('profile.inventory-notifications.update'), ['aging_stock_days' => 30])->assertForbidden();

    // Admin mark all does not affect otherUser's unread notifications
    $this->actingAs($this->admin)->postJson(route('notifications.read-all'))->assertOk()->assertJsonPath('unread', 0);
    expect($otherUser->unreadNotifications()->count())->toBe(1);
});

test('scheduler registers inventory:check-aging-stock daily at 00:00 in business timezone without overlapping', function () {
    $events = collect(app(Schedule::class)->events());
    $agingEvent = $events->first(fn ($event) => str_contains((string) $event->command, 'inventory:check-aging-stock'));

    expect($agingEvent)->not->toBeNull()
        ->and($agingEvent->expression)->toBe('0 0 * * *')
        ->and($agingEvent->withoutOverlapping)->toBeTrue()
        ->and($agingEvent->timezone)->toBe(config('inventory.timezone', 'Asia/Jakarta'));
});
