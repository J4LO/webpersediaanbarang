<?php

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Role;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\InventoryStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->actor = User::factory()->create([
        'role_id' => Role::where('name', 'Super Admin')->firstOrFail()->id,
        'status' => 'active',
    ])->load('role');
    $this->actingAs($this->actor);
    $this->service = app(FifoInventoryService::class);

    $this->pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
    $this->makeUpload = fn (string $name = 'evidence.png') => UploadedFile::fake()->createWithContent($name, $this->pngBytes);
});

test('authorized users can preview incoming and outgoing evidence inline without 403 and edit views use modal routes', function () {
    $inPath = ($this->makeUpload)('masuk.png')->store('bukti-masuk', 'public');
    $outPath = ($this->makeUpload)('keluar.png')->store('bukti-keluar', 'public');

    $bm = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 10, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
        'bukti_masuk_path' => $inPath,
    ]);
    $bk = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 4, 'tanggal_keluar' => '2026-12-05',
        'bukti_keluar_path' => $outPath,
    ]);

    // Authenticated preview route returns 200 inline image for incoming & outgoing (all permitted roles)
    foreach (['Super Admin', 'Admin Gudang', 'Petugas Gudang', 'Viewer'] as $roleName) {
        $roleUser = User::factory()->create([
            'role_id' => Role::where('name', $roleName)->firstOrFail()->id,
            'status' => 'active',
        ])->load('role');
        $this->actingAs($roleUser);

        $inResp = $this->get(route('barang-masuk.bukti', $bm));
        $inResp->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($inResp->headers->get('Content-Disposition'))->toContain('inline');

        $outResp = $this->get(route('barang-keluar.bukti', $bk));
        $outResp->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($outResp->headers->get('Content-Disposition'))->toContain('inline');
    }

    // Back as Super Admin: Edit forms use authenticated route + modal, never raw storage URL or target="_blank"
    $this->actingAs($this->actor);
    $bmUnused = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-06', 'hpp' => '110000.00',
        'bukti_masuk_path' => $inPath,
    ]);

    $this->get(route('barang-masuk.edit', $bmUnused))->assertOk()
        ->assertSee(route('barang-masuk.bukti', $bmUnused), false)
        ->assertSee('Lihat Bukti')
        ->assertSee('Bukti Barang Masuk')
        ->assertDontSee('/storage/bukti-masuk/', false)
        ->assertDontSee('target="_blank"', false);

    $this->get(route('barang-keluar.edit', $bk))->assertOk()
        ->assertSee(route('barang-keluar.bukti', $bk), false)
        ->assertSee('Lihat Bukti')
        ->assertSee('Bukti Barang Keluar')
        ->assertDontSee('/storage/bukti-keluar/', false)
        ->assertDontSee('target="_blank"', false);
});

test('edit preserves existing proof when omitted, retains audit history when replaced, and handles rollback', function () {
    $originalPath = ($this->makeUpload)('original.png')->store('bukti-masuk', 'public');
    $bm = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 8, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
        'bukti_masuk_path' => $originalPath,
    ]);

    // 1. Edit without replacing file retains old path & file
    $this->put(route('barang-masuk.update', $bm), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '01-12-2026', 'jumlah_barang' => 10, 'hpp' => '100000.00',
        'edit_reason' => 'Edit kuantitas tanpa ganti bukti',
    ])->assertRedirect(route('barang-masuk.index'));

    $bm->refresh();
    expect($bm->bukti_masuk_path)->toBe($originalPath);
    Storage::disk('public')->assertExists($originalPath);
    $this->get(route('barang-masuk.bukti', $bm))->assertOk();

    // 2. Edit WITH new file updates path, serves new proof, and keeps old proof file on disk
    $replacementFile = ($this->makeUpload)('replacement.png');
    $this->put(route('barang-masuk.update', $bm), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '01-12-2026', 'jumlah_barang' => 10, 'hpp' => '100000.00',
        'edit_reason' => 'Ganti foto faktur lebih jelas',
        'bukti_masuk' => $replacementFile,
    ])->assertRedirect(route('barang-masuk.index'));

    $bm->refresh();
    expect($bm->bukti_masuk_path)->not->toBe($originalPath);
    Storage::disk('public')->assertExists($originalPath);
    Storage::disk('public')->assertExists($bm->bukti_masuk_path);
    $this->get(route('barang-masuk.bukti', $bm))->assertOk()->assertHeader('Content-Type', 'image/png');

    // 3. Failed transaction rolls back new uploaded file without leaving orphan or corrupting DB reference
    $bk = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2, 'tanggal_keluar' => '2026-12-05',
        'bukti_keluar_path' => ($this->makeUpload)('out.png')->store('bukti-keluar', 'public'),
    ]);
    $beforeOutFiles = Storage::disk('public')->files('bukti-keluar');
    $this->putJson(route('barang-keluar.update', $bk), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001',
        'tanggal_keluar' => '05-12-2026',
        'jumlah_keluar' => 999, // insufficient stock -> rollback!
        'edit_reason' => 'Uji gagal stok saat unggah bukti baru',
        'bukti_keluar' => ($this->makeUpload)('should-cleanup.png'),
    ])->assertUnprocessable();

    expect(Storage::disk('public')->files('bukti-keluar'))->toBe($beforeOutFiles);
    expect(app(InventoryStockService::class)->rows()->firstWhere('item_id', 'BRG-001')['stock'])->toBe(8);
});

test('missing file, missing db evidence, path traversal, invalid mime, oversized file, and unauthorized access fail safely', function () {
    // 1. Transaction without DB evidence
    $bmNoProof = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-01', 'hpp' => '100000.00',
        'bukti_masuk_path' => null,
    ]);
    $this->get(route('barang-masuk.edit', $bmNoProof))->assertOk()->assertSee('Belum ada bukti transaksi.');
    $this->getJson(route('barang-masuk.bukti', $bmNoProof))->assertNotFound()->assertJsonPath('message', 'Belum ada bukti transaksi.');

    // 2. DB path exists, physical disk file missing
    $bmMissingFile = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-02', 'hpp' => '100000.00',
        'bukti_masuk_path' => 'bukti-masuk/deleted-on-disk.jpg',
    ]);
    $this->getJson(route('barang-masuk.bukti', $bmMissingFile))->assertNotFound()->assertJsonPath('message', 'File bukti transaksi tidak ditemukan.');

    // 3. Path traversal or wrong folder blocked with 403 and no filesystem path disclosure
    $bmTraversal = $this->service->receive([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'supplier_id' => 'SUP-001', 'supplier_name' => 'PT Atlas Niaga',
        'jumlah_barang' => 5, 'tanggal_masuk' => '2026-12-03', 'hpp' => '100000.00',
        'bukti_masuk_path' => '../../.env',
    ]);
    $traversalResp = $this->getJson(route('barang-masuk.bukti', $bmTraversal))->assertForbidden();
    expect($traversalResp->json('message'))->toBe('Path bukti transaksi tidak valid.')
        ->not->toContain('C:')->not->toContain('storage/app');

    // 4. Spoofed MIME (text payload named fake.jpg) and oversized > 2MB upload rejected by backend
    $spoofed = UploadedFile::fake()->createWithContent('fake.jpg', 'not an image at all');
    $this->putJson(route('barang-masuk.update', $bmNoProof), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '01-12-2026', 'jumlah_barang' => 5, 'hpp' => '100000.00',
        'edit_reason' => 'Uji file spoofed',
        'bukti_masuk' => $spoofed,
    ])->assertUnprocessable()->assertJsonValidationErrors('bukti_masuk');

    $oversized = UploadedFile::fake()->createWithContent('huge.png', $this->pngBytes.str_repeat("\0", 2100000));
    $this->putJson(route('barang-masuk.update', $bmNoProof), [
        'idempotency_key' => (string) Str::uuid(),
        'barang_id' => 'BRG-001', 'supplier_id' => 'SUP-001',
        'tanggal_masuk' => '01-12-2026', 'jumlah_barang' => 5, 'hpp' => '100000.00',
        'edit_reason' => 'Uji ukuran > 2MB',
        'bukti_masuk' => $oversized,
    ])->assertUnprocessable()->assertJsonValidationErrors('bukti_masuk');

    // 5. Cross-module role & no-permission role & unauthenticated denied
    $validPath = ($this->makeUpload)('valid.png')->store('bukti-keluar', 'public');
    $bk = $this->service->issue([
        'barang_id' => 'BRG-001', 'pengguna_id' => $this->actor->id,
        'jumlah_keluar' => 2, 'tanggal_keluar' => '2026-12-05',
        'bukti_keluar_path' => $validPath,
    ]);

    // Role with barang_masuk only cannot access barang_keluar proof
    $inOnlyPerms = Role::emptyPermissions();
    $inOnlyPerms['barang_masuk']['read'] = true;
    $inOnlyRole = Role::create(['name' => 'Incoming Only Role', 'permissions' => $inOnlyPerms]);
    $inOnlyUser = User::factory()->create(['role_id' => $inOnlyRole->id, 'status' => 'active'])->load('role');

    $this->actingAs($inOnlyUser)->get(route('barang-keluar.bukti', $bk))->assertForbidden();

    // Unauthenticated guest cannot access protected preview route nor public /storage fallback
    auth()->logout();
    $this->get(route('barang-keluar.bukti', $bk))->assertRedirect(route('login'));
    $this->get('/storage/' . $validPath)->assertForbidden();
});
