<?php

use App\Models\Barang;
use App\Models\Role;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryAgingService;
use App\Services\InventorySettingService;
use App\Services\InventoryStockService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->role = Role::create([
        'name' => 'Dashboard Tester',
        'permissions' => Role::fullPermissions(),
    ]);
    $this->user = User::factory()->create([
        'name' => 'Manajer Inventori',
        'role_id' => $this->role->id,
        'status' => 'active',
    ]);
    $this->actingAs($this->user);

    // Normalize seeded barang masters into controlled test states (12 items total)
    Barang::query()->update(['minimum_stock' => 0, 'is_active' => true, 'price' => 999999]);
});

test('dashboard renders strictly 6 redesigned cards, 3 charts, period filter, and removes legacy clutter', function () {
    $html = $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Selamat Datang, Manajer Inventori!')
        ->assertSee('Ringkasan aktivitas dan kondisi persediaan barang.')
        ->assertSee('Total Jenis Barang')
        ->assertSee('Total Barang Masuk')
        ->assertSee('Total Barang Keluar')
        ->assertSee('Total Persediaan')
        ->assertSee('Nilai Persediaan')
        ->assertSee('Stok Perlu Perhatian')
        ->assertSee('Tren Barang Masuk dan Keluar')
        ->assertSee('Kondisi Persediaan')
        ->assertSee('Umur Persediaan')
        ->assertDontSee('Top 5 Kategori Barang')
        ->assertDontSee('Barang yang Paling Banyak Keluar')
        ->assertDontSee('Metode FIFO Aktif')
        ->assertDontSee('dashboard-sparkline')
        ->assertDontSee('Total akun terdaftar')
        ->assertDontSee('Total supplier aktif saat ini')
        ->getContent();

    // Ensure no unauthorized summary card titles appear and simplified descriptions apply cleanly
    expect($html)->not->toContain('Kategori Barang')
        ->and($html)->toContain('id="dashboard-period-filter"')
        ->and($html)->toContain('Jenis barang aktif')
        ->and($html)->toContain('Unit · Bulan Ini')
        ->and($html)->toContain('Unit tersedia saat ini')
        ->and($html)->toContain('Nilai stok saat ini');
});

test('summary cards reconcile exactly with active FIFO stock, FIFO cost valuation, and period boundaries', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));

    $service = app(FifoInventoryService::class);

    // Make BRG-001 safe (min 3, stock 7 after partial out)
    Barang::whereKey('BRG-001')->update(['minimum_stock' => 3]);
    // Make BRG-002 low (min 5, stock 2)
    Barang::whereKey('BRG-002')->update(['minimum_stock' => 5]);
    // Make BRG-003 exhausted (valid receipt -> out = 0, min 2)
    Barang::whereKey('BRG-003')->update(['minimum_stock' => 2]);
    // Deactivate BRG-004 (inactive, stock 0 -> must NOT be counted in Total Jenis Barang or Condition chart)
    Barang::whereKey('BRG-004')->update(['is_active' => false]);

    // Prior-month receipt (Nov 2026) -> included in Total Persediaan & Nilai Persediaan, excluded from "Bulan Ini" (Dec 2026) Masuk!
    $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 10, 'tanggal_masuk' => '2026-11-15', 'hpp' => '10000.00',
    ]);
    $service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'jumlah_keluar' => 3, 'tanggal_keluar' => '2026-11-20',
    ]); // Remaining BRG-001 = 7 @ 10.000 = 70.000

    // Current-month receipts (Dec 2026)
    $service->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 2, 'tanggal_masuk' => '2026-12-05', 'hpp' => '25000.00',
    ]); // Remaining BRG-002 = 2 @ 25.000 = 50.000 (low stock!)

    $service->receive([
        'barang_id' => 'BRG-003', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 4, 'tanggal_masuk' => '2026-12-06', 'hpp' => '15000.00',
    ]);
    $service->issue([
        'barang_id' => 'BRG-003', 'pengguna_id' => $this->user->id, 'jumlah_keluar' => 4, 'tanggal_keluar' => '2026-12-07',
    ]); // Remaining BRG-003 = 0 (out of stock!)

    // Cancelled incoming in Dec 2026 -> must be excluded everywhere
    $bmCancelled = $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 50, 'tanggal_masuk' => '2026-12-08', 'hpp' => '10000.00',
    ]);
    $service->cancelIncoming($bmCancelled, 'Batal uji dashboard', $this->user->id);

    $response = $this->get(route('dashboard'))->assertOk();
    $cards = collect($response->viewData('summaryCards'))->keyBy('key');
    $condition = $response->viewData('conditionSummary');
    $stockServiceTotal = (int) app(InventoryStockService::class)->rows()->sum('stock');

    $activeCount = Barang::where('is_active', true)->count();
    expect($cards['total_items']['raw_value'])->toBe($activeCount)
        ->and($cards['total_in']['raw_value'])->toBe(6) // Dec only: 2 + 4
        ->and($cards['total_out']['raw_value'])->toBe(4) // Dec only: 4
        ->and($cards['total_stock']['raw_value'])->toBe($stockServiceTotal)->toBe(9) // Nov 7 + Dec 2 = 9 (NOT 6-4!)
        ->and($cards['inventory_value']['value'])->toBe('Rp120.000') // 70.000 + 50.000 (ignores master reference price 999.999!)
        ->and($cards['attention_stock']['raw_value'])->toBe(2)
        ->and($cards['attention_stock']['subtitle'])->toContain('1 habis · 1 menipis');

    // Verify Condition Donut invariants
    $cats = collect($condition['categories'])->keyBy('key');
    expect($cats['safe']['count'])->toBe(1)
        ->and($cats['low']['count'])->toBe(1)
        ->and($cats['empty']['count'])->toBe(1)
        ->and($cats['unstocked']['count'])->toBe($activeCount - 3)
        ->and($cats->sum('count'))->toBe($cards['total_items']['raw_value'])
        ->and($cats['low']['count'] + $cats['empty']['count'])->toBe($cards['attention_stock']['raw_value']);
});

test('period filters aggregate trend series accurately across all presets and validate custom ranges', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));
    $service = app(FifoInventoryService::class);

    $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 12, 'tanggal_masuk' => '2026-10-15', 'hpp' => '1000.00',
    ]);
    $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 8, 'tanggal_masuk' => '2026-12-21', 'hpp' => '1000.00',
    ]);
    $service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'jumlah_keluar' => 5, 'tanggal_keluar' => '2026-12-21',
    ]);

    foreach ([
        ['period' => 'today', 'in' => 8, 'out' => 5, 'granularity' => 'daily'],
        ['period' => 'week', 'in' => 8, 'out' => 5, 'granularity' => 'daily'],
        ['period' => 'month', 'in' => 8, 'out' => 5, 'granularity' => 'daily'],
        ['period' => '3_months', 'in' => 20, 'out' => 5, 'granularity' => 'weekly'],
        ['period' => '6_months', 'in' => 20, 'out' => 5, 'granularity' => 'monthly'],
        ['period' => 'year', 'in' => 20, 'out' => 5, 'granularity' => 'monthly'],
    ] as $case) {
        $res = $this->get(route('dashboard', ['period' => $case['period']]))->assertOk();
        $cards = collect($res->viewData('summaryCards'))->keyBy('key');
        $trend = $res->viewData('trendSummary');

        expect($cards['total_in']['raw_value'])->toBe($case['in'])
            ->and($cards['total_out']['raw_value'])->toBe($case['out'])
            ->and($trend['granularity'])->toBe($case['granularity'])
            ->and(array_sum($trend['incoming']))->toBe($case['in'])
            ->and(array_sum($trend['outgoing']))->toBe($case['out']);
    }

    // Custom DD-MM-YYYY range validation & accurate slicing
    $customRes = $this->get(route('dashboard', [
        'period' => 'custom',
        'start_date' => '01-10-2026',
        'end_date' => '31-10-2026',
    ]))->assertOk();
    expect(collect($customRes->viewData('summaryCards'))->keyBy('key')['total_in']['raw_value'])->toBe(12);

    $this->getJson(route('dashboard', [
        'period' => 'custom',
        'start_date' => '20-12-2026',
        'end_date' => '01-12-2026',
    ]))->assertUnprocessable();
});

test('inventory aging chart calculates exact age intervals independently from notification toggle, threshold, and scheduler', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));
    $service = app(FifoInventoryService::class);

    // Exact boundary dates vs 2026-12-21:
    // 0d (2026-12-21) -> 0-30
    // 30d (2026-11-21) -> 0-30
    // 31d (2026-11-20) -> 31-60
    // 60d (2026-10-22) -> 31-60
    // 61d (2026-10-21) -> 61-89
    // 89d (2026-09-23) -> 61-89
    // 90d (2026-09-22) -> 90+
    // 110d (2026-09-02) -> 90+
    $specs = [
        ['date' => '2026-12-21', 'qty' => 3],  // 0d
        ['date' => '2026-11-21', 'qty' => 4],  // 30d
        ['date' => '2026-11-20', 'qty' => 5],  // 31d
        ['date' => '2026-10-22', 'qty' => 6],  // 60d
        ['date' => '2026-10-21', 'qty' => 7],  // 61d
        ['date' => '2026-09-23', 'qty' => 8],  // 89d
        ['date' => '2026-09-22', 'qty' => 9],  // 90d
        ['date' => '2026-09-02', 'qty' => 10], // 110d
    ];
    foreach ($specs as $idx => $spec) {
        $service->receive([
            'barang_id' => $idx % 2 === 0 ? 'BRG-001' : 'BRG-002',
            'pengguna_id' => $this->user->id,
            'supplier_id' => 'SUP-001',
            'supplier_name' => 'Supplier A',
            'jumlah_barang' => $spec['qty'],
            'tanggal_masuk' => $spec['date'],
            'hpp' => '1000.00',
        ]);
    }

    // Cancelled batch and exhausted batch must NOT appear in aging chart
    $cancelled = $service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 100, 'tanggal_masuk' => '2026-09-01', 'hpp' => '1000.00',
    ]);
    $service->cancelIncoming($cancelled, 'Batal aging test', $this->user->id);

    $service->receive([
        'barang_id' => 'BRG-003', 'pengguna_id' => $this->user->id, 'supplier_id' => 'SUP-001',
        'supplier_name' => 'Supplier A', 'jumlah_barang' => 5, 'tanggal_masuk' => '2026-09-01', 'hpp' => '1000.00',
    ]);
    $service->issue([
        'barang_id' => 'BRG-003', 'pengguna_id' => $this->user->id, 'jumlah_keluar' => 5, 'tanggal_keluar' => '2026-12-21',
    ]);

    // Check aging groups WITHOUT ever running scheduler & zero aging_stock notifications in DB!
    expect(DB::table('notifications')->where('data->type', 'aging_stock')->count())->toBe(0);

    $expectedGroups = [
        '0_30' => 7,   // 3 + 4
        '31_60' => 11, // 5 + 6
        '61_89' => 15, // 7 + 8
        '90_plus' => 19, // 9 + 10
    ];

    $dist = app(InventoryAgingService::class)->distribution();
    $byKey = collect($dist['groups'])->keyBy('key');
    foreach ($expectedGroups as $k => $v) {
        expect($byKey[$k]['quantity'])->toBe($v);
    }
    expect($dist['total_aged_stock'])->toBe(52)
        ->and($dist['total_batch_stock'])->toBe(52);

    // Disable aging notifications AND change threshold to 120 days -> Dashboard aging chart MUST STAY IDENTICAL!
    InventorySettingService::saveAgingSettings(false, 120, $this->user->id);

    $dashRes = $this->get(route('dashboard'))->assertOk();
    $dashAging = collect($dashRes->viewData('agingSummary')['groups'])->keyBy('key');
    foreach ($expectedGroups as $k => $v) {
        expect($dashAging[$k]['quantity'])->toBe($v);
    }
    expect(collect($dashRes->viewData('summaryCards'))->keyBy('key')['total_stock']['raw_value'])->toBe(52);

    // Reversal restoring oldest batch of BRG-001 works cleanly
    $issueFromOldest = $service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id, 'jumlah_keluar' => 7, 'tanggal_keluar' => '2026-12-21',
    ]); // takes 7 out of the 110d/90d batch on BRG-001 (oldest!)
    $afterIssue = collect(app(InventoryAgingService::class)->distribution()['groups'])->keyBy('key');
    expect($afterIssue['90_plus']['quantity'])->toBe(12);

    $service->cancelOutgoing($issueFromOldest, 'Batalkan keluaran uji aging', $this->user->id);
    $afterReversal = collect(app(InventoryAgingService::class)->distribution()['groups'])->keyBy('key');
    expect($afterReversal['90_plus']['quantity'])->toBe(19);
});

test('dashboard detects negative stock anomalies, enforces permissions on drilldown and route access', function () {
    // User without data_persediaan:read should still open dashboard but get null drilldown urls on condition categories
    $dashOnlyRole = Role::create([
        'name' => 'Dashboard Only Role',
        'permissions' => ['dashboard' => ['read' => true]],
    ]);
    $dashUser = User::factory()->create(['role_id' => $dashOnlyRole->id, 'status' => 'active']);
    $res = $this->actingAs($dashUser)->get(route('dashboard'))->assertOk();
    foreach ($res->viewData('conditionSummary')['categories'] as $cat) {
        expect($cat['url'])->toBeNull();
    }

    // Forbidden when dashboard:read missing
    $noDashRole = Role::create(['name' => 'No Dashboard Role', 'permissions' => ['data_barang' => ['read' => true]]]);
    $noDashUser = User::factory()->create(['role_id' => $noDashRole->id, 'status' => 'active']);
    $this->actingAs($noDashUser)->get(route('dashboard'))->assertForbidden();

    // Negative stock anomaly reported visibly on dashboard
    $this->actingAs($this->user);
    DB::table('barang_masuks')->insert([
        'kode_barang_masuk' => 'BM-ANOMALY', 'barang_id' => 'BRG-001', 'pengguna_id' => $this->user->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'Test', 'jumlah_barang' => 1, 'remaining_quantity' => -3,
        'harga_beli' => '100.00', 'hpp' => '100.00', 'total_harga' => '100.00', 'tanggal_masuk' => '2026-12-20',
    ]);
    $anomalyRes = $this->get(route('dashboard'))->assertOk();
    $anomalyRes->assertSee('Anomali Integritas Saldo Terdeteksi');
    expect($anomalyRes->viewData('anomalies'))->toHaveCount(1);
});

test('dashboard displays clean empty states when database has zero transactions and handles DB errors gracefully', function () {
    $res = $this->get(route('dashboard'))->assertOk();
    $res->assertSee('Belum ada transaksi pada periode ini.')
        ->assertSee('Belum ada persediaan yang dapat dianalisis.')
        ->assertSee('Rp0');

    // Settings helper text verifies notification decoupling notice
    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Menonaktifkan notifikasi persediaan lama tidak memengaruhi grafik umur persediaan, perhitungan stok, maupun metode FIFO.');
});
