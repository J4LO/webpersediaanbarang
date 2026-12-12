<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Services\InventoryStockService;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
        $search = trim((string) $request->query('q', ''));
        $entries = $this->barangMasukQuery($search)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('laporan.barang-masuk', [
            'entries' => $entries,
            'search' => $search,
            'summary' => $this->transactionSummary($this->barangMasukQuery($search), 'total_harga'),
        ]);
    }

    public function exportBarangMasuk(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $entries = $this->barangMasukQuery($search)
            ->latest('tanggal_masuk')
            ->latest('id')
            ->get();

        $rows = $entries->map(fn (BarangMasuk $entry): array => [
            $entry->displayCode(), $entry->barang_id, $entry->barang?->name ?? '-',
            $entry->pengguna?->name ?? '-', $entry->supplier?->name ?? $entry->supplier_name ?? '-',
            number_format((int) $entry->jumlah_barang, 0, ',', '.'),
            InventoryDisplay::date($entry->tanggal_masuk).($entry->reversed_at ? ' (Dibatalkan)' : ''),
            InventoryDisplay::rupiah($entry->total_harga),
        ])->all();

        return $this->streamPdfDownload(
            'Laporan Barang Masuk', 'laporan_barang_masuk',
            ['ID Barang Masuk', 'ID Barang', 'Nama Barang', 'Pengguna', 'Supplier', 'Jumlah Barang', 'Tanggal Masuk', 'Total Harga'],
            $rows, 'landscape',
            $this->reportColumns([12, 9, 17, 12, 14, 8, 11, 13], [5], [7]),
            $this->transactionSummary($this->barangMasukQuery($search), 'total_harga')
        );
    }

    public function barangKeluarIndex(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $entries = $this->barangKeluarQuery($search)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('laporan.barang-keluar', [
            'entries' => $entries,
            'search' => $search,
            'summary' => $this->transactionSummary($this->barangKeluarQuery($search), 'total_hpp'),
        ]);
    }

    public function exportBarangKeluar(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $entries = $this->barangKeluarQuery($search)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->get();

        $rows = $entries->map(fn (BarangKeluar $entry): array => [
            $entry->displayCode(), $entry->pengguna?->name ?? '-', $entry->barang_id,
            $entry->barang?->name ?? '-', number_format((int) $entry->jumlah_keluar, 0, ',', '.'),
            InventoryDisplay::date($entry->tanggal_keluar).($entry->reversed_at ? ' (Dibatalkan)' : ''),
            InventoryDisplay::unitHpp($entry->total_hpp, (int) $entry->jumlah_keluar),
            InventoryDisplay::rupiah($entry->total_hpp),
        ])->all();

        return $this->streamPdfDownload(
            'Laporan Barang Keluar', 'laporan_barang_keluar',
            ['ID Barang Keluar', 'Pengguna', 'ID Barang', 'Nama Barang', 'Jumlah Keluar', 'Tanggal Keluar', 'HPP per Unit', 'Total HPP'],
            $rows, 'landscape',
            $this->reportColumns([12, 13, 9, 17, 8, 11, 13, 13], [4], [6, 7]),
            $this->transactionSummary($this->barangKeluarQuery($search), 'total_hpp')
        );
    }

    public function stockIndex(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $stocks = $this->filteredStocks($search);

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
        ]);
    }

    public function exportStock(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $stocks = $this->filteredStocks($search);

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
            'Laporan Stock Persediaan',
            'laporan_stock',
            ['ID Persediaan', 'ID Barang', 'Nama Barang', 'Stok', 'HPP rata-rata saldo', 'Nilai Persediaan'],
            $rows,
            'landscape'
        );
    }

    private function barangMasukQuery(string $search): Builder
    {
        return BarangMasuk::query()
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

    private function barangKeluarQuery(string $search): Builder
    {
        return BarangKeluar::query()
            ->with(['pengguna:id,name', 'barang:id,name'])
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

    private function filteredStocks(string $search): Collection
    {
        return $this->stockData()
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
