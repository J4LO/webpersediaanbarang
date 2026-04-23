<?php

namespace App\Http\Controllers;

use App\Models\BarangMasuk;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BarangMasukController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $entries = BarangMasuk::query()
            ->with('pengguna:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_masuk', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('supplier_id', 'like', "%{$search}%")
                        ->orWhere('supplier_name', 'like', "%{$search}%")
                        ->orWhere('jumlah_barang', 'like', "%{$search}%");
                });
            })
            ->latest('tanggal_masuk')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('barang-masuk.index', [
            'entries' => $entries,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('barang-masuk.create', [
            'entry' => new BarangMasuk(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => $this->supplierOptions(),
            'items' => $this->itemOptions(),
            'generatedCode' => $this->generateKodeBarangMasuk(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $computed = $this->computedValues($validated);

        $payload = [
            'kode_barang_masuk' => $this->generateKodeBarangMasuk(),
            'barang_id' => $validated['barang_id'],
            'pengguna_id' => (int) $validated['pengguna_id'],
            'supplier_id' => $validated['supplier_id'],
            'supplier_name' => $computed['supplier_name'],
            'jumlah_barang' => (int) $validated['jumlah_barang'],
            'tanggal_masuk' => $validated['tanggal_masuk'],
            'harga_beli' => $computed['harga_beli'],
            'total_harga' => $computed['total_harga'],
            'hpp' => $validated['hpp'],
        ];

        if ($request->hasFile('bukti_masuk')) {
            $payload['bukti_masuk_path'] = $request->file('bukti_masuk')->store('bukti-masuk', 'public');
        }

        BarangMasuk::query()->create($payload);

        return redirect()
            ->route('barang-masuk.index')
            ->with('status', __('Data barang masuk berhasil ditambahkan.'));
    }

    public function edit(BarangMasuk $barangMasuk): View
    {
        return view('barang-masuk.edit', [
            'entry' => $barangMasuk,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => $this->supplierOptions(),
            'items' => $this->itemOptions(),
            'generatedCode' => $barangMasuk->kode_barang_masuk,
        ]);
    }

    public function update(Request $request, BarangMasuk $barangMasuk): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $computed = $this->computedValues($validated);

        $payload = [
            'barang_id' => $validated['barang_id'],
            'pengguna_id' => (int) $validated['pengguna_id'],
            'supplier_id' => $validated['supplier_id'],
            'supplier_name' => $computed['supplier_name'],
            'jumlah_barang' => (int) $validated['jumlah_barang'],
            'tanggal_masuk' => $validated['tanggal_masuk'],
            'harga_beli' => $computed['harga_beli'],
            'total_harga' => $computed['total_harga'],
            'hpp' => $validated['hpp'],
        ];

        if ($request->hasFile('bukti_masuk')) {
            if (filled($barangMasuk->bukti_masuk_path) && Storage::disk('public')->exists($barangMasuk->bukti_masuk_path)) {
                Storage::disk('public')->delete($barangMasuk->bukti_masuk_path);
            }

            $payload['bukti_masuk_path'] = $request->file('bukti_masuk')->store('bukti-masuk', 'public');
        }

        $barangMasuk->update($payload);

        return redirect()
            ->route('barang-masuk.index')
            ->with('status', __('Data barang masuk berhasil diperbarui.'));
    }

    public function destroy(BarangMasuk $barangMasuk): RedirectResponse
    {
        if (filled($barangMasuk->bukti_masuk_path) && Storage::disk('public')->exists($barangMasuk->bukti_masuk_path)) {
            Storage::disk('public')->delete($barangMasuk->bukti_masuk_path);
        }

        $barangMasuk->delete();

        return redirect()
            ->route('barang-masuk.index')
            ->with('status', __('Data barang masuk berhasil dihapus.'));
    }

    private function validatePayload(Request $request): array
    {
        $supplierIds = collect($this->supplierOptions())->pluck('id')->all();
        $itemIds = collect($this->itemOptions())->pluck('id')->all();

        return $request->validate([
            'barang_id' => ['required', 'string', Rule::in($itemIds)],
            'pengguna_id' => ['required', 'exists:users,id'],
            'supplier_id' => ['required', 'string', Rule::in($supplierIds)],
            'jumlah_barang' => ['required', 'integer', 'min:1'],
            'tanggal_masuk' => ['required', 'date'],
            'hpp' => ['required', 'numeric', 'min:0'],
            'bukti_masuk' => ['nullable', 'image', 'max:2048'],
        ]);
    }

    private function computedValues(array $validated): array
    {
        $supplier = collect($this->supplierOptions())->firstWhere('id', $validated['supplier_id']);
        $item = collect($this->itemOptions())->firstWhere('id', $validated['barang_id']);
        $hargaBeli = (float) data_get($item, 'purchase_price', 0);
        $jumlah = (int) $validated['jumlah_barang'];

        return [
            'supplier_name' => (string) data_get($supplier, 'name', '-'),
            'harga_beli' => $hargaBeli,
            'total_harga' => $jumlah * $hargaBeli,
        ];
    }

    private function supplierOptions(): array
    {
        return [
            ['id' => 'SUP-001', 'name' => 'PT Atlas Niaga'],
            ['id' => 'SUP-002', 'name' => 'CV Bintang Sumber'],
            ['id' => 'SUP-003', 'name' => 'PT Cakra Industri'],
            ['id' => 'SUP-004', 'name' => 'UD Delta Logistik'],
            ['id' => 'SUP-005', 'name' => 'PT Era Konstruksi'],
            ['id' => 'SUP-006', 'name' => 'PT Fortuna Makmur'],
            ['id' => 'SUP-007', 'name' => 'CV Garuda Prima'],
            ['id' => 'SUP-008', 'name' => 'PT Harmoni Abadi'],
            ['id' => 'SUP-009', 'name' => 'CV Inti Karya'],
            ['id' => 'SUP-010', 'name' => 'PT Jaya Distribusi'],
            ['id' => 'SUP-011', 'name' => 'CV Kencana Trada'],
            ['id' => 'SUP-012', 'name' => 'PT Langit Timur'],
        ];
    }

    private function itemOptions(): array
    {
        return [
            ['id' => 'BRG-001', 'name' => 'Aki NS40', 'purchase_price' => 520000],
            ['id' => 'BRG-002', 'name' => 'Aki N70', 'purchase_price' => 810000],
            ['id' => 'BRG-003', 'name' => 'Oli Mesin 5W-30', 'purchase_price' => 118000],
            ['id' => 'BRG-004', 'name' => 'Filter Udara', 'purchase_price' => 62000],
            ['id' => 'BRG-005', 'name' => 'Kampas Rem Depan', 'purchase_price' => 132000],
            ['id' => 'BRG-006', 'name' => 'Coolant Radiator', 'purchase_price' => 54000],
            ['id' => 'BRG-007', 'name' => 'Busi Iridium', 'purchase_price' => 70000],
            ['id' => 'BRG-008', 'name' => 'Wiper Blade 18"', 'purchase_price' => 36000],
            ['id' => 'BRG-009', 'name' => 'Ban Dalam 14"', 'purchase_price' => 43000],
            ['id' => 'BRG-010', 'name' => 'Ban Luar 14"', 'purchase_price' => 290000],
            ['id' => 'BRG-011', 'name' => 'Lampu LED H4', 'purchase_price' => 102000],
            ['id' => 'BRG-012', 'name' => 'Kabel Jumper', 'purchase_price' => 165000],
        ];
    }

    private function generateKodeBarangMasuk(): string
    {
        $latestCode = (string) BarangMasuk::query()->latest('id')->value('kode_barang_masuk');
        $latestNumber = 0;

        if (preg_match('/^BM-(\d+)$/', $latestCode, $matches) === 1) {
            $latestNumber = (int) $matches[1];
        }

        return 'BM-' . str_pad((string) ($latestNumber + 1), 4, '0', STR_PAD_LEFT);
    }
}
