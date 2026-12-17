<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\Supplier;
use App\Services\FifoInventoryService;
use App\Services\InventoryPostingRequest;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BarangMasukController extends Controller
{
    use ExportsPdf;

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
            'entry' => new BarangMasuk,
            'keyedPosting' => InventoryPostingRequest::available(),
            'suppliers' => $this->supplierOptions(),
            'items' => $this->itemOptions(),
            'generatedCode' => __('Otomatis saat disimpan'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatePayload($request);
        $payload['pengguna_id'] = $request->user()->getKey();
        $payload['supplier_name'] = Supplier::findOrFail($payload['supplier_id'])->name;
        $file = $request->file('bukti_masuk');
        unset($payload['bukti_masuk']);
        if ($file) {
            $payload['attachment_digest'] = hash_file('sha256', $file->getRealPath());
        }
        $path = $request->hasFile('bukti_masuk')
            ? $request->file('bukti_masuk')->store('bukti-masuk', 'public') : null;
        $payload['bukti_masuk_path'] = $path;
        try {
            $entry = app(FifoInventoryService::class)->receive($payload);
        } catch (\Throwable $exception) {
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        if ($path !== null && $entry->bukti_masuk_path !== $path) {
            Storage::disk('public')->delete($path);
        }

        return redirect()
            ->route('barang-masuk.index')
            ->header('X-Transaction-Code', $entry->displayCode())
            ->with('status', __('Data barang masuk berhasil ditambahkan.'));
    }

    public function edit(BarangMasuk $barangMasuk): RedirectResponse
    {
        return redirect()->route('barang-masuk.index')->with('status', __('Transaksi terposting tidak dapat diedit. Gunakan pembatalan dan transaksi pengganti.'));
    }

    public function update(Request $request, BarangMasuk $barangMasuk): RedirectResponse
    {
        throw ValidationException::withMessages([
            'barang_id' => 'Transaksi terposting tidak dapat diedit. Batalkan lalu buat transaksi pengganti.',
        ]);
    }

    public function destroy(BarangMasuk $barangMasuk): RedirectResponse
    {
        app(FifoInventoryService::class)->reverse($barangMasuk, (int) auth()->id());

        return redirect()->route('barang-masuk.index')->with('status', __('Transaksi dibatalkan; riwayat dipertahankan.'));
    }

    public function export(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $entries = $this->barangMasukQuery($search)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->get();

        $barangNames = Barang::query()->pluck('name', 'id');
        $supplierNames = Supplier::query()->pluck('name', 'id');

        $rows = $entries->map(function (BarangMasuk $entry) use ($barangNames, $supplierNames): array {
            return [
                $entry->displayCode(),
                $barangNames->get($entry->barang_id, $entry->barang_id),
                $entry->pengguna?->name ?? '-',
                $supplierNames->get($entry->supplier_id, $entry->supplier_name ?? '-'),
                number_format((int) $entry->jumlah_barang, 0, ',', '.'),
                InventoryDisplay::date($entry->tanggal_masuk).($entry->reversed_at ? ' (Dibatalkan)' : ''),
                InventoryDisplay::rupiah($entry->harga_beli),
                InventoryDisplay::rupiah($entry->total_harga),
                InventoryDisplay::rupiah($entry->hpp),
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Data Barang Masuk',
            'barang_masuk',
            [
                'Kode',
                'Nama Barang',
                'Pengguna',
                'Supplier',
                'Jumlah',
                'Tanggal Masuk',
                'Harga Beli',
                'Total Harga',
                'HPP',
            ],
            $rows,
            'landscape'
        );
    }

    private function barangMasukQuery(string $search)
    {
        return BarangMasuk::query()
            ->with(['pengguna:id,name', 'barang:id,name', 'supplier:id,name'])
            ->withExists('alokasis')
            ->withSum(['alokasis as used_quantity' => function ($query): void {
                $query->whereHas('barangKeluar', fn ($outgoing) => $outgoing->whereNull('reversed_at'));
            }], 'quantity')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_masuk', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('supplier_id', 'like', "%{$search}%")
                        ->orWhere('supplier_name', 'like', "%{$search}%")
                        ->orWhere('jumlah_barang', 'like', "%{$search}%")
                        ->when(InventoryDate::tryParse($search), fn ($dates, $day) => $dates->orWhere('tanggal_masuk', $day->format('Y-m-d')))
                        ->when(preg_match('/^BM-(\d{1,19})$/i', $search, $matches) === 1, function ($idQuery) use ($matches): void {
                            $idQuery->orWhere('id', ltrim($matches[1], '0') ?: '0');
                        })
                        ->orWhereHas('barang', fn ($items) => $items->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('pengguna', fn ($users) => $users->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('supplier', fn ($suppliers) => $suppliers->where('name', 'like', "%{$search}%"));
                });
            });
    }

    private function validatePayload(Request $request): array
    {
        $field = 'tanggal_masuk';
        $payload = $request->validate([
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'idempotency_key' => [InventoryPostingRequest::available() ? 'required' : 'nullable', 'uuid'],
            'supplier_id' => ['required', 'string', 'exists:suppliers,id'],
            'jumlah_barang' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'tanggal_masuk' => ['required', 'string'],
            'hpp' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'bukti_masuk' => ['required', 'image', 'max:2048'],
        ], [
            'bukti_masuk.required' => 'Bukti barang masuk wajib diunggah.',
            'bukti_masuk.image' => 'Bukti barang masuk harus berupa gambar.',
            'bukti_masuk.max' => 'Ukuran bukti barang masuk maksimal 2 MB.',
        ]);
        $payload[$field] = InventoryDate::parse($payload[$field], $field)->format('Y-m-d');

        return $payload;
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
        return Barang::orderBy('name')->get(['id', 'name'])->toArray();
    }
}
