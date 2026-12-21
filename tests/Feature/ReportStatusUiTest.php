<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryStockService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $role = Role::where('name', 'Super Admin')->firstOrFail();
    $this->actor = User::factory()->create(['role_id' => $role->id, 'status' => 'active', 'name' => 'Kepala Gudang']);
    $this->actor->load('role');
    $this->actingAs($this->actor);
    $this->service = app(FifoInventoryService::class);
});

test('incoming report renders separated Status column, clean DD-MM-YYYY date, exact badges, filters, and PDF output', function () {
    Barang::whereKey('BRG-001')->update(['name' => 'Timbangan Analitik Laboratorium Presisi Tinggi Generasi Terbaru 5000g']);
    $active = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-01', 'hpp' => '1500000.00',
    ]);
    $cancelled = $this->service->receive([
        'barang_id' => 'BRG-002', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-002', 'supplier_name' => 'CV Bintang Sumber',
        'jumlah_barang' => 4, 'tanggal_masuk' => '2026-12-05', 'hpp' => '99999999.00',
    ]);
    $this->service->cancelIncoming($cancelled, 'Pembatalan uji laporan masuk', $this->actor->id);

    $response = $this->get(route('laporan.barang-masuk.index'))->assertOk();
    $html = $response->getContent();

    // Verify rightmost Status column, badges with Section 6 tokens, clean date cells without "(Dibatalkan)", original values preserved
    preg_match('/<table[^>]*>(.*?)<\/table>/s', $html, $table);
    preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $table[1], $headers);
    expect(count($headers[1]))->toBe(10);
    expect(trim(strip_tags($headers[1][9])))->toBe('Status');
    expect($headers[0][9])->toContain('text-center');

    expect($html)
        ->toContain('bg-[#DCFCE7] text-[#166534]')
        ->toContain('bg-[#FEE2E2] text-[#B91C1C]')
        ->toContain('01-12-2026')
        ->toContain('05-12-2026')
        ->toContain('Rp399.999.996') // 4 * 99,999,999 preserved intact for historical audit!
        ->not->toContain('05-12-2026 <span')
        ->not->toContain('(Dibatalkan)')
        ->not->toContain('Transaksi Aktif');

    // Status filter + search + date range combinations
    $this->get(route('laporan.barang-masuk.index', ['status' => 'active']))->assertOk()
        ->assertViewHas('entries', fn ($e) => $e->pluck('id')->all() === [$active->id]);
    $this->get(route('laporan.barang-masuk.index', ['status' => 'cancelled', 'start_date' => '05-12-2026']))->assertOk()
        ->assertViewHas('entries', fn ($e) => $e->pluck('id')->all() === [$cancelled->id]);
    $this->get(route('laporan.barang-masuk.index', ['status' => 'cancelled', 'q' => 'Timbangan Analitik']))->assertOk()
        ->assertSee('Data laporan barang masuk belum tersedia.');
    $this->getJson(route('laporan.barang-masuk.index', ['status' => 'corrected']))->assertUnprocessable();

    // PDF verification with DomPDF bounds
    $renderer = app('dompdf.wrapper');
    $bounds = [];
    $text = [];
    $renderer->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$bounds, &$text): void {
        if ($frame->get_node()->nodeName === '#text') {
            $t = trim($frame->get_node()->textContent);
            if ($t !== '') {
                $text[] = $t;
                $bounds[] = [$frame->get_position('x'), $frame->get_margin_width()];
            }
        }
    }]]);
    Pdf::shouldReceive('loadView')->once()->andReturnUsing(fn ($view, $data) => $renderer->loadView($view, $data));

    $pdfResponse = $this->get(route('laporan.barang-masuk.export'))->assertOk();
    expect($pdfResponse->getContent())->toStartWith('%PDF-');
    $pdfText = implode(' ', $text);
    expect($pdfText)->toContain('05-12-2026')->toContain('Dibatalkan')->toContain('Aktif')->not->toContain('(Dibatalkan)');
    $pageWidth = $renderer->getDomPDF()->getCanvas()->get_width();
    foreach ($bounds as [$left, $width]) {
        expect($left)->toBeGreaterThanOrEqual(0);
        expect($left + $width)->toBeLessThanOrEqual($pageWidth + 0.5);
    }
});

test('outgoing report separates Status column, distinguishes Dikoreksi/Dibatalkan/Aktif, preserves original HPP, and exports cleanly', function () {
    $b1 = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 20, 'tanggal_masuk' => '2026-12-01', 'hpp' => '1250000.00',
    ]);
    $correctedOrig = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 3, 'tanggal_keluar' => '2026-12-05',
    ]);
    $replacement = $this->service->correctOutgoing($correctedOrig, [
        'barang_id' => 'BRG-001', 'jumlah_keluar' => 5, 'tanggal_keluar' => '2026-12-05',
        'edit_reason' => 'Koreksi DO uji laporan',
    ], $this->actor->id);

    $cancelled = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2, 'tanggal_keluar' => '2026-12-08',
    ]);
    $this->service->cancelOutgoing($cancelled, 'Batal pengiriman uji laporan', $this->actor->id);

    $response = $this->get(route('laporan.barang-keluar.index'))->assertOk();
    $html = $response->getContent();

    preg_match('/<table[^>]*>(.*?)<\/table>/s', $html, $table);
    preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $table[1], $headers);
    expect(array_map(fn ($h) => trim(strip_tags($h)), $headers[1]))->toBe([
        'No', 'ID Barang Keluar', 'Pengguna', 'ID Barang', 'Nama Barang',
        'Jumlah Keluar', 'Tanggal Keluar', 'HPP per Unit', 'Total HPP', 'Status',
    ]);

    expect($html)
        ->toContain('bg-[#DCFCE7] text-[#166534]')
        ->toContain('bg-[#FEF3C7] text-[#92400E]')
        ->toContain('bg-[#FEE2E2] text-[#B91C1C]')
        ->toContain('Rp3.750.000') // correctedOrig original HPP (3 * 1.25M) preserved!
        ->toContain('Rp2.500.000') // cancelled original HPP (2 * 1.25M) preserved!
        ->toContain('Rp6.250.000') // active replacement HPP (5 * 1.25M)
        ->not->toContain('(Dibatalkan)')
        ->not->toContain('(Dikoreksi)');

    // Active summary must count ONLY $replacement (1 active row = 6.250.000), never double counting reversed rows!
    $response->assertViewHas('summary', fn (array $s) => $s['active_count'] === 1 && $s['cancelled_count'] === 2 && (float) $s['active_total'] === 6250000.0);

    // Independent filter states: active / corrected / cancelled
    $this->get(route('laporan.barang-keluar.index', ['status' => 'active']))->assertOk()
        ->assertViewHas('entries', fn ($e) => $e->pluck('id')->all() === [$replacement->id]);
    $this->get(route('laporan.barang-keluar.index', ['status' => 'corrected']))->assertOk()
        ->assertViewHas('entries', fn ($e) => $e->pluck('id')->all() === [$correctedOrig->id]);
    $this->get(route('laporan.barang-keluar.index', ['status' => 'cancelled']))->assertOk()
        ->assertViewHas('entries', fn ($e) => $e->pluck('id')->all() === [$cancelled->id]);

    // PDF matches table with clean dates and Status badges
    $renderer = app('dompdf.wrapper');
    $captured = null;
    Pdf::shouldReceive('loadView')->once()->andReturnUsing(function ($view, $data) use ($renderer, &$captured) {
        $captured = $data;

        return $renderer->loadView($view, $data);
    });
    $this->get(route('laporan.barang-keluar.export', ['status' => 'corrected']))->assertOk();
    expect($captured['headers'][8])->toBe('Status')
        ->and(count($captured['rows']))->toBe(1)
        ->and($captured['rows'][0][5])->toBe('05-12-2026')
        ->and($captured['rows'][0][7])->toBe('Rp3.750.000')
        ->and($captured['rows'][0][8])->toBe('Dikoreksi');
});

test('stock report remains strictly without Status or Status Stok columns in web, filter, and PDF, and preserves stock accuracy', function () {
    $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
    ]);
    $stockBefore = app(InventoryStockService::class)->rows()->keyBy('item_id')->toArray();

    $response = $this->get(route('laporan.stock.index'))->assertOk();
    $html = $response->getContent();

    preg_match('/<table[^>]*>(.*?)<\/table>/s', $html, $table);
    preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $table[1], $headers);
    $headerTexts = array_map(fn ($h) => trim(strip_tags($h)), $headers[1]);
    expect($headerTexts)->toBe([
        'No', 'ID Persediaan', 'ID Barang', 'Nama Barang', 'Persediaan', 'HPP rata-rata saldo', 'Nilai Persediaan',
    ])->and($html)
        ->not->toContain('Status Transaksi')
        ->not->toContain('Status Stok')
        ->not->toContain('bg-[#DCFCE7]')
        ->not->toContain('bg-[#FEE2E2]');

    $renderer = app('dompdf.wrapper');
    $captured = null;
    Pdf::shouldReceive('loadView')->once()->andReturnUsing(function ($view, $data) use ($renderer, &$captured) {
        $captured = $data;

        return $renderer->loadView($view, $data);
    });
    $this->get(route('laporan.stock.export'))->assertOk();
    expect($captured['headers'])->toBe([
        'ID Persediaan', 'ID Barang', 'Nama Barang', 'Stok', 'HPP rata-rata saldo', 'Nilai Persediaan',
    ]);
    expect(app(InventoryStockService::class)->rows()->keyBy('item_id')->toArray())->toBe($stockBefore);
});

test('all roles respect report permissions and empty states render cleanly', function () {
    // Empty data states render with colspan="10"
    $this->get(route('laporan.barang-masuk.index'))->assertOk()->assertSee('colspan="10"', false);
    $this->get(route('laporan.barang-keluar.index'))->assertOk()->assertSee('colspan="10"', false);

    // Every built-in role with laporan read permission (Super Admin, Admin Gudang, Petugas Gudang, Viewer) can access reports & exports read-only
    foreach (['Super Admin', 'Admin Gudang', 'Petugas Gudang', 'Viewer'] as $roleName) {
        $u = User::factory()->create(['role_id' => Role::where('name', $roleName)->firstOrFail()->id, 'status' => 'active'])->load('role');
        $this->actingAs($u);
        $this->get(route('laporan.barang-masuk.index'))->assertOk()->assertDontSee('Batalkan Transaksi')->assertDontSee('Edit Transaksi');
        $this->get(route('laporan.barang-keluar.index'))->assertOk()->assertDontSee('Batalkan Transaksi')->assertDontSee('Edit Transaksi');
        $this->get(route('laporan.stock.index'))->assertOk();
    }

    // Role without laporan permission gets 403 on index and export
    $restrictedRole = Role::create(['name' => 'No Report Access', 'permissions' => Role::emptyPermissions()]);
    $restrictedUser = User::factory()->create(['role_id' => $restrictedRole->id, 'status' => 'active'])->load('role');
    $this->actingAs($restrictedUser);
    foreach (['laporan.barang-masuk.index', 'laporan.barang-masuk.export', 'laporan.barang-keluar.index', 'laporan.barang-keluar.export', 'laporan.stock.index', 'laporan.stock.export'] as $routeName) {
        $this->get(route($routeName))->assertForbidden();
    }
});
