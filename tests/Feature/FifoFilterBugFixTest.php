<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\InventoryAuditTrail;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $role = Role::create(['name' => 'Filter Bug Fix Operator', 'permissions' => Role::fullPermissions()]);
    $this->actor = User::factory()->create([
        'name' => 'Operator Gudang FIFO',
        'email' => 'operator.fifo@example.com',
        'role_id' => $role->id,
        'status' => 'active',
    ]);
    $this->actingAs($this->actor);
    Storage::fake('public');

    $this->service = app(FifoInventoryService::class);
    $this->png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');

    $this->batchOld = $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 20,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '100000.00',
        'bukti_masuk_path' => UploadedFile::fake()->createWithContent('bm-old.png', $this->png)->store('bukti-masuk', 'public'),
    ]);

    $this->batchUnallocated = $this->service->receive([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-002',
        'supplier_name' => 'Supplier Dua',
        'jumlah_barang' => 15,
        'tanggal_masuk' => '2026-12-22',
        'hpp' => '120000.00',
        'bukti_masuk_path' => UploadedFile::fake()->createWithContent('bm-new.png', $this->png)->store('bukti-masuk', 'public'),
    ]);

    $this->outOld = $this->service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 4,
        'tanggal_keluar' => '2026-12-09',
        'recipient_name' => 'Gudang Awal',
        'keterangan' => 'Pengeluaran awal bulan',
        'bukti_keluar_path' => UploadedFile::fake()->createWithContent('bk-old.png', $this->png)->store('bukti-keluar', 'public'),
    ]);

    $this->outCancelled = $this->service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 3,
        'tanggal_keluar' => '2026-12-14',
        'keterangan' => 'Pengeluaran dibatalkan',
        'bukti_keluar_path' => UploadedFile::fake()->createWithContent('bk-cancel.png', $this->png)->store('bukti-keluar', 'public'),
    ]);
    $this->service->cancelOutgoing($this->outCancelled, 'Dibatalkan untuk uji filter', $this->actor->id);

    $this->outLatest = $this->service->issue([
        'barang_id' => 'BRG-001',
        'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 6,
        'tanggal_keluar' => '2026-12-21',
        'recipient_name' => 'Gudang Utama',
        'keterangan' => 'Pengeluaran terakhir',
        'bukti_keluar_path' => UploadedFile::fake()->createWithContent('bk-latest.png', $this->png)->store('bukti-keluar', 'public'),
    ]);
});

test('date filters before and after latest transaction are read-only and never trigger FIFO historical validation', function () {
    $snapshotBefore = [
        BarangMasuk::orderBy('id')->get()->toJson(),
        BarangKeluar::orderBy('id')->get()->toJson(),
        DB::table('barang_keluar_alokasis')->orderBy('id')->get()->toJson(),
        InventoryAuditTrail::count(),
        $this->actor->notifications()->count(),
    ];

    // Filter tanggal sebelum transaksi keluar terakhir (21-12-2026) -> Barang Keluar
    $beforeOutgoing = $this->get(route('barang-keluar.index', [
        'start_date' => '01-12-2026',
        'end_date' => '15-12-2026',
    ]))->assertOk()
        ->assertDontSee('rekalkulasi historis terkontrol')
        ->assertDontSee('Transaksi tidak dapat disimpan karena tanggal yang dipilih');

    expect($beforeOutgoing->viewData('entries')->pluck('id')->all())
        ->toBe([$this->outCancelled->id, $this->outOld->id]);

    // Filter tanggal setelah transaksi terakhir -> Barang Keluar
    $afterOutgoing = $this->get(route('barang-keluar.index', [
        'start_date' => '20-12-2026',
        'end_date' => '31-12-2026',
    ]))->assertOk();
    expect($afterOutgoing->viewData('entries')->pluck('id')->all())->toBe([$this->outLatest->id]);

    // Filter tanggal sebelum transaksi keluar terakhir -> Barang Masuk
    $beforeIncoming = $this->get(route('barang-masuk.index', [
        'start_date' => '01-12-2026',
        'end_date' => '10-12-2026',
    ]))->assertOk()
        ->assertDontSee('rekalkulasi historis terkontrol')
        ->assertDontSee('Transaksi tidak dapat disimpan karena tanggal yang dipilih');
    expect($beforeIncoming->viewData('entries')->pluck('id')->all())->toBe([$this->batchOld->id]);

    // Validasi rentang tanggal terbalik tetap ditolak pada filter tanpa mengubah FIFO
    $this->getJson(route('barang-keluar.index', [
        'start_date' => '25-12-2026',
        'end_date' => '05-12-2026',
    ]))->assertUnprocessable()->assertJsonValidationErrors('end_date');

    expect([
        BarangMasuk::orderBy('id')->get()->toJson(),
        BarangKeluar::orderBy('id')->get()->toJson(),
        DB::table('barang_keluar_alokasis')->orderBy('id')->get()->toJson(),
        InventoryAuditTrail::count(),
        $this->actor->notifications()->count(),
    ])->toBe($snapshotBefore);
});

test('status filters all active cancelled search reset pagination and export work consistently', function () {
    // Pastikan Aktif tidak menampilkan Dibatalkan, Dibatalkan hanya menampilkan Dibatalkan
    $active = $this->get(route('barang-keluar.index', ['status' => 'active']))->assertOk();
    expect($active->viewData('entries')->pluck('id')->all())->toBe([$this->outLatest->id, $this->outOld->id]);

    $cancelled = $this->get(route('barang-keluar.index', ['status' => 'cancelled']))->assertOk();
    expect($cancelled->viewData('entries')->pluck('id')->all())->toBe([$this->outCancelled->id]);

    $all = $this->get(route('barang-keluar.index', ['status' => 'all']))->assertOk();
    expect($all->viewData('entries')->pluck('id')->all())->toBe([$this->outLatest->id, $this->outCancelled->id, $this->outOld->id]);

    // Status filter pada Barang Masuk
    $bmCancelled = $this->service->receive([
        'barang_id' => 'BRG-002',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 5,
        'tanggal_masuk' => '2026-12-10',
        'hpp' => '50000.00',
    ]);
    $this->service->cancelIncoming($bmCancelled, 'Batal penerimaan uji status', $this->actor->id);

    $bmActive = $this->get(route('barang-masuk.index', ['status' => 'active']))->assertOk();
    expect($bmActive->viewData('entries')->pluck('id')->all())->not->toContain($bmCancelled->id);

    // Kombinasi pencarian + filter
    $combined = $this->get(route('barang-keluar.index', [
        'q' => 'BRG-001',
        'start_date' => '01-12-2026',
        'end_date' => '15-12-2026',
        'status' => 'active',
    ]))->assertOk();
    expect($combined->viewData('entries')->pluck('id')->all())->toBe([$this->outOld->id]);

    // Export mengikuti filter aktif
    $captured = null;
    $renderer = app('dompdf.wrapper');
    Pdf::shouldReceive('loadView')->once()->andReturnUsing(function ($view, $data) use ($renderer, &$captured) {
        $captured = $data;

        return $renderer->loadView($view, $data);
    });
    $this->get(route('barang-keluar.export', [
        'start_date' => '01-12-2026',
        'end_date' => '15-12-2026',
        'status' => 'active',
    ]))->assertOk();
    expect(count($captured['rows']))->toBe(1)
        ->and($captured['rows'][0][0])->toBe($this->outOld->displayCode())
        ->and($captured['rows'][0][5])->toBe('09-12-2026');

    // Pagination mempertahankan filter aktif
    $this->service->receive([
        'barang_id' => 'BRG-002',
        'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier Satu',
        'jumlah_barang' => 50,
        'tanggal_masuk' => '2026-12-01',
        'hpp' => '50000.00',
    ]);
    for ($i = 0; $i < 10; $i++) {
        $this->service->issue([
            'barang_id' => 'BRG-002',
            'pengguna_id' => $this->actor->id,
            'jumlah_keluar' => 1,
            'tanggal_keluar' => '2026-12-05',
        ]);
    }
    $page1 = $this->get(route('barang-keluar.index', [
        'status' => 'active',
        'start_date' => '01-12-2026',
        'end_date' => '21-12-2026',
    ]))->assertOk();
    expect($page1->viewData('entries')->total())->toBe(12);
    $page2 = $this->get(route('barang-keluar.index', [
        'status' => 'active',
        'start_date' => '01-12-2026',
        'end_date' => '21-12-2026',
        'page' => 2,
    ]))->assertOk();
    expect($page2->viewData('entries')->currentPage())->toBe(2)
        ->and($page2->viewData('entries')->count())->toBe(2)
        ->and($page2->viewData('entries')->pluck('id')->merge($page1->viewData('entries')->pluck('id'))->all())
        ->toContain($this->outOld->id, $this->outLatest->id);

    // Reset mengembalikan ke default (tanpa filter tanggal atau status)
    $reset = $this->get(route('barang-keluar.index'))->assertOk();
    expect($reset->viewData('filters'))->toBe([]);
});

test('failed backdated transaction displays clear dynamic Indonesian error cleanly and never leaks into subsequent filters or notification polls', function () {
    $expectedMessage = 'Transaksi tidak dapat disimpan karena tanggal yang dipilih lebih awal dari tanggal pengeluaran terakhir barang ini. Tanggal pengeluaran terakhir: 21-12-2026. Perubahan tanggal dapat memengaruhi perhitungan stok dan HPP.';

    // 1. Gagal simpan Barang Keluar backdate -> pesan ramah dengan tanggal dinamis + tombol tutup
    $failedPost = $this->from(route('barang-keluar.create'))
        ->post(route('barang-keluar.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'barang_id' => 'BRG-001',
            'tanggal_keluar' => '15-12-2026',
            'jumlah_keluar' => 1,
            'bukti_keluar' => UploadedFile::fake()->createWithContent('bad.png', $this->png),
        ]);
    $failedPost->assertRedirect(route('barang-keluar.create'))->assertSessionHasErrors('barang_id');

    $this->get(route('barang-keluar.create'))
        ->assertOk()
        ->assertSee($expectedMessage, false)
        ->assertSee('aria-label="Tutup pesan"', false);

    // 2. Notification polling setelah gagal simpan + navigasi ke filter tanggal tidak menjaga flash error selamanya
    $this->from(route('barang-keluar.create'))
        ->post(route('barang-keluar.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'barang_id' => 'BRG-001',
            'tanggal_keluar' => '15-12-2026',
            'jumlah_keluar' => 1,
            'bukti_keluar' => UploadedFile::fake()->createWithContent('bad2.png', $this->png),
        ])->assertRedirect(route('barang-keluar.create'));

    // Lebih dari 2 polling berhenti menahan flash; selain itu index/filter selalu mengisolasi error form transaksi
    $this->getJson(route('notifications.feed'))->assertOk();
    $this->getJson(route('notifications.feed'))->assertOk();
    $this->getJson(route('notifications.feed'))->assertOk();

    // Meskipun masih ada error dari form transaksi lain atau redirect gagal, /barang-keluar + filter + search + reset tidak memunculkan error lama & filter tidak terbuka sendiri
    $this->from(route('barang-keluar.create'))
        ->post(route('barang-keluar.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'barang_id' => 'BRG-001',
            'tanggal_keluar' => '15-12-2026',
            'jumlah_keluar' => 1,
            'bukti_keluar' => UploadedFile::fake()->createWithContent('bad3.png', $this->png),
        ])->assertRedirect(route('barang-keluar.create'));

    $indexAfterFail = $this->get(route('barang-keluar.index', [
        'start_date' => '01-12-2026',
        'end_date' => '15-12-2026',
    ]))->assertOk()
        ->assertDontSee($expectedMessage, false)
        ->assertDontSee('rekalkulasi historis terkontrol')
        ->assertSee('x-data="reportFilters(false)"', false);

    // Search, pagination, reset juga bersih
    $this->get(route('barang-keluar.index', ['q' => 'BRG-001']))->assertOk()->assertDontSee($expectedMessage, false);
    $this->get(route('barang-keluar.index', ['page' => 1]))->assertOk()->assertDontSee($expectedMessage, false);
    $this->get(route('barang-keluar.index'))->assertOk()->assertDontSee($expectedMessage, false);

    // Auth & histori notifikasi tetap utuh
    $this->assertAuthenticatedAs($this->actor);
    expect($this->actor->notifications()->where('data->type', 'transaction_cancelled')->count())->toBe(1);

    // Barang Masuk backdate juga memakai pesan ramah yang sama & ditolak saat backdate
    $this->postJson(route('barang-masuk.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '10-12-2026',
        'jumlah_barang' => 2,
        'hpp' => '100000.00',
        'bukti_masuk' => UploadedFile::fake()->createWithContent('bm-bad.png', $this->png),
    ])->assertUnprocessable()
        ->assertJsonPath('errors.barang_id.0', $expectedMessage);
});

test('older outgoing and unallocated incoming transactions allow metadata and evidence edits without FIFO date rejection while blocking real backdates', function () {
    $stockBefore = (int) BarangMasuk::where('barang_id', 'BRG-001')->whereNull('reversed_at')->sum('remaining_quantity');
    $oldOutHpp = $this->outOld->total_hpp;

    // Membuka halaman Edit pada transaksi keluar lama (09-12-2026 < terakhir 21-12-2026) TIDAK lagi melempar ValidationException ke /barang-keluar
    $this->from(route('barang-keluar.index'))
        ->get(route('barang-keluar.edit', $this->outOld))
        ->assertOk()
        ->assertSee('Mode Edit Terbatas (Keterangan Nonfinansial)')
        ->assertDontSee('Tanggal sebelum pengeluaran terakhir');

    // Preview endpoint untuk nilai awal transaksi keluar lama juga 200 OK tanpa 422
    $this->getJson(route('barang-keluar.preview-correction', [
        'barangKeluar' => $this->outOld,
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '2026-12-09',
        'jumlah_keluar' => 4,
    ]))->assertOk()->assertJsonPath('fifo_changed', false);

    // Edit keterangan & ganti bukti transaksi keluar lama berhasil tanpa menyentuh stok/HPP FIFO
    $newOutProof = UploadedFile::fake()->createWithContent('bk-updated.png', $this->png.'-v2');
    $this->put(route('barang-keluar.update', $this->outOld), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '09-12-2026',
        'jumlah_keluar' => 4,
        'recipient_name' => 'Gudang Cabang Selatan',
        'keterangan' => 'Pembaruan keterangan dan bukti arsip',
        'edit_reason' => 'Perbaikan dokumen pengiriman arsip',
        'bukti_keluar' => $newOutProof,
    ])->assertRedirect(route('barang-keluar.index'))->assertSessionHas('success');

    $refreshedOut = $this->outOld->fresh();
    expect($refreshedOut->keterangan)->toBe('Pembaruan keterangan dan bukti arsip')
        ->and($refreshedOut->recipient_name)->toBe('Gudang Cabang Selatan')
        ->and($refreshedOut->total_hpp)->toBe($oldOutHpp)
        ->and($refreshedOut->reversed_at)->toBeNull()
        ->and((int) BarangMasuk::where('barang_id', 'BRG-001')->whereNull('reversed_at')->sum('remaining_quantity'))->toBe($stockBefore);

    // Koreksi pada transaksi keluar terbaru memundurkan tanggal ke sebelum pengeluaran sebelumnya tetap ditolak dengan pesan dinamis
    $this->putJson(route('barang-keluar.update', $this->outLatest), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '05-12-2026',
        'jumlah_keluar' => 6,
        'edit_reason' => 'Coba backdate melanggar FIFO',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.barang_id.0', 'Transaksi tidak dapat disimpan karena tanggal yang dipilih lebih awal dari tanggal pengeluaran terakhir barang ini. Tanggal pengeluaran terakhir: 14-12-2026. Perubahan tanggal dapat memengaruhi perhitungan stok dan HPP.');

    // Edit bukti & keterangan pada barang masuk yang belum dialokasi (tetap tanpa ubah tanggal) berhasil walaupun ada pengeluaran sebelumnya
    $newInProof = UploadedFile::fake()->createWithContent('bm-updated.png', $this->png.'-v3');
    $this->put(route('barang-masuk.update', $this->batchUnallocated), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'supplier_id' => 'SUP-002',
        'tanggal_masuk' => '22-12-2026',
        'jumlah_barang' => 15,
        'hpp' => '120000.00',
        'keterangan' => 'Lampiran faktur diperbarui',
        'edit_reason' => 'Unggah ulang scan faktur yang lebih jelas',
        'bukti_masuk' => $newInProof,
    ])->assertRedirect(route('barang-masuk.index'))->assertSessionHas('success');
    expect($this->batchUnallocated->fresh()->keterangan)->toBe('Lampiran faktur diperbarui');
});

test('all ten application menus perform read-only filtering without running irrelevant transaction validation', function () {
    $dbBefore = [
        BarangMasuk::orderBy('id')->get()->toJson(),
        BarangKeluar::orderBy('id')->get()->toJson(),
        DB::table('barang_keluar_alokasis')->orderBy('id')->get()->toJson(),
        Barang::orderBy('id')->get()->toJson(),
        Supplier::orderBy('id')->get()->toJson(),
    ];

    // Simulasikan ada error form transaksi di session sementara
    $this->from(route('barang-keluar.create'))
        ->post(route('barang-keluar.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'barang_id' => 'BRG-001',
            'tanggal_keluar' => '10-12-2026',
            'jumlah_keluar' => 1,
            'bukti_keluar' => UploadedFile::fake()->createWithContent('bad-global.png', $this->png),
        ])->assertSessionHasErrors('barang_id');

    $routes = [
        route('barang.index', ['status' => 'active', 'category' => 'Peralatan Dapur']),
        route('suppliers.index', ['status' => 'active']),
        route('persediaan.index', ['stock_state' => 'available']),
        route('barang-masuk.index', ['start_date' => '01-12-2026', 'end_date' => '15-12-2026', 'status' => 'active']),
        route('barang-keluar.index', ['start_date' => '01-12-2026', 'end_date' => '15-12-2026', 'status' => 'active']),
        route('laporan.barang-masuk.index', ['start_date' => '01-12-2026', 'end_date' => '15-12-2026']),
        route('laporan.barang-keluar.index', ['start_date' => '01-12-2026', 'end_date' => '15-12-2026']),
        route('laporan.stock.index', ['stock_state' => 'available']),
        route('dashboard', ['period' => 'custom', 'start_date' => '01-12-2026', 'end_date' => '15-12-2026']),
        route('notifications.index', ['status' => 'all', 'type' => 'transaction_cancelled']),
    ];

    foreach ($routes as $url) {
        $this->get($url)
            ->assertOk()
            ->assertDontSee('rekalkulasi historis terkontrol')
            ->assertDontSee('Transaksi tidak dapat disimpan karena tanggal yang dipilih');
    }

    expect([
        BarangMasuk::orderBy('id')->get()->toJson(),
        BarangKeluar::orderBy('id')->get()->toJson(),
        DB::table('barang_keluar_alokasis')->orderBy('id')->get()->toJson(),
        Barang::orderBy('id')->get()->toJson(),
        Supplier::orderBy('id')->get()->toJson(),
    ])->toBe($dbBefore);
});
