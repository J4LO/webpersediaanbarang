<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\User;
use App\Services\FifoInventoryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $role = Role::create(['name' => 'Filter auditor', 'permissions' => Role::fullPermissions()]);
    $this->actor = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
    $this->other = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
    $this->actingAs($this->actor);
    Barang::whereKey('BRG-001')->update(['name' => 'ReportProbe Alpha', 'category' => 'Filter A', 'minimum_stock' => 5]);
    Barang::whereKey('BRG-002')->update(['name' => 'ReportProbe Beta', 'category' => 'Filter B', 'minimum_stock' => 0]);
    $service = app(FifoInventoryService::class);
    $this->inA = $service->receive(['barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001', 'supplier_name' => 'First',
        'jumlah_barang' => 10, 'hpp' => '1.25', 'tanggal_masuk' => '2026-12-01']);
    $this->inB = $service->receive(['barang_id' => 'BRG-002', 'pengguna_id' => $this->other->id, 'supplier_id' => 'SUP-002', 'supplier_name' => 'Second',
        'jumlah_barang' => 10, 'hpp' => '2.50', 'tanggal_masuk' => '2026-12-05']);
    $this->outA = $service->issue(['barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id, 'jumlah_keluar' => 3, 'tanggal_keluar' => '2026-12-10']);
    $service->reverse($this->outA, $this->actor->id);
    $this->outB = $service->issue(['barang_id' => 'BRG-002', 'pengguna_id' => $this->other->id, 'jumlah_keluar' => 10, 'tanggal_keluar' => '2026-12-11']);
});

test('incoming filters combine inclusive dates item actor supplier and search', function () {
    $filters = ['start_date' => '01-12-2026', 'end_date' => '2026-12-01', 'barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001', 'pengguna_id' => $this->actor->id, 'q' => 'ReportProbe'];
    $response = $this->get(route('laporan.barang-masuk.index', $filters))->assertOk();
    expect($response->viewData('entries')->pluck('id')->all())->toBe([$this->inA->id]);
    expect($response->viewData('filters')['start_date'])->toBe('2026-12-01');
    $response = $this->get(route('laporan.barang-masuk.index', array_replace($filters, ['supplier_id' => 'SUP-002'])))->assertOk();
    expect($response->viewData('entries')->total())->toBe(0);
    $response = $this->get(route('laporan.barang-masuk.index', ['end_date' => '30-11-2026']))->assertOk();
    expect($response->viewData('entries')->total())->toBe(0);
});

test('outgoing filters preserve cancelled history and do not change the ledger', function () {
    $before = [BarangMasuk::all()->toJson(), BarangKeluar::all()->toJson(), DB::table('barang_keluar_alokasis')->get()->toJson()];
    foreach (['active' => [$this->outB->id], 'cancelled' => [$this->outA->id], 'all' => [$this->outB->id, $this->outA->id]] as $status => $ids) {
        $response = $this->get(route('laporan.barang-keluar.index', ['status' => $status]))->assertOk();
        expect($response->viewData('entries')->pluck('id')->all())->toBe($ids);
    }
    $response = $this->get(route('laporan.barang-keluar.index', ['start_date' => '11-12-2026', 'end_date' => '11-12-2026', 'pengguna_id' => $this->other->id, 'barang_id' => 'BRG-002']))->assertOk();
    expect($response->viewData('entries')->pluck('id')->all())->toBe([$this->outB->id]);
    expect([BarangMasuk::all()->toJson(), BarangKeluar::all()->toJson(), DB::table('barang_keluar_alokasis')->get()->toJson()])->toBe($before);
});

test('stock filters use category current quantity and minimum threshold', function () {
    foreach (['available' => ['BRG-001'], 'empty' => ['BRG-002'], 'low' => []] as $state => $ids) {
        $response = $this->get(route('laporan.stock.index', ['q' => 'ReportProbe', 'stock_state' => $state]))->assertOk();
        expect($response->viewData('stocks')->pluck('item_id')->all())->toBe($ids);
    }
    Barang::whereKey('BRG-001')->update(['minimum_stock' => 10]);
    $response = $this->get(route('laporan.stock.index', ['category' => 'Filter A', 'stock_state' => 'low']))->assertOk();
    expect($response->viewData('stocks')->pluck('item_id')->all())->toBe(['BRG-001']);
    $response = $this->get(route('laporan.stock.index', ['category' => 'Filter B', 'barang_id' => 'BRG-001']))->assertOk();
    expect($response->viewData('stocks')->total())->toBe(0);
});

test('invalid report dates and filter values fail at tables and exports', function (string $endpoint) {
    foreach ([
        ['start_date' => '31-02-2026'],
        ['start_date' => '12-12-2026', 'end_date' => '01-12-2026'],
        ['barang_id' => 'missing'],
        ['status' => 'deleted'],
    ] as $filters) {
        $this->getJson('/laporan/'.$endpoint.'?'.http_build_query($filters))->assertUnprocessable();
    }
})->with(['barang-masuk', 'barang-keluar', 'barang-masuk/export', 'barang-keluar/export']);

test('filtered pagination and export keep every selected filter', function () {
    $service = app(FifoInventoryService::class);
    for ($i = 0; $i < 11; $i++) {
        $service->receive(['barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001', 'supplier_name' => 'First',
            'jumlah_barang' => 1, 'hpp' => '1.25', 'tanggal_masuk' => '2026-12-12']);
    }
    $response = $this->get(route('laporan.barang-masuk.index', ['start_date' => '12-12-2026', 'barang_id' => 'BRG-001', 'status' => 'active', 'q' => 'ReportProbe']))->assertOk();
    expect($response->viewData('entries')->total())->toBe(11)
        ->and($response->viewData('entries')->nextPageUrl())->toContain('barang_id=BRG-001', 'status=active', 'start_date=', 'q=ReportProbe');
    $response->assertSee('start_date=2026-12-12', false);
});

test('filtered PDF content matches the chosen table rows', function (string $kind) {
    $text = [];
    $renderer = app('dompdf.wrapper');
    $renderer->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$text): void {
        if ($frame->get_node()->nodeName === '#text') {
            $text[] = trim($frame->get_node()->textContent);
        }
    }]]);
    Pdf::shouldReceive('loadView')->once()->andReturnUsing(fn ($view, $data) => $renderer->loadView($view, $data));
    $params = ['barang_id' => 'BRG-001'];
    if ($kind === 'barang-keluar') {
        $params['status'] = 'cancelled';
    }
    $response = $this->get('/laporan/'.$kind.'/export?'.http_build_query($params))->assertOk();
    expect($response->getContent())->toStartWith('%PDF-');
    $rendered = implode(' ', $text);
    expect($rendered)->toContain('ReportProbe Alpha')->not->toContain('ReportProbe Beta');
    if ($kind === 'barang-keluar') {
        expect($rendered)->toContain('Dibatalkan');
    }
})->with(['barang-masuk', 'barang-keluar', 'stock']);
