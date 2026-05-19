<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Supplier;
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
        ]);
    }

    public function exportBarangMasuk(Request $request): Response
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
                $entry->kode_barang_masuk,
                $barangNames->get($entry->barang_id, $entry->barang_id),
                $entry->pengguna?->name ?? '-',
                $supplierNames->get($entry->supplier_id, $entry->supplier_name ?? '-'),
                number_format((int) $entry->jumlah_barang, 0, ',', '.'),
                optional($entry->tanggal_masuk)->translatedFormat('d M Y') ?? '-',
                'Rp ' . number_format((float) $entry->harga_beli, 0, ',', '.'),
                'Rp ' . number_format((float) $entry->total_harga, 0, ',', '.'),
                'Rp ' . number_format((float) $entry->hpp, 0, ',', '.'),
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Barang Masuk',
            'laporan_barang_masuk',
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
        ]);
    }

    public function exportBarangKeluar(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $entries = $this->barangKeluarQuery($search)
            ->latest('tanggal_keluar')
            ->latest('id')
            ->get();

        $barangNames = Barang::query()->pluck('name', 'id');

        $rows = $entries->map(function (BarangKeluar $entry) use ($barangNames): array {
            return [
                $entry->kode_barang_keluar,
                $entry->pengguna?->name ?? '-',
                $barangNames->get($entry->barang_id, $entry->barang_id),
                number_format((int) $entry->jumlah_keluar, 0, ',', '.'),
                optional($entry->tanggal_keluar)->translatedFormat('d M Y') ?? '-',
                'Rp ' . number_format((float) $entry->hpp, 0, ',', '.'),
                'Rp ' . number_format((float) $entry->total_hpp, 0, ',', '.'),
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Barang Keluar',
            'laporan_barang_keluar',
            [
                'Kode',
                'Pengguna',
                'Nama Barang',
                'Jumlah Keluar',
                'Tanggal Keluar',
                'HPP',
                'Total HPP',
            ],
            $rows,
            'landscape'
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
                'Rp ' . number_format((float) $stock['hpp'], 0, ',', '.'),
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Stock Persediaan',
            'laporan_stock',
            ['ID Persediaan', 'ID Barang', 'Nama Barang', 'Stok', 'HPP'],
            $rows,
            'landscape'
        );
    }

    private function barangMasukQuery(string $search): Builder
    {
        return BarangMasuk::query()
            ->with('pengguna:id,name')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_masuk', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('supplier_id', 'like', "%{$search}%")
                        ->orWhere('supplier_name', 'like', "%{$search}%")
                        ->orWhere('jumlah_barang', 'like', "%{$search}%")
                        ->orWhere('tanggal_masuk', 'like', "%{$search}%")
                        ->orWhereHas('pengguna', function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
    }

    private function barangKeluarQuery(string $search): Builder
    {
        return BarangKeluar::query()
            ->with('pengguna:id,name')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $innerQuery) use ($search): void {
                    $innerQuery
                        ->where('kode_barang_keluar', 'like', "%{$search}%")
                        ->orWhere('barang_id', 'like', "%{$search}%")
                        ->orWhere('jumlah_keluar', 'like', "%{$search}%")
                        ->orWhere('tanggal_keluar', 'like', "%{$search}%")
                        ->orWhereHas('pengguna', function (Builder $userQuery) use ($search): void {
                            $userQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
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
        $incomingTotals = BarangMasuk::query()
            ->select('barang_id')
            ->selectRaw('SUM(jumlah_barang) as total_masuk')
            ->groupBy('barang_id');

        $outgoingTotals = BarangKeluar::query()
            ->select('barang_id')
            ->selectRaw('SUM(jumlah_keluar) as total_keluar')
            ->groupBy('barang_id');

        $latestHppSubquery = BarangMasuk::query()
            ->select('hpp')
            ->whereColumn('barang_id', 'barangs.id')
            ->orderByDesc('tanggal_masuk')
            ->orderByDesc('id')
            ->limit(1);

        $stocks = Barang::query()
            ->leftJoinSub($incomingTotals, 'incoming_totals', function ($join): void {
                $join->on('barangs.id', '=', 'incoming_totals.barang_id');
            })
            ->leftJoinSub($outgoingTotals, 'outgoing_totals', function ($join): void {
                $join->on('barangs.id', '=', 'outgoing_totals.barang_id');
            })
            ->select([
                'barangs.id as item_id',
                'barangs.name as item_name',
                'barangs.price as item_price',
            ])
            ->selectRaw('COALESCE(incoming_totals.total_masuk, 0) as total_masuk')
            ->selectRaw('COALESCE(outgoing_totals.total_keluar, 0) as total_keluar')
            ->selectSub($latestHppSubquery, 'latest_hpp')
            ->orderBy('barangs.id')
            ->get();

        return $stocks
            ->values()
            ->map(function (object $stock): array {
                $totalMasuk = (int) $stock->total_masuk;
                $totalKeluar = (int) $stock->total_keluar;
                $itemId = (string) $stock->item_id;

                return [
                    'inventory_id' => $this->generateInventoryId($itemId),
                    'item_id' => $itemId,
                    'item_name' => (string) $stock->item_name,
                    'stock' => $totalMasuk - $totalKeluar,
                    'hpp' => (float) ($stock->latest_hpp ?? $stock->item_price ?? 0),
                ];
            });
    }

    private function generateInventoryId(string $itemId): string
    {
        if (preg_match('/^BRG-(\d+)$/', $itemId, $matches) === 1) {
            return 'INV-' . str_pad((string) ((int) $matches[1]), 3, '0', STR_PAD_LEFT);
        }

        $fallback = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $itemId));

        if ($fallback === '') {
            return 'INV-000';
        }

        return 'INV-' . $fallback;
    }
}
