<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PersediaanController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $stocks = $this->stockData()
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

    private function stockData(): Collection
    {
        return collect([
            ['inventory_id' => 'INV-001', 'item_id' => 'BRG-001', 'item_name' => 'Aki NS40', 'stock' => 110, 'hpp' => 520000],
            ['inventory_id' => 'INV-002', 'item_id' => 'BRG-002', 'item_name' => 'Aki N70', 'stock' => 75, 'hpp' => 810000],
            ['inventory_id' => 'INV-003', 'item_id' => 'BRG-003', 'item_name' => 'Oli Mesin 5W-30', 'stock' => 230, 'hpp' => 118000],
            ['inventory_id' => 'INV-004', 'item_id' => 'BRG-004', 'item_name' => 'Filter Udara', 'stock' => 156, 'hpp' => 62000],
            ['inventory_id' => 'INV-005', 'item_id' => 'BRG-005', 'item_name' => 'Kampas Rem Depan', 'stock' => 94, 'hpp' => 132000],
            ['inventory_id' => 'INV-006', 'item_id' => 'BRG-006', 'item_name' => 'Coolant Radiator', 'stock' => 182, 'hpp' => 54000],
            ['inventory_id' => 'INV-007', 'item_id' => 'BRG-007', 'item_name' => 'Busi Iridium', 'stock' => 267, 'hpp' => 70000],
            ['inventory_id' => 'INV-008', 'item_id' => 'BRG-008', 'item_name' => 'Wiper Blade 18"', 'stock' => 143, 'hpp' => 36000],
            ['inventory_id' => 'INV-009', 'item_id' => 'BRG-009', 'item_name' => 'Ban Dalam 14"', 'stock' => 172, 'hpp' => 43000],
            ['inventory_id' => 'INV-010', 'item_id' => 'BRG-010', 'item_name' => 'Ban Luar 14"', 'stock' => 66, 'hpp' => 290000],
            ['inventory_id' => 'INV-011', 'item_id' => 'BRG-011', 'item_name' => 'Lampu LED H4', 'stock' => 121, 'hpp' => 102000],
            ['inventory_id' => 'INV-012', 'item_id' => 'BRG-012', 'item_name' => 'Kabel Jumper', 'stock' => 57, 'hpp' => 165000],
        ]);
    }
}
