<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryStockService;
use App\Support\FilterFlashGuard;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LaporanController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        return $this->barangMasukIndex($request);
    }

    public function export(Request $request): Response
    {
        return $this->exportBarangMasuk($request);
    }

    public function barangMasukIndex(Request $request): View
    {
        $filters = $this->reportFilters($request, 'masuk');
        FilterFlashGuard::isolate($request, ['q', 'barang_id', 'supplier_id', 'pengguna_id', 'start_date', 'end_date', 'status']);
        $search = trim((string) ($filters['q'] ?? ''));
        $entries = $this->barangMasukQuery($search, $filters)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('laporan.barang-masuk', [
            'entries' => $entries,
            'search' => $search,
            'filters' => $filters,
            'filterOptions' => $this->filterOptions(false),
            'summary' => $this->transactionSummary($this->barangMasukQuery($search, $filters), 'total_harga'),
        ]);
    }

    public function exportBarangMasuk(Request $request): Response
    {
        $filters = $this->reportFilters($request, 'masuk');
        $search = trim((string) ($filters['q'] ?? ''));
        $entries = $this->barangMasukQuery($search, $filters)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->get();

        $rows = $entries->map(fn (BarangMasuk $entry): array => [
            $entry->displayCode(),
            $entry->barang_id,
            $entry->barang?->name ?? '-',
            $entry->pengguna?->name ?? '-',
            $entry->supplier?->name ?? $entry->supplier_name ?? '-',
            number_format((int) $entry->jumlah_barang, 0, ',', '.'),
            InventoryDisplay::date($entry->tanggal_masuk),
            InventoryDisplay::rupiah($entry->total_harga),
            $entry->statusLabel(),
        ])->all();

        return $this->streamPdfDownload(
            'Laporan Barang Masuk', 'laporan_barang_masuk',
            ['ID Barang Masuk', 'ID Barang', 'Nama Barang', 'Pengguna', 'Supplier', 'Jumlah Barang', 'Tanggal Masuk', 'Total Harga', 'Status'],
            $rows, 'landscape',
            $this->reportColumns([11, 8, 16, 11, 13, 7, 10, 11, 9], [5, 8], [7]),
            $this->transactionSummary($this->barangMasukQuery($search, $filters), 'total_harga')
        );
    }

    public function barangKeluarIndex(Request $request): View
    {
        $filters = $this->reportFilters($request, 'keluar');
        FilterFlashGuard::isolate($request, ['q', 'barang_id', 'pengguna_id', 'start_date', 'end_date', 'status']);
        $search = trim((string) ($filters['q'] ?? ''));
        $entries = $this->barangKeluarQuery($search, $filters)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('laporan.barang-keluar', [
            'entries' => $entries,
            'search' => $search,
            'filters' => $filters,
            'filterOptions' => $this->filterOptions(false),
            'summary' => $this->transactionSummary($this->barangKeluarQuery($search, $filters), 'total_hpp'),
        ]);
    }

    public function exportBarangKeluar(Request $request): Response
    {
        $filters = $this->reportFilters($request, 'keluar');
        $search = trim((string) ($filters['q'] ?? ''));
        $entries = $this->barangKeluarQuery($search, $filters)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->get();

        $rows = $entries->map(fn (BarangKeluar $entry): array => [
            $entry->displayCode(),
            $entry->pengguna?->name ?? '-',
            $entry->barang_id,
            $entry->barang?->name ?? '-',
            number_format((int) $entry->jumlah_keluar, 0, ',', '.'),
            InventoryDisplay::date($entry->tanggal_keluar),
            InventoryDisplay::unitHpp($entry->total_hpp, (int) $entry->jumlah_keluar),
            InventoryDisplay::rupiah($entry->total_hpp),
            $entry->statusLabel(),
        ])->all();

        return $this->streamPdfDownload(
            'Laporan Barang Keluar', 'laporan_barang_keluar',
            ['ID Barang Keluar', 'Pengguna', 'ID Barang', 'Nama Barang', 'Jumlah Keluar', 'Tanggal Keluar', 'HPP per Unit', 'Total HPP', 'Status'],
            $rows, 'landscape',
            $this->reportColumns([11, 12, 8, 16, 7, 10, 11, 12, 9], [4, 8], [6, 7]),
            $this->transactionSummary($this->barangKeluarQuery($search, $filters), 'total_hpp')
        );
    }

    public function stockIndex(Request $request): View
    {
        $filters = $this->reportFilters($request, 'stock');
        FilterFlashGuard::isolate($request, ['q', 'barang_id', 'category', 'stock_state']);
        $search = trim((string) ($filters['q'] ?? ''));
        $stocks = $this->filteredStocks($search, $filters);

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $paginatedStocks = new LengthAwarePaginator(
            $stocks->forPage($currentPage, $perPage)->values(),
            $stocks->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );

        $paginatedStocks->appends($request->query());

        return view('laporan.stock', [
            'stocks' => $paginatedStocks,
            'search' => $search,
            'filters' => $filters,
            'filterOptions' => $this->filterOptions(true),
        ]);
    }

    public function exportStock(Request $request): Response
    {
        $filters = $this->reportFilters($request, 'stock');
        $search = trim((string) ($filters['q'] ?? ''));
        $stocks = $this->filteredStocks($search, $filters);

        $rows = $stocks->map(function (array $stock): array {
            return [
                $stock['inventory_id'],
                $stock['item_id'],
                $stock['item_name'],
                number_format((int) $stock['stock'], 0, ',', '.'),
                ($stock['fifo_ready'] ? InventoryDisplay::rupiah($stock['hpp']) : 'Belum direkonsiliasi'),
                $stock['inventory_value'] === null ? '-' : InventoryDisplay::rupiah($stock['inventory_value']),
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Persediaan',
            'laporan_stock',
            ['ID Persediaan', 'ID Barang', 'Nama Barang', 'Stok', 'HPP rata-rata saldo', 'Nilai Persediaan'],
            $rows,
            'landscape'
        );
    }

    private function reportFilters(Request $request, string $kind): array
    {
        $stock = $kind === 'stock';
        $rules = [
            'q' => ['nullable', 'string', 'max:255'],
            'barang_id' => ['nullable', 'string', 'exists:barangs,id'],
        ];
        $rules += $stock ? [
            'category' => ['nullable', 'string', 'exists:barangs,category'],
            'stock_state' => ['nullable', 'in:available,low,empty'],
        ] : [
            'start_date' => ['nullable', 'string'],
            'end_date' => ['nullable', 'string'],
            'pengguna_id' => ['nullable', 'integer', 'exists:users,id'],
            'supplier_id' => ['nullable', 'string', 'exists:suppliers,id'],
            'status' => ['nullable', $kind === 'keluar' ? 'in:all,active,cancelled,corrected' : 'in:all,active,cancelled'],
        ];
        $filters = $request->validate($rules, [
            '*.exists' => 'Pilihan filter tidak tersedia.',
            '*.in' => 'Pilihan filter tidak valid.',
            '*.string' => 'Format filter tidak valid.',
            '*.integer' => 'Pilihan pengguna tidak valid.',
            'q.max' => 'Pencarian maksimal 255 karakter.',
        ]);
        foreach (['start_date', 'end_date'] as $field) {
            if (! empty($filters[$field])) {
                $filters[$field] = InventoryDate::parse($filters[$field], $field)->format('Y-m-d');
            }
        }
        if (! empty($filters['start_date']) && ! empty($filters['end_date'])
            && InventoryDate::parse($filters['start_date'], 'start_date') > InventoryDate::parse($filters['end_date'], 'end_date')) {
            throw ValidationException::withMessages(['end_date' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.']);
        }

        return $filters;
    }

    private function filterOptions(bool $stock): array
    {
        $options = ['items' => Barang::orderBy('name')->get(['id', 'name'])];
        if ($stock) {
            $options['categories'] = Barang::whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
        } else {
            $options['users'] = User::orderBy('name')->get(['id', 'name']);
            $options['suppliers'] = Supplier::orderBy('name')->get(['id', 'name']);
        }

        return $options;
    }

    private function barangMasukQuery(string $search, array $filters = []): Builder
    {
        return BarangMasuk::query()
            ->when($filters['barang_id'] ?? null, fn ($query, $value) => $query->where('barang_id', $value))
            ->when($filters['pengguna_id'] ?? null, fn ($query, $value) => $query->where('pengguna_id', $value))
            ->when($filters['start_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_masuk', '>=', $value))
            ->when($filters['end_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_masuk', '<=', $value))
            ->when(($filters['status'] ?? '') === 'active', fn ($query) => $query->whereNull('reversed_at'))
            ->when(($filters['status'] ?? '') === 'cancelled', fn ($query) => $query->whereNotNull('reversed_at'))
            ->when($filters['supplier_id'] ?? null, fn ($query, $value) => $query->where('supplier_id', $value))
            ->with(['pengguna:id,name', 'barang:id,name', 'supplier:id,name'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $innerQuery) use ($search): void {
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
                        ->orWhereHas('supplier', fn ($suppliers) => $suppliers->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('barang', fn ($items) => $items->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('pengguna', function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
    }

    private function barangKeluarQuery(string $search, array $filters = []): Builder
    {
        return BarangKeluar::query()
            ->when($filters['barang_id'] ?? null, fn ($query, $value) => $query->where('barang_id', $value))
            ->when($filters['pengguna_id'] ?? null, fn ($query, $value) => $query->where('pengguna_id', $value))
            ->when($filters['start_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_keluar', '>=', $value))
            ->when($filters['end_date'] ?? null, fn ($query, $value) => $query->whereDate('tanggal_keluar', '<=', $value))
            ->when(($filters['status'] ?? '') === 'active', fn ($query) => $query->whereNull('reversed_at'))
            ->when(($filters['status'] ?? '') === 'cancelled', fn ($query) => $query->whereNotNull('reversed_at')->whereNull('replaced_by_id'))
            ->when(($filters['status'] ?? '') === 'corrected', fn ($query) => $query->whereNotNull('reversed_at')->whereNotNull('replaced_by_id'))
            ->with(['pengguna:id,name', 'barang:id,name', 'replacedBy:id,kode_barang_keluar', 'replaces:id,kode_barang_keluar'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_keluar', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('jumlah_keluar', 'like', "%{$search}%")
                        ->orWhere('tanggal_keluar', 'like', "%{$search}%")
                        ->when(InventoryDate::tryParse($search), fn ($dates, $day) => $dates->orWhere('tanggal_keluar', $day->format('Y-m-d')))
                        ->when(preg_match('/^BK-(\d{1,19})$/i', $search, $matches) === 1, function ($idQuery) use ($matches): void {
                            $idQuery->orWhere('id', ltrim($matches[1], '0') ?: '0');
                        })
                        ->orWhereHas('barang', fn ($items) => $items->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('pengguna', function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
    }

    private function transactionSummary(Builder $query, string $amountColumn): array
    {
        $column = match ($amountColumn) {
            'total_harga' => 'total_harga',
            'total_hpp' => 'total_hpp',
        };
        $summary = (clone $query)->toBase()->selectRaw("COUNT(CASE WHEN reversed_at IS NULL THEN 1 END) AS active_count, COUNT(CASE WHEN reversed_at IS NOT NULL THEN 1 END) AS cancelled_count, COALESCE(SUM(CASE WHEN reversed_at IS NULL THEN {$column} ELSE 0 END), 0) AS active_total")->first();

        return ['active_count' => (int) $summary->active_count, 'cancelled_count' => (int) $summary->cancelled_count,
            'active_total' => (string) $summary->active_total, 'amount_label' => $column === 'total_hpp' ? 'Total HPP Aktif' : 'Total Harga Aktif'];
    }

    private function reportColumns(array $widths, array $center, array $right): array
    {
        return array_map(fn ($index, $width): array => ['width' => $width.'%',
            'align' => in_array($index, $center, true) ? 'center' : (in_array($index, $right, true) ? 'right' : 'left')], array_keys($widths), $widths);
    }

    private function filteredStocks(string $search, array $filters = []): Collection
    {
        $items = Barang::query()->get(['id', 'category', 'minimum_stock'])->keyBy('id');

        return $this->stockData()
            ->filter(function (array $stock) use ($filters, $items): bool {
                $item = $items->get($stock['item_id']);
                if (filled($filters['barang_id'] ?? null) && $stock['item_id'] !== $filters['barang_id']) {
                    return false;
                }
                if (filled($filters['category'] ?? null) && $item?->category !== $filters['category']) {
                    return false;
                }

                return match ($filters['stock_state'] ?? '') {
                    'available' => $stock['stock'] > ($item?->minimum_stock ?? 0),
                    'low' => $stock['stock'] > 0 && $stock['stock'] <= ($item?->minimum_stock ?? 0),
                    'empty' => $stock['stock'] === 0,
                    default => true,
                };
            })->values()
            ->when($search !== '', function (Collection $collection) use ($search): Collection {
                $keyword = mb_strtolower($search);

                return $collection->filter(function (array $stock) use ($keyword): bool {
                    return str_contains(mb_strtolower($stock['inventory_id']), $keyword)
                        || str_contains(mb_strtolower($stock['item_id']), $keyword)
                        || str_contains(mb_strtolower($stock['item_name']), $keyword)
                        || str_contains(mb_strtolower((string) $stock['stock']), $keyword)
                        || str_contains(mb_strtolower((string) $stock['hpp']), $keyword);
                })->values();
            });
    }

    private function stockData(): Collection
    {
        return app(InventoryStockService::class)->rows();
    }

    private function generateInventoryId(string $itemId): string
    {
        if (preg_match('/^BRG-(\d+)$/', $itemId, $matches) === 1) {
            return 'INV-'.str_pad((string) ((int) $matches[1]), 3, '0', STR_PAD_LEFT);
        }

        $fallback = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $itemId));

        if ($fallback === '') {
            return 'INV-000';
        }

        return 'INV-'.$fallback;
    }
}
