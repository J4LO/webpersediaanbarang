<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Services\InventoryStockService;
use App\Support\FilterFlashGuard;
use App\Support\InventoryDisplay;
use Illuminate\Http\JsonResponse;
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
        $filters = $this->validateFilters($request);
        FilterFlashGuard::isolate($request, ['q', 'stock_state', 'category']);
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

        $categories = Barang::query()
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('persediaan.index', [
            'stocks' => $paginatedStocks,
            'search' => $search,
            'filters' => $filters,
            'categories' => $categories,
        ]);
    }

    public function show(string $itemId): JsonResponse
    {
        return response()->json(
            app(InventoryStockService::class)->detail($itemId)
        );
    }

    public function export(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        $search = trim((string) ($filters['q'] ?? ''));
        $stocks = $this->filteredStocks($search, $filters);

        $rows = $stocks->map(function (array $stock): array {
            return [
                $stock['inventory_id'],
                $stock['item_id'],
                $stock['item_name'],
                number_format((int) $stock['stock'], 0, ',', '.'),
                $stock['unit'] ?: '-',
                number_format((int) $stock['minimum_stock'], 0, ',', '.'),
                $stock['fifo_ready'] ? InventoryDisplay::rupiah($stock['hpp']) : 'Belum direkonsiliasi',
                $stock['inventory_value'] === null ? '-' : InventoryDisplay::rupiah($stock['inventory_value']),
                $stock['stock_status'],
            ];
        })->all();

        $columnStyles = [
            ['width' => '9%', 'align' => 'left'],
            ['width' => '8%', 'align' => 'left'],
            ['width' => '21%', 'align' => 'left'],
            ['width' => '9%', 'align' => 'center'],
            ['width' => '8%', 'align' => 'left'],
            ['width' => '9%', 'align' => 'center'],
            ['width' => '12%', 'align' => 'right'],
            ['width' => '12%', 'align' => 'right'],
            ['width' => '8%', 'align' => 'center'],
        ];

        return $this->streamPdfDownload(
            'Laporan Data Persediaan',
            'persediaan',
            ['ID Persediaan', 'ID Barang', 'Nama Barang', 'Stok Tersedia', 'Satuan', 'Stok Minimum', 'HPP Rata-rata Saldo', 'Nilai Persediaan', 'Status Stok'],
            $rows,
            'landscape',
            $columnStyles
        );
    }

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'stock_state' => ['nullable', 'in:all,available,low,empty'],
            'category' => ['nullable', 'string', 'max:100'],
        ], [
            'stock_state.in' => 'Pilihan status stok tidak valid.',
        ]);
    }

    private function filteredStocks(string $search, array $filters = []): Collection
    {
        $stockState = (string) ($filters['stock_state'] ?? '');
        $category = (string) ($filters['category'] ?? '');

        return app(InventoryStockService::class)->rows()
            ->filter(function (array $stock) use ($search): bool {
                // Keep active items + any item with non-zero balance (including negative anomaly).
                // Allow inactive zero-stock items to be located when searching explicitly.
                if ($search === '') {
                    return ($stock['is_active'] ?? true) || (int) $stock['stock'] !== 0;
                }

                return true;
            })
            ->when($stockState !== '' && $stockState !== 'all', function (Collection $collection) use ($stockState): Collection {
                return $collection->filter(fn (array $stock): bool => $stock['stock_state'] === $stockState);
            })
            ->when($category !== '', function (Collection $collection) use ($category): Collection {
                return $collection->filter(fn (array $stock): bool => $stock['category'] === $category);
            })
            ->when($search !== '', function (Collection $collection) use ($search): Collection {
                $keyword = mb_strtolower($search);

                return $collection->filter(function (array $stock) use ($keyword): bool {
                    return str_contains(mb_strtolower($stock['inventory_id']), $keyword)
                        || str_contains(mb_strtolower($stock['item_id']), $keyword)
                        || str_contains(mb_strtolower($stock['item_name']), $keyword);
                });
            })
            ->values();
    }
}
