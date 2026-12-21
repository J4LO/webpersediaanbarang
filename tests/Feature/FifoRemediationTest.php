<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryNotificationService;
use App\Services\InventoryStockService;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $role = Role::create(['name' => 'Posting operator', 'permissions' => Role::fullPermissions()]);
    $this->operator = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
    $this->actingAs($this->operator);
    Storage::fake('public');
    $this->receipt = ['barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001', 'tanggal_masuk' => '29-02-2024',
        'jumlah_barang' => 4, 'hpp' => '1.25', 'bukti_masuk' => UploadedFile::fake()->createWithContent('receipt.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')), 'idempotency_key' => (string) Str::uuid()];
    $this->issue = ['barang_id' => 'BRG-001', 'tanggal_keluar' => '01-01-2025',
        'jumlah_keluar' => 1, 'bukti_keluar' => UploadedFile::fake()->createWithContent('issue.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')), 'idempotency_key' => (string) Str::uuid()];
});

test('posting replays the original result after reversal and cutoff with one effect per intent', function () {
    $other = User::factory()->create(['role_id' => $this->operator->role_id, 'status' => 'active']);
    $in = $this->receipt + ['pengguna_id' => $other->id];
    $this->post('/barang-masuk', $in)->assertRedirect()->assertHeader('X-Transaction-Code', 'BM-000001');
    $this->post('/barang-masuk', array_replace($in, ['tanggal_masuk' => '2024-02-29']))->assertHeader('X-Transaction-Code', 'BM-000001');
    $this->postJson('/barang-masuk', array_replace($in, ['hpp' => '1.26']))->assertConflict();
    $this->post('/barang-keluar', $this->issue)->assertHeader('X-Transaction-Code', 'BK-000001');
    $this->delete('/barang-keluar/1', ['cancel_reason' => 'Pembatalan uji idempotency'])->assertRedirect();
    $this->post('/barang-keluar', $this->issue)->assertHeader('X-Transaction-Code', 'BK-000001');
    $this->post('/barang-masuk', $in)->assertHeader('X-Transaction-Code', 'BM-000001');
    $this->postJson('/barang-keluar', array_replace($this->issue, ['jumlah_keluar' => 2]))->assertConflict();
    expect(BarangMasuk::sole()->pengguna_id)->toBe($this->operator->id)
        ->and(BarangMasuk::sole()->remaining_quantity)->toBe(4)
        ->and(BarangKeluar::sole()->reversed_by)->toBe($this->operator->id)
        ->and(DB::table('barang_keluar_alokasis')->count())->toBe(1)
        ->and(DB::table('inventory_posting_requests')->count())->toBe(2);
    $this->post('/barang-keluar', array_replace($this->issue, ['idempotency_key' => $in['idempotency_key']]))->assertHeader('X-Transaction-Code', 'BK-000002');
    $this->actingAs($other)->post('/barang-keluar', $this->issue)->assertHeader('X-Transaction-Code', 'BK-000003');
    expect(BarangKeluar::findOrFail(3)->pengguna_id)->toBe($other->id)
        ->and(BarangMasuk::sole()->remaining_quantity)->toBe(2);
});

test('unsuccessful issue releases its claim and posting requires a key', function () {
    $this->postJson('/barang-keluar', $this->issue)->assertUnprocessable()->assertJsonValidationErrors('jumlah_keluar');
    expect(DB::table('inventory_posting_requests')->count())->toBe(0);
    $this->postJson('/barang-masuk', array_diff_key($this->receipt, ['idempotency_key' => true]))->assertJsonValidationErrors('idempotency_key');
    $this->post('/barang-masuk', $this->receipt)->assertRedirect();
    $this->post('/barang-keluar', $this->issue)->assertRedirect();
    expect(DB::table('inventory_posting_requests')->count())->toBe(2);
});

test('date validation rejects invalid days and ambiguous formats at both entry points', function (string $date) {
    $in = array_replace($this->receipt, ['tanggal_masuk' => $date]);
    $this->postJson('/barang-masuk', $in)->assertJsonValidationErrors('tanggal_masuk');
    $this->postJson('/barang-keluar', array_replace($this->issue, ['tanggal_keluar' => $date]))->assertJsonValidationErrors('tanggal_keluar');
    expect(fn () => app(FifoInventoryService::class)->receive($in))->toThrow(ValidationException::class);
    expect(BarangMasuk::count())->toBe(0)->and(DB::table('inventory_posting_requests')->count())->toBe(0);
})->with(['29-02-2023', '31-04-2026', '03/04/2026', '2026-2-11', '2026-12-11 23:59:59', '2026-12-11T23:00:00Z']);

test('business dates order batches across year boundaries and strictly preserve the reversal cutoff', function () {
    foreach ([['31-12-2024', '1.20'], ['29-02-2024', '1.25']] as [$day,$cost]) {
        $this->post('/barang-masuk', array_replace($this->receipt, ['tanggal_masuk' => $day, 'hpp' => $cost, 'idempotency_key' => (string) Str::uuid()]))->assertRedirect();
    }
    $this->post('/barang-keluar', $this->issue)->assertRedirect();
    $entry = BarangKeluar::sole();
    expect($entry->alokasis()->sole()->barang_masuk_id)->toBe(2)
        ->and(DB::table('barang_masuks')->where('id', 2)->value('tanggal_masuk'))->toBe('2024-02-29')
        ->and(InventoryDate::parse('29-02-2024', 'date')->format('Y-m-d'))->toBe('2024-02-29');
    $this->delete('/barang-keluar/'.$entry->id, ['cancel_reason' => 'Pembatalan uji batas tanggal'])->assertRedirect();
    foreach (['31-12-2024', '2024-12-31'] as $before) {
        $this->postJson('/barang-keluar', array_replace($this->issue, ['tanggal_keluar' => $before, 'idempotency_key' => (string) Str::uuid()]))->assertJsonValidationErrors('barang_id');
        $this->postJson('/barang-masuk', array_replace($this->receipt, ['tanggal_masuk' => $before, 'idempotency_key' => (string) Str::uuid()]))->assertJsonValidationErrors('barang_id');
    }
    foreach (['01-01-2025', '2025-01-02'] as $day) {
        $this->post('/barang-keluar', array_replace($this->issue, ['tanggal_keluar' => $day, 'idempotency_key' => (string) Str::uuid()]))->assertRedirect();
        $this->post('/barang-masuk', array_replace($this->receipt, ['tanggal_masuk' => $day, 'idempotency_key' => (string) Str::uuid()]))->assertRedirect();
    }
    $this->get('/laporan/barang-masuk?q=29-02-2024')->assertSee('BM-000002')->assertDontSee('BM-000001')->assertSee('29-02-2024');
});

test('dashboard badge reflects either unresolved marker and recovers', function () {
    $this->post('/barang-masuk', $this->receipt)->assertRedirect();
    $this->post('/barang-keluar', $this->issue)->assertRedirect();
    $entry = BarangKeluar::sole();
    $processed = $entry->fifo_processed_at;
    $this->get('/dashboard')->assertSee('Nilai Persediaan')->assertDontSee('FIFO Menunggu Rekonsiliasi');
    $entry->update(['fifo_processed_at' => null]);
    $this->get('/dashboard')->assertSee('FIFO Menunggu Rekonsiliasi')->assertSee('Belum direkonsiliasi');
    $entry->update(['fifo_processed_at' => $processed]);
    BarangMasuk::sole()->update(['remaining_quantity' => null]);
    $this->get('/dashboard')->assertSee('FIFO Menunggu Rekonsiliasi');
    BarangMasuk::sole()->update(['remaining_quantity' => 3]);
    $this->get('/dashboard')->assertDontSee('FIFO Menunggu Rekonsiliasi')->assertDontSee('Belum direkonsiliasi');
});

test('stock episodes track low empty restock and reversal exactly once per eligible recipient', function () {
    $item = Barang::findOrFail('BRG-001');
    $item->update(['minimum_stock' => 3]);
    $alerts = app(InventoryNotificationService::class);
    $alerts->checkStock($item);
    expect(DB::table('inventory_stock_episodes')->count())->toBe(0);
    $this->post('/barang-masuk', $this->receipt)->assertRedirect();
    foreach ([1, 1, 2] as $q) {
        $this->post('/barang-keluar', array_replace($this->issue, ['jumlah_keluar' => $q, 'idempotency_key' => (string) Str::uuid()]))->assertRedirect();
        $alerts->checkStock($item);
    }
    $last = BarangKeluar::latest('id')->firstOrFail();
    $this->delete('/barang-keluar/'.$last->id, ['cancel_reason' => 'Pembatalan uji episode stok'])->assertRedirect();
    $this->post('/barang-keluar', array_replace($this->issue, ['jumlah_keluar' => 2, 'idempotency_key' => (string) Str::uuid()]))->assertRedirect();
    $alerts->checkStock($item);
    expect(DB::table('inventory_stock_episodes')->orderBy('id')->pluck('alert_type')->all())->toBe(['low_stock', 'out_of_stock', 'low_stock', 'out_of_stock'])
        ->and(DB::table('inventory_stock_episodes')->whereNull('closed_at')->count())->toBe(1)
        ->and($this->operator->notifications()->where('data->type', 'low_stock')->count())->toBe(2)
        ->and($this->operator->notifications()->where('data->type', 'out_of_stock')->count())->toBe(2);
    $item->update(['minimum_stock' => 0]);
    $this->post('/barang-masuk', array_replace($this->receipt, ['tanggal_masuk' => '02-01-2025', 'idempotency_key' => (string) Str::uuid()]))->assertRedirect();
    expect(DB::table('inventory_stock_episodes')->whereNull('closed_at')->count())->toBe(0);
});

test('stock valuation is exact beyond document capacity with half-up display', function (string $a, string $b, string $value, string $average, string $display) {
    foreach ([$a, $b] as $cost) {
        $this->post('/barang-masuk', array_replace($this->receipt, ['jumlah_barang' => 1, 'hpp' => $cost, 'idempotency_key' => (string) Str::uuid()]))->assertRedirect();
    }
    $stock = app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001');
    expect($stock['inventory_value'])->toBe($value)->and($stock['hpp'])->toBe($average)
        ->and(InventoryDisplay::rupiah($value))->toBe($display);
    foreach (['/laporan/stock', '/persediaan'] as $uri) {
        $this->get($uri.'?q=BRG-001')->assertOk()->assertSee($display)->assertSee(InventoryDisplay::rupiah($average));
    }
})->with([
    ['1.01', '1.02', '2.03', '1.02', 'Rp2,03'],
    ['6000000000000.00', '6000000000000.00', '12000000000000.00', '6000000000000.00', 'Rp12.000.000.000.000'],
    ['9999999999999.99', '0.00', '9999999999999.99', '5000000000000.00', 'Rp9.999.999.999.999,99'],
]);

test('aging visits every eligible receipt across chunk boundaries only once', function (int $count) {
    $sample = [
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->operator->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Test', 'jumlah_barang' => 1, 'remaining_quantity' => 1,
        'harga_beli' => '1.00', 'hpp' => '1.00', 'total_harga' => '1.00',
    ];
    $rows = [];
    for ($i = 0; $i < $count; $i++) {
        $rows[] = $sample + ['kode_barang_masuk' => 'BM-AGE-'.$i,
            'tanggal_masuk' => $i % 3 === 0 ? '2020-04-01' : '2020-02-01'];
    }
    foreach (array_chunk($rows, 40) as $chunk) {
        DB::table('barang_masuks')->insert($chunk);
    }
    $this->travelTo(Carbon::parse('2022-01-01'));
    foreach ([1, 2] as $run) {
        app(InventoryNotificationService::class)->agingBatches();
        $keys = $this->operator->notifications()->where('data->type', 'aging_stock')->get()->pluck('data.dedupe_key');
        expect($keys->unique()->count())->toBe($count)->and($keys->count())->toBe($count);
    }
})->with([99, 100, 101, 205]);

test('receipt attachment bytes are part of the request identity and retries keep one upload', function () {
    unset($this->receipt['bukti_masuk']);
    Storage::fake('public');
    $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
    $upload = fn (string $data) => UploadedFile::fake()->createWithContent('receipt.png', $data);
    foreach ([1, 2] as $i) {
        $this->post('/barang-masuk', $this->receipt + ['bukti_masuk' => $upload($image)])->assertHeader('X-Transaction-Code', 'BM-000001');
    }
    $this->postJson('/barang-masuk', $this->receipt + ['bukti_masuk' => $upload($image.'alternate')])->assertConflict();
    expect(Storage::disk('public')->allFiles())->toBe([BarangMasuk::sole()->bukti_masuk_path]);
});

test('master stock thresholds validate capacity and preserve episode identity on repeated saves', function () {
    $data = ['name' => 'Threshold test', 'category' => 'QA', 'unit' => 'Unit', 'price' => 50000];
    foreach ([-1, '1.5', '4294967296'] as $invalid) {
        $this->postJson('/barang', $data + ['minimum_stock' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('minimum_stock');
    }
    $this->post('/barang', $data + ['minimum_stock' => 5])->assertRedirect();
    $item = Barang::where('name', 'Threshold test')->firstOrFail();
    app(FifoInventoryService::class)->receive(array_merge($this->receipt, ['barang_id' => $item->id, 'pengguna_id' => $this->operator->id, 'supplier_name' => 'QA supplier', 'jumlah_barang' => 7]));
    $this->put('/barang/'.$item->id, $data + ['minimum_stock' => 10])->assertRedirect();
    expect($item->fresh()->minimum_stock)->toBe(10);
    $count = DB::table('inventory_stock_episodes')->where('barang_id', $item->id)->count();
    $this->put('/barang/'.$item->id, $data + ['minimum_stock' => 10])->assertRedirect();
    expect(DB::table('inventory_stock_episodes')->where('barang_id', $item->id)->count())->toBe($count);
    $this->put('/barang/'.$item->id, $data + ['minimum_stock' => 0])->assertRedirect();
    expect(DB::table('inventory_stock_episodes')->where('barang_id', $item->id)->whereNull('closed_at')->count())->toBe(0);
});

test('notification polling preserves validation flash for a failed posting retry', function () {
    $this->withSession(['errors' => new ViewErrorBag, '_old_input' => ['jumlah_keluar' => 8]]);
    $this->getJson('/notifications/feed')->assertOk();
    $this->get('/barang-keluar/create')->assertOk()->assertSee('value="8"', false);
});

test('business date forms restore canonical dates as localized calendar inputs', function () {
    foreach (['masuk', 'keluar'] as $direction) {
        $field = 'tanggal_'.$direction;
        $this->withSession(['_old_input' => [$field => '2024-02-29']])
            ->get('/barang-'.$direction.'/create')->assertOk()
            ->assertSee('data-business-date', false)
            ->assertSee('value="29-02-2024"', false)
            ->assertSee('name="'.$field.'" value="2024-02-29"', false);
    }
});

test('posting requires an attachment and renders its required indicator', function (string $direction) {
    $field = 'bukti_'.$direction;
    $payload = $direction === 'masuk' ? $this->receipt : $this->issue;
    unset($payload[$field]);
    $before = [BarangMasuk::count(), BarangKeluar::count(), DB::table('notifications')->count(), DB::table('inventory_posting_requests')->count()];
    $this->postJson('/barang-'.$direction, $payload)->assertUnprocessable()
        ->assertJsonValidationErrors($field)
        ->assertJsonPath('errors.'.$field.'.0', 'Bukti barang '.$direction.' wajib diunggah.');
    expect([BarangMasuk::count(), BarangKeluar::count(), DB::table('notifications')->count(), DB::table('inventory_posting_requests')->count()])->toBe($before);
    $this->get('/barang-'.$direction.'/create')->assertOk()
        ->assertSee('name="'.$field.'" required aria-required="true"', false)
        ->assertSee('<span class="text-red-600" aria-hidden="true">*</span>', false);
})->with(['masuk', 'keluar']);

test('posting still rejects a non-image or oversized attachment', function (string $direction, bool $oversized) {
    $field = 'bukti_'.$direction;
    $payload = $direction === 'masuk' ? $this->receipt : $this->issue;
    $payload[$field] = $oversized
        ? UploadedFile::fake()->createWithContent('proof.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='))->size(2049)
        : UploadedFile::fake()->createWithContent('proof.txt', 'invalid image');
    $this->postJson('/barang-'.$direction, $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(BarangMasuk::count())->toBe(0)->and(BarangKeluar::count())->toBe(0);
})->with(['masuk', 'keluar'])->with([false, true]);
