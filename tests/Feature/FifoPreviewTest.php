<?php

use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\User;
use App\Services\FifoInventoryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $role = Role::create(['name' => 'Preview writer', 'permissions' => Role::fullPermissions()]);
    $this->actor = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
    $this->actingAs($this->actor);
    Storage::fake('public');
    $this->fifo = app(FifoInventoryService::class);
    foreach (['2026-12-01' => '30000', '2026-12-05' => '35000', '2026-12-10' => '40000', '2026-12-20' => '50000'] as $date => $cost) {
        $this->fifo->receive(['barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id, 'supplier_id' => 'SUP-001',
            'supplier_name' => 'Supplier', 'jumlah_barang' => 10, 'hpp' => $cost, 'tanggal_masuk' => $date]);
    }
    $this->params = ['barang_id' => 'BRG-001', 'jumlah_keluar' => 15, 'tanggal_keluar' => '11-12-2026'];
});

test('preview shares exact multibatch costing with posting and makes no writes', function () {
    $before = [];
    foreach (['barang_masuks', 'barang_keluars', 'barang_keluar_alokasis', 'notifications', 'inventory_posting_requests', 'inventory_stock_episodes'] as $table) {
        $before[$table] = DB::table($table)->get()->toJson();
    }
    $response = $this->getJson(route('barang-keluar.preview', $this->params))->assertOk()
        ->assertHeader('cache-control', 'no-store, private')
        ->assertJsonPath('available', 30)->assertJsonPath('quantity', 15)
        ->assertJsonPath('unit_hpp', 'Rp31.666,67')->assertJsonPath('total_hpp', 'Rp475.000')
        ->assertJsonPath('allocations.0.quantity', 10)->assertJsonPath('allocations.1.quantity', 5)
        ->assertJsonPath('allocations.0.date', '01-12-2026')->assertJsonCount(2, 'allocations');
    foreach ($before as $table => $rows) {
        expect(DB::table($table)->get()->toJson())->toBe($rows);
    }
    $posted = $this->fifo->issue($this->params + ['pengguna_id' => $this->actor->id]);
    expect($posted->hpp)->toBe('31666.67')->and($posted->total_hpp)->toBe('475000.00')
        ->and($posted->alokasis->pluck('quantity')->all())->toBe($response->json('allocations.*.quantity'));
});

test('preview validates shortage dates readiness and authentication', function () {
    foreach ([
        ['jumlah_keluar' => 31], ['jumlah_keluar' => 0], ['jumlah_keluar' => -1],
        ['jumlah_keluar' => '1.5'], ['tanggal_keluar' => '31-02-2026'], ['barang_id' => 'absent'],
    ] as $invalid) {
        $this->getJson(route('barang-keluar.preview', array_replace($this->params, $invalid)))->assertUnprocessable();
    }
    $this->fifo->issue(array_replace($this->params, ['jumlah_keluar' => 1, 'pengguna_id' => $this->actor->id]));
    $this->getJson(route('barang-keluar.preview', array_replace($this->params, ['tanggal_keluar' => '10-12-2026'])))->assertUnprocessable();
    BarangMasuk::query()->first()->update(['remaining_quantity' => null]);
    $this->getJson(route('barang-keluar.preview', $this->params))->assertUnprocessable();
    $this->get('/barang-keluar/create')->assertOk()->assertSee('Estimasi HPP FIFO');
    $this->post('/logout');
    $this->getJson(route('barang-keluar.preview', $this->params))->assertUnauthorized();
});

test('preview permission follows create permission even for a reader', function () {
    $permissions = Role::emptyPermissions();
    $permissions['barang_keluar']['read'] = true;
    $role = Role::create(['name' => 'Preview reader', 'permissions' => $permissions]);
    $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
    $this->actingAs($user)->getJson(route('barang-keluar.preview', $this->params))->assertForbidden();
});

test('posting recalculates after inventory changes following a preview', function () {
    $this->getJson(route('barang-keluar.preview', $this->params))->assertJsonPath('total_hpp', 'Rp475.000');
    $this->fifo->issue(array_replace($this->params, ['jumlah_keluar' => 10, 'pengguna_id' => $this->actor->id]));
    $image = UploadedFile::fake()->createWithContent('proof.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    $this->post('/barang-keluar', $this->params + ['hpp' => '31666.67', 'total_hpp' => '475000', 'bukti_keluar' => $image, 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
    expect(BarangKeluar::latest('id')->first()->total_hpp)->toBe('550000.00');
    $this->getJson(route('barang-keluar.preview', $this->params))->assertUnprocessable();
});
