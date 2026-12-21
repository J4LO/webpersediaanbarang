<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Http\Controllers\Concerns\ServesTransactionEvidence;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Services\FifoInventoryService;
use App\Services\InventoryMoney;
use App\Services\InventoryPostingRequest;
use App\Support\FilterFlashGuard;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BarangKeluarController extends Controller
{
    use ExportsPdf;
    use ServesTransactionEvidence;

    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);
        FilterFlashGuard::isolate($request, ['q', 'start_date', 'end_date', 'status'], ['cancel_reason']);
        $search = trim((string) ($filters['q'] ?? ''));

        $entries = $this->barangKeluarQuery($search, $filters)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $itemIds = $entries->getCollection()->pluck('barang_id')->unique()->values()->all();

        return view('barang-keluar.index', [
            'entries' => $entries,
            'search' => $search,
            'filters' => $filters,
            'latestActiveOutgoingByItem' => $this->latestActiveOutgoingMap($itemIds),
            'itemStocks' => $this->activeStockSnapshots($itemIds),
        ]);
    }

    public function create(): View
    {
        return view('barang-keluar.create', [
            'entry' => new BarangKeluar,
            'keyedPosting' => InventoryPostingRequest::available(),
            'items' => $this->itemOptions(true),
            'generatedCode' => __('Otomatis saat disimpan'),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        FilterFlashGuard::preservePendingRedirectFlash($request);
        $payload = $request->validate([
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'tanggal_keluar' => ['required', 'string'],
            'jumlah_keluar' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ], [
            'barang_id.required' => 'Pilih barang terlebih dahulu.',
            'barang_id.exists' => 'Barang tidak tersedia.',
            'tanggal_keluar.required' => 'Tanggal keluar wajib diisi.',
            'jumlah_keluar.required' => 'Jumlah keluar wajib diisi.',
            'jumlah_keluar.integer' => 'Jumlah keluar harus berupa bilangan bulat.',
            'jumlah_keluar.min' => 'Jumlah keluar minimal 1 unit.',
            'jumlah_keluar.max' => 'Jumlah keluar melebihi batas yang didukung.',
        ]);
        $plan = app(FifoInventoryService::class)->previewIssue($payload);

        return response()->json([
            'available' => $plan['available'],
            'quantity' => $plan['quantity'],
            'unit_hpp' => InventoryDisplay::rupiah($plan['hpp']),
            'total_hpp' => InventoryDisplay::rupiah($plan['total_hpp']),
            'allocations' => array_map(fn (array $allocation): array => [
                'batch_code' => $allocation['batch']->displayCode(),
                'date' => InventoryDisplay::date($allocation['batch']->tanggal_masuk),
                'quantity' => $allocation['quantity'],
                'unit_cost' => InventoryDisplay::rupiah($allocation['unit_cost']),
                'subtotal' => InventoryDisplay::rupiah($allocation['total_cost']),
            ], $plan['allocations']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function previewCorrection(Request $request, BarangKeluar $barangKeluar): JsonResponse
    {
        FilterFlashGuard::preservePendingRedirectFlash($request);
        if ($barangKeluar->reversed_at !== null) {
            throw ValidationException::withMessages([
                'barang_id' => 'Transaksi yang sudah dibatalkan atau dikoreksi tidak dapat dipratinjau.',
            ]);
        }

        $payload = $request->validate([
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'tanggal_keluar' => ['required', 'string'],
            'jumlah_keluar' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ], [
            'barang_id.required' => 'Pilih barang terlebih dahulu.',
            'barang_id.exists' => 'Barang tidak tersedia.',
            'tanggal_keluar.required' => 'Tanggal keluar wajib diisi.',
            'jumlah_keluar.required' => 'Jumlah keluar wajib diisi.',
            'jumlah_keluar.integer' => 'Jumlah keluar harus berupa bilangan bulat.',
            'jumlah_keluar.min' => 'Jumlah keluar minimal 1 unit.',
            'jumlah_keluar.max' => 'Jumlah keluar melebihi batas yang didukung.',
        ]);

        $plan = app(FifoInventoryService::class)->previewCorrection($barangKeluar, $payload);

        return response()->json([
            'available' => $plan['available'],
            'quantity' => $plan['quantity'],
            'unit_hpp' => InventoryDisplay::rupiah($plan['hpp']),
            'total_hpp' => InventoryDisplay::rupiah($plan['total_hpp']),
            'fifo_changed' => $plan['fifo_changed'],
            'stock_delta' => $plan['stock_delta'],
            'projected_stock' => $plan['projected_stock'],
            'value_delta' => InventoryDisplay::signedRupiah(
                ($plan['value_delta_cents'] < 0 ? '-' : '').InventoryMoney::decimal(abs((int) $plan['value_delta_cents']))
            ),
            'allocations' => array_map(fn (array $allocation): array => [
                'batch_code' => $allocation['batch']->displayCode(),
                'date' => InventoryDisplay::date($allocation['batch']->tanggal_masuk),
                'quantity' => $allocation['quantity'],
                'unit_cost' => InventoryDisplay::rupiah($allocation['unit_cost']),
                'subtotal' => InventoryDisplay::rupiah($allocation['total_cost']),
            ], $plan['allocations']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatePayload($request);
        $payload['pengguna_id'] = $request->user()->getKey();
        $file = $request->file('bukti_keluar');
        unset($payload['bukti_keluar']);
        if ($file) {
            $payload['attachment_digest'] = hash_file('sha256', $file->getRealPath());
        }
        $path = $request->hasFile('bukti_keluar')
            ? $request->file('bukti_keluar')->store('bukti-keluar', 'public') : null;
        $payload['bukti_keluar_path'] = $path;
        try {
            $entry = app(FifoInventoryService::class)->issue($payload);
        } catch (\Throwable $exception) {
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        if ($path !== null && $entry->bukti_keluar_path !== $path) {
            Storage::disk('public')->delete($path);
        }

        return redirect()
            ->route('barang-keluar.index')
            ->header('X-Transaction-Code', $entry->displayCode())
            ->with('success', __('Barang keluar berhasil disimpan.'));
    }

    public function edit(BarangKeluar $barangKeluar): View|RedirectResponse
    {
        if ($barangKeluar->reversed_at !== null) {
            return redirect()
                ->route('barang-keluar.index')
                ->with('error', __('Transaksi yang sudah dibatalkan atau dikoreksi tidak dapat diedit.'));
        }

        $barangKeluar->loadMissing(['barang:id,name,unit', 'alokasis.barangMasuk:id,kode_barang_masuk,tanggal_masuk']);
        $latestMap = $this->latestActiveOutgoingMap([$barangKeluar->barang_id]);
        $isLatestActive = ($latestMap[$barangKeluar->barang_id] ?? null) === $barangKeluar->id;
        $items = $this->itemOptions(true, $barangKeluar->barang_id);

        $initialPreview = app(FifoInventoryService::class)->previewCorrection($barangKeluar, [
            'barang_id' => $barangKeluar->barang_id,
            'tanggal_keluar' => $barangKeluar->tanggal_keluar->format('Y-m-d'),
            'jumlah_keluar' => (int) $barangKeluar->jumlah_keluar,
        ]);

        return view('barang-keluar.edit', [
            'entry' => $barangKeluar,
            'isLatestActive' => $isLatestActive,
            'keyedPosting' => InventoryPostingRequest::available(),
            'items' => $items,
            'itemStocks' => $this->activeStockSnapshots(array_column($items, 'id')),
            'initialPreview' => $initialPreview,
            'generatedCode' => $barangKeluar->displayCode(),
        ]);
    }

    public function update(Request $request, BarangKeluar $barangKeluar): RedirectResponse
    {
        $payload = $this->validatePayload($request, true);
        $file = $request->file('bukti_keluar');
        unset($payload['bukti_keluar']);
        $newPath = null;
        if ($file) {
            $payload['attachment_digest'] = hash_file('sha256', $file->getRealPath());
            $newPath = $file->store('bukti-keluar', 'public');
            $payload['bukti_keluar_path'] = $newPath;
        } else {
            $payload['bukti_keluar_path'] = $barangKeluar->bukti_keluar_path;
        }

        try {
            $result = app(FifoInventoryService::class)->correctOutgoing($barangKeluar, $payload, $request->user()->getKey());
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }
            throw $exception;
        }

        if ($newPath !== null && $result->bukti_keluar_path !== $newPath) {
            Storage::disk('public')->delete($newPath);
        }

        $message = $result->id !== $barangKeluar->id
            ? __('Transaksi barang keluar berhasil dikoreksi. Transaksi pengganti: :code.', ['code' => $result->displayCode()])
            : __('Keterangan transaksi barang keluar berhasil diperbarui.');

        return redirect()
            ->route('barang-keluar.index')
            ->header('X-Transaction-Code', $result->displayCode())
            ->with('success', $message);
    }

    public function destroy(Request $request, BarangKeluar $barangKeluar): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'cancel_reason.required' => 'Alasan pembatalan wajib diisi.',
            'cancel_reason.min' => 'Alasan pembatalan minimal 3 karakter.',
            'cancel_reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        $item = Barang::find($barangKeluar->barang_id);
        $wasInactive = $item !== null && ! $item->is_active;

        app(FifoInventoryService::class)->cancelOutgoing(
            $barangKeluar,
            $validated['cancel_reason'],
            (int) $request->user()->getKey(),
        );

        $redirect = redirect()
            ->route('barang-keluar.index')
            ->with('success', __('Transaksi berhasil dibatalkan. Stok persediaan telah diperbarui.'));

        if ($wasInactive && $item?->fresh()?->is_active) {
            $redirect->with('info', __('Barang :name (:id) diaktifkan kembali secara otomatis karena pengembalian stok.', [
                'name' => $item->name,
                'id' => $item->id,
            ]));
        }

        return $redirect;
    }

    public function showEvidence(Request $request, BarangKeluar $barangKeluar): BinaryFileResponse
    {
        return $this->serveEvidenceResponse($request, $barangKeluar->bukti_keluar_path, 'bukti-keluar', 'barang_keluar');
    }

    public function export(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        $search = trim((string) ($filters['q'] ?? ''));

        $entries = $this->barangKeluarQuery($search, $filters)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->get();

        $barangNames = Barang::query()->pluck('name', 'id');

        $rows = $entries->map(function (BarangKeluar $entry) use ($barangNames): array {
            return [
                $entry->displayCode(),
                $entry->barang_id,
                $barangNames->get($entry->barang_id, $entry->barang?->name ?? $entry->barang_id),
                $entry->pengguna?->name ?? '-',
                number_format((int) $entry->jumlah_keluar, 0, ',', '.'),
                InventoryDisplay::date($entry->tanggal_keluar),
                InventoryDisplay::unitHpp($entry->total_hpp, (int) $entry->jumlah_keluar),
                InventoryDisplay::rupiah($entry->total_hpp),
                $entry->statusLabel(),
            ];
        })->all();

        $widths = [11, 8, 16, 12, 7, 10, 11, 12, 9];
        $columnStyles = array_map(
            fn (int $index, int $width): array => [
                'width' => $width.'%',
                'align' => in_array($index, [4, 8], true) ? 'center' : (in_array($index, [6, 7], true) ? 'right' : 'left'),
            ],
            array_keys($widths),
            $widths
        );

        return $this->streamPdfDownload(
            'Laporan Data Barang Keluar',
            'barang_keluar',
            [
                'ID Barang Keluar',
                'ID Barang',
                'Nama Barang',
                'Pengguna',
                'Jumlah Keluar',
                'Tanggal Keluar',
                'HPP per Unit',
                'Total HPP',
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
            'status' => ['nullable', 'in:all,active,corrected,cancelled'],
        ], [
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

    private function barangKeluarQuery(string $search, array $filters = [])
    {
        return BarangKeluar::query()
            ->with([
                'pengguna:id,name',
                'barang:id,name,unit',
                'alokasis.barangMasuk:id,kode_barang_masuk,tanggal_masuk',
                'reversedByUser:id,name',
                'editedByUser:id,name',
                'replacedBy:id,kode_barang_keluar',
                'replaces:id,kode_barang_keluar',
                'auditTrails.user:id,name',
            ])
            ->when($filters['start_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_keluar', '>=', $value))
            ->when($filters['end_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_keluar', '<=', $value))
            ->when(($filters['status'] ?? '') === 'active', fn ($query) => $query->whereNull('reversed_at'))
            ->when(($filters['status'] ?? '') === 'cancelled', fn ($query) => $query->whereNotNull('reversed_at')->whereNull('replaced_by_id'))
            ->when(($filters['status'] ?? '') === 'corrected', fn ($query) => $query->whereNotNull('reversed_at')->whereNotNull('replaced_by_id'))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_keluar', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('recipient_name', 'like', "%{$search}%")
                        ->orWhere('jumlah_keluar', 'like', "%{$search}%")
                        ->orWhere('tanggal_keluar', 'like', "%{$search}%")
                        ->when(InventoryDate::tryParse($search), fn ($dates, $day) => $dates->orWhere('tanggal_keluar', $day->format('Y-m-d')))
                        ->when(preg_match('/^BK-(\d{1,19})$/i', $search, $matches) === 1, function ($idQuery) use ($matches): void {
                            $idQuery->orWhere('id', ltrim($matches[1], '0') ?: '0');
                        })
                        ->orWhereHas('barang', function ($itemQuery) use ($search): void {
                            $itemQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('pengguna', function ($userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
    }

    private function validatePayload(Request $request, bool $isUpdate = false): array
    {
        $field = 'tanggal_keluar';
        $rules = [
            'idempotency_key' => [InventoryPostingRequest::available() ? 'required' : 'nullable', 'uuid'],
            'barang_id' => ['required', 'string', 'exists:barangs,id'],
            'jumlah_keluar' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'tanggal_keluar' => ['required', 'string'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'bukti_keluar' => [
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
            'bukti_keluar.required' => 'Bukti barang keluar wajib diunggah.',
            'bukti_keluar.image' => 'Bukti barang keluar harus berupa gambar.',
            'bukti_keluar.mimes' => 'Format bukti keluar harus JPG, JPEG, PNG, atau WEBP.',
            'bukti_keluar.mimetypes' => 'Konten file bukti keluar harus berupa gambar JPG, PNG, atau WEBP yang valid.',
            'bukti_keluar.dimensions' => 'Gambar bukti keluar tidak valid atau rusak.',
            'bukti_keluar.max' => 'Ukuran bukti barang keluar maksimal 2 MB.',
            'edit_reason.required' => 'Alasan koreksi transaksi wajib diisi.',
            'edit_reason.min' => 'Alasan koreksi minimal 3 karakter.',
            'edit_reason.max' => 'Alasan koreksi maksimal 500 karakter.',
            'recipient_name.max' => 'Nama penerima atau tujuan maksimal 120 karakter.',
            'keterangan.max' => 'Keterangan maksimal 1.000 karakter.',
        ]);
        $payload[$field] = InventoryDate::parse($payload[$field], $field)->format('Y-m-d');

        return $payload;
    }

    private function latestActiveOutgoingMap(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $map = [];
        $activeRows = BarangKeluar::query()
            ->whereIn('barang_id', $itemIds)
            ->whereNull('reversed_at')
            ->orderByDesc('tanggal_keluar')
            ->orderByDesc('id')
            ->get(['id', 'barang_id']);

        foreach ($activeRows as $row) {
            if (! isset($map[$row->barang_id])) {
                $map[$row->barang_id] = $row->id;
            }
        }

        return $map;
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
