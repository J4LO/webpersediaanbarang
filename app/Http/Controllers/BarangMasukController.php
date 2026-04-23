<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsCsv;
use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BarangMasukController extends Controller
{
    use ExportsCsv;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $entries = $this->barangMasukQuery($search)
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

    public function export(Request $request): StreamedResponse
    {
        $search = trim((string) $request->query('q', ''));

        $entries = $this->barangMasukQuery($search)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->get();

        $rows = $entries->map(function (BarangMasuk $entry): array {
            return [
                $entry->kode_barang_masuk,
                $entry->barang_id,
                'P' . str_pad((string) $entry->pengguna_id, 2, '0', STR_PAD_LEFT),
                $entry->pengguna?->name ?? '-',
                $entry->supplier_id,
                $entry->supplier_name,
                (int) $entry->jumlah_barang,
                optional($entry->tanggal_masuk)->format('Y-m-d'),
                (float) $entry->harga_beli,
                (float) $entry->total_harga,
                (float) $entry->hpp,
            ];
        })->all();

        return $this->streamCsvDownload(
            'barang_masuk',
            [
                'ID Barang Masuk',
                'ID Barang',
                'ID Pengguna',
                'Nama Pengguna',
                'ID Supplier',
                'Nama Supplier',
                'Jumlah Barang',
                'Tanggal Masuk',
                'Harga Beli',
                'Total Harga',
                'HPP',
            ],
            $rows
        );
    }

    private function barangMasukQuery(string $search)
    {
        return BarangMasuk::query()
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
            });
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'pengguna_id' => ['required', 'exists:users,id'],
            'supplier_id' => ['required', 'string', 'exists:suppliers,id'],
            'jumlah_barang' => ['required', 'integer', 'min:1'],
            'tanggal_masuk' => ['required', 'date'],
            'hpp' => ['required', 'numeric', 'min:0'],
            'bukti_masuk' => ['nullable', 'image', 'max:2048'],
        ]);
    }

    private function computedValues(array $validated): array
    {
        $supplierName = (string) Supplier::query()
            ->where('id', $validated['supplier_id'])
            ->value('name');
        $hargaBeli = (float) Barang::query()
            ->where('id', $validated['barang_id'])
            ->value('price');
        $jumlah = (int) $validated['jumlah_barang'];

        return [
            'supplier_name' => $supplierName !== '' ? $supplierName : '-',
            'harga_beli' => $hargaBeli,
            'total_harga' => $jumlah * $hargaBeli,
        ];
    }

    private function supplierOptions(): array
    {
        return Supplier::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
            ])
            ->values()
            ->all();
    }

    private function itemOptions(): array
    {
        return Barang::query()
            ->orderBy('name')
            ->get(['id', 'name', 'price'])
            ->map(fn (Barang $barang): array => [
                'id' => $barang->id,
                'name' => $barang->name,
                'purchase_price' => (float) $barang->price,
            ])
            ->values()
            ->all();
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
