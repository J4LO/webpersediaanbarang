<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Http\Controllers\Concerns\ServesTransactionEvidence;
use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\Supplier;
use App\Services\FifoInventoryService;
use App\Services\InventoryMoney;
use App\Services\InventoryPostingRequest;
use App\Support\FilterFlashGuard;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BarangMasukController extends Controller
{
    use ExportsPdf;
    use ServesTransactionEvidence;

    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);
        FilterFlashGuard::isolate($request, ['q', 'start_date', 'end_date', 'supplier_id', 'status'], ['cancel_reason', 'edit_reason']);
        $search = trim((string) ($filters['q'] ?? ''));

        $entries = $this->barangMasukQuery($search, $filters)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $itemIds = $entries->getCollection()->pluck('barang_id')->unique()->values()->all();

        return view('barang-masuk.index', [
            'entries' => $entries,
            'search' => $search,
            'filters' => $filters,
            'suppliers' => $this->supplierOptions(false),
            'itemStocks' => $this->activeStockSnapshots($itemIds),
        ]);
    }

    public function create(): View
    {
        return view('barang-masuk.create', [
            'entry' => new BarangMasuk,
            'keyedPosting' => InventoryPostingRequest::available(),
            'suppliers' => $this->supplierOptions(true),
            'items' => $this->itemOptions(true),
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
            ->with('success', __('Barang masuk berhasil disimpan.'));
    }

    public function edit(BarangMasuk $barangMasuk): View|RedirectResponse
    {
        if ($barangMasuk->reversed_at !== null) {
            return redirect()
                ->route('barang-masuk.index')
                ->with('error', __('Transaksi yang sudah dibatalkan tidak dapat diedit.'));
        }

        if ($barangMasuk->alokasis()->exists() || (int) $barangMasuk->remaining_quantity !== (int) $barangMasuk->jumlah_barang) {
            return redirect()
                ->route('barang-masuk.index')
                ->with('error', __('Transaksi tidak dapat diedit karena batch barang masuk sudah pernah digunakan dalam transaksi barang keluar.'));
        }

        $items = $this->itemOptions(true, $barangMasuk->barang_id);

        return view('barang-masuk.edit', [
            'entry' => $barangMasuk->loadMissing(['barang:id,name,unit', 'supplier:id,name']),
            'keyedPosting' => InventoryPostingRequest::available(),
            'suppliers' => $this->supplierOptions(true, $barangMasuk->supplier_id),
            'items' => $items,
            'itemStocks' => $this->activeStockSnapshots(array_column($items, 'id')),
            'generatedCode' => $barangMasuk->displayCode(),
        ]);
    }

    public function update(Request $request, BarangMasuk $barangMasuk): RedirectResponse
    {
        $payload = $this->validatePayload($request, true);
        $payload['supplier_name'] = Supplier::findOrFail($payload['supplier_id'])->name;
        $file = $request->file('bukti_masuk');
        unset($payload['bukti_masuk']);
        $newPath = null;
        if ($file) {
            $payload['attachment_digest'] = hash_file('sha256', $file->getRealPath());
            $newPath = $file->store('bukti-masuk', 'public');
            $payload['bukti_masuk_path'] = $newPath;
        } else {
            $payload['bukti_masuk_path'] = $barangMasuk->bukti_masuk_path;
        }

        try {
            $updated = app(FifoInventoryService::class)->updateReceipt($barangMasuk, $payload, $request->user()->getKey());
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }
            throw $exception;
        }

        if ($newPath !== null && $updated->bukti_masuk_path !== $newPath) {
            Storage::disk('public')->delete($newPath);
        }

        return redirect()
            ->route('barang-masuk.index')
            ->header('X-Transaction-Code', $updated->displayCode())
            ->with('success', __('Transaksi barang masuk berhasil diperbarui.'));
    }

    public function updateNote(Request $request, BarangMasuk $barangMasuk): RedirectResponse
    {
        $validated = $request->validate([
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'edit_reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'edit_reason.required' => 'Alasan perubahan keterangan wajib diisi.',
            'edit_reason.min' => 'Alasan perubahan minimal 3 karakter.',
            'edit_reason.max' => 'Alasan perubahan maksimal 500 karakter.',
            'keterangan.max' => 'Keterangan maksimal 1.000 karakter.',
        ]);

        app(FifoInventoryService::class)->updateReceiptNote(
            $barangMasuk,
            $validated['keterangan'] ?? null,
            $validated['edit_reason'],
            $request->user()->getKey(),
        );

        return redirect()
            ->route('barang-masuk.index')
            ->with('success', __('Keterangan transaksi barang masuk berhasil diperbarui.'));
    }

    public function destroy(Request $request, BarangMasuk $barangMasuk): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'cancel_reason.required' => 'Alasan pembatalan wajib diisi.',
            'cancel_reason.min' => 'Alasan pembatalan minimal 3 karakter.',
            'cancel_reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        app(FifoInventoryService::class)->cancelIncoming(
            $barangMasuk,
            $validated['cancel_reason'],
            (int) $request->user()->getKey(),
        );

        return redirect()
            ->route('barang-masuk.index')
            ->with('success', __('Transaksi berhasil dibatalkan. Stok persediaan telah diperbarui.'));
    }

    public function showEvidence(Request $request, BarangMasuk $barangMasuk): BinaryFileResponse
    {
        return $this->serveEvidenceResponse($request, $barangMasuk->bukti_masuk_path, 'bukti-masuk', 'barang_masuk');
    }

    public function export(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        $search = trim((string) ($filters['q'] ?? ''));

        $entries = $this->barangMasukQuery($search, $filters)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->get();

        $barangNames = Barang::query()->pluck('name', 'id');
        $supplierNames = Supplier::query()->pluck('name', 'id');

        $rows = $entries->map(function (BarangMasuk $entry) use ($barangNames, $supplierNames): array {
            return [
                $entry->displayCode(),
                $entry->barang_id,
                $barangNames->get($entry->barang_id, $entry->barang?->name ?? $entry->barang_id),
                $entry->pengguna?->name ?? '-',
                $supplierNames->get($entry->supplier_id, $entry->supplier_name ?? '-'),
                number_format((int) $entry->jumlah_barang, 0, ',', '.'),
                InventoryDisplay::date($entry->tanggal_masuk),
                InventoryDisplay::rupiah($entry->total_harga),
                $entry->statusLabel(),
            ];
        })->all();

        $widths = [11, 8, 16, 11, 13, 7, 10, 11, 9];
        $columnStyles = array_map(
            fn (int $index, int $width): array => [
                'width' => $width.'%',
                'align' => in_array($index, [5, 8], true) ? 'center' : ($index === 7 ? 'right' : 'left'),
            ],
            array_keys($widths),
            $widths
        );

        return $this->streamPdfDownload(
            'Laporan Data Barang Masuk',
            'barang_masuk',
            [
                'ID Barang Masuk',
                'ID Barang',
                'Nama Barang',
                'Pengguna',
                'Supplier',
                'Jumlah Masuk',
                'Tanggal Masuk',
                'Total Harga',
                'Status',
            ],
            $rows,
            'landscape',
            $columnStyles
        );
    }

    private function validateFilters(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'string'],
            'end_date' => ['nullable', 'string'],
            'supplier_id' => ['nullable', 'string', 'exists:suppliers,id'],
            'status' => ['nullable', 'in:all,active,cancelled'],
        ], [
            'supplier_id.exists' => 'Pilihan supplier tidak tersedia.',
            'status.in' => 'Pilihan status transaksi tidak valid.',
            'q.max' => 'Pencarian maksimal 255 karakter.',
        ]);

        foreach (['start_date', 'end_date'] as $field) {
            if (! empty($filters[$field])) {
                $filters[$field] = InventoryDate::parse($filters[$field], $field)->format('Y-m-d');
            }
        }

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])
            && InventoryDate::parse($filters['start_date'], 'start_date') > InventoryDate::parse($filters['end_date'], 'end_date')) {
            throw ValidationException::withMessages([
                'end_date' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            ]);
        }

        return $filters;
    }

    private function barangMasukQuery(string $search, array $filters = [])
    {
        return BarangMasuk::query()
            ->with([
                'pengguna:id,name',
                'barang:id,name,unit',
                'supplier:id,name',
                'reversedByUser:id,name',
                'editedByUser:id,name',
                'auditTrails.user:id,name',
            ])
            ->withExists('alokasis')
            ->withSum(['alokasis as used_quantity' => function ($query): void {
                $query->whereHas('barangKeluar', fn ($outgoing) => $outgoing->whereNull('reversed_at'));
            }], 'quantity')
            ->when($filters['start_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_masuk', '>=', $value))
            ->when($filters['end_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_masuk', '<=', $value))
            ->when($filters['supplier_id'] ?? null, fn ($query, $value) => $query->where('supplier_id', $value))
            ->when(($filters['status'] ?? '') === 'active', fn ($query) => $query->whereNull('reversed_at'))
            ->when(($filters['status'] ?? '') === 'cancelled', fn ($query) => $query->whereNotNull('reversed_at'))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_masuk', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('supplier_id', 'like', "%{$search}%")
                        ->orWhere('supplier_name', 'like', "%{$search}%")
                        ->orWhere('jumlah_barang', 'like', "%{$search}%")
                        ->orWhere('tanggal_masuk', 'like', "%{$search}%")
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

    private function validatePayload(Request $request, bool $isUpdate = false): array
    {
        $field = 'tanggal_masuk';
        $rules = [
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'idempotency_key' => [InventoryPostingRequest::available() ? 'required' : 'nullable', 'uuid'],
            'supplier_id' => ['required', 'string', 'exists:suppliers,id'],
            'jumlah_barang' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'tanggal_masuk' => ['required', 'string'],
            'hpp' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'bukti_masuk' => [
                $isUpdate ? 'nullable' : 'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'dimensions:min_width=1,min_height=1',
                'max:2048',
            ],
        ];

        if ($isUpdate) {
            $rules['edit_reason'] = ['required', 'string', 'min:3', 'max:500'];
        }

        $payload = $request->validate($rules, [
            'bukti_masuk.required' => 'Bukti barang masuk wajib diunggah.',
            'bukti_masuk.image' => 'Bukti barang masuk harus berupa gambar.',
            'bukti_masuk.mimes' => 'Format bukti masuk harus JPG, JPEG, PNG, atau WEBP.',
            'bukti_masuk.mimetypes' => 'Konten file bukti masuk harus berupa gambar JPG, PNG, atau WEBP yang valid.',
            'bukti_masuk.dimensions' => 'Gambar bukti masuk tidak valid atau rusak.',
            'bukti_masuk.max' => 'Ukuran bukti barang masuk maksimal 2 MB.',
            'edit_reason.required' => 'Alasan perubahan transaksi wajib diisi.',
            'edit_reason.min' => 'Alasan perubahan minimal 3 karakter.',
            'edit_reason.max' => 'Alasan perubahan maksimal 500 karakter.',
            'keterangan.max' => 'Keterangan maksimal 1.000 karakter.',
        ]);
        $payload[$field] = InventoryDate::parse($payload[$field], $field)->format('Y-m-d');

        return $payload;
    }

    private function activeStockSnapshots(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $snapshots = [];
        foreach ($itemIds as $itemId) {
            $snapshots[$itemId] = ['stock' => 0, 'value_cents' => 0, 'value_decimal' => '0.00'];
        }

        $batches = BarangMasuk::query()
            ->whereIn('barang_id', $itemIds)
            ->whereNull('reversed_at')
            ->get(['barang_id', 'remaining_quantity', 'harga_beli']);

        foreach ($batches as $batch) {
            $qty = (int) $batch->remaining_quantity;
            $snapshots[$batch->barang_id]['stock'] += $qty;
            if ($qty > 0) {
                $snapshots[$batch->barang_id]['value_cents'] += InventoryMoney::total($batch->harga_beli, $qty);
            }
        }

        foreach ($snapshots as $itemId => $snapshot) {
            $snapshots[$itemId]['value_decimal'] = InventoryMoney::decimal($snapshot['value_cents']);
        }

        return $snapshots;
    }

    private function supplierOptions(bool $onlyActive = false, ?string $includeSupplierId = null): array
    {
        return Supplier::query()
            ->when($onlyActive, function ($query) use ($includeSupplierId): void {
                $query->where(function ($inner) use ($includeSupplierId): void {
                    $inner->where('is_active', true);
                    if ($includeSupplierId !== null) {
                        $inner->orWhere('id', $includeSupplierId);
                    }
                });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'is_active' => (bool) $supplier->is_active,
            ])
            ->values()
            ->all();
    }

    private function itemOptions(bool $onlyActive = false, ?string $includeItemId = null): array
    {
        return Barang::query()
            ->when($onlyActive, function ($query) use ($includeItemId): void {
                $query->where(function ($inner) use ($includeItemId): void {
                    $inner->where('is_active', true);
                    if ($includeItemId !== null) {
                        $inner->orWhere('id', $includeItemId);
                    }
                });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'is_active'])
            ->toArray();
    }
}
