<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Services\InventoryStockService;
use App\Support\InventoryDisplay;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PersediaanController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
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

        return view('persediaan.index', [
            'stocks' => $paginatedStocks,
            'search' => $search,
        ]);
    }

    public function export(Request $request): Response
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
            'Laporan Data Persediaan',
            'persediaan',
            ['ID Persediaan', 'ID Barang', 'Nama Barang', 'Stok', 'HPP rata-rata saldo', 'Nilai Persediaan'],
            $rows,
            'landscape'
        );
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
