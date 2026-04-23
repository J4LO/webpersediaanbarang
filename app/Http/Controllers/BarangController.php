<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class BarangController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $items = $this->itemData()
            ->when($search !== '', function (Collection $collection) use ($search): Collection {
                $keyword = mb_strtolower($search);

                return $collection->filter(function (array $item) use ($keyword): bool {
                    return str_contains(mb_strtolower($item['name']), $keyword)
                        || str_contains(mb_strtolower($item['id']), $keyword)
                        || str_contains(mb_strtolower($item['category']), $keyword)
                        || str_contains(mb_strtolower($item['unit']), $keyword)
                        || str_contains(mb_strtolower((string) $item['price']), $keyword);
                })->values();
            });

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $paginatedItems = new LengthAwarePaginator(
            $items->forPage($currentPage, $perPage)->values(),
            $items->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );

        $paginatedItems->appends($request->query());

        return view('barang.index', [
            'items' => $paginatedItems,
            'search' => $search,
        ]);
    }

    private function itemData(): Collection
    {
        return collect([
            ['id' => 'BRG-001', 'name' => 'Aki NS40', 'category' => 'Aki Kendaraan', 'unit' => 'Unit', 'price' => 625000],
            ['id' => 'BRG-002', 'name' => 'Aki N70', 'category' => 'Aki Kendaraan', 'unit' => 'Unit', 'price' => 920000],
            ['id' => 'BRG-003', 'name' => 'Oli Mesin 5W-30', 'category' => 'Pelumas', 'unit' => 'Botol', 'price' => 145000],
            ['id' => 'BRG-004', 'name' => 'Filter Udara', 'category' => 'Sparepart', 'unit' => 'Pcs', 'price' => 85000],
            ['id' => 'BRG-005', 'name' => 'Kampas Rem Depan', 'category' => 'Sparepart', 'unit' => 'Set', 'price' => 175000],
            ['id' => 'BRG-006', 'name' => 'Coolant Radiator', 'category' => 'Chemical', 'unit' => 'Botol', 'price' => 78000],
            ['id' => 'BRG-007', 'name' => 'Busi Iridium', 'category' => 'Sparepart', 'unit' => 'Pcs', 'price' => 98000],
            ['id' => 'BRG-008', 'name' => 'Wiper Blade 18"', 'category' => 'Aksesoris', 'unit' => 'Pcs', 'price' => 52000],
            ['id' => 'BRG-009', 'name' => 'Ban Dalam 14"', 'category' => 'Ban', 'unit' => 'Pcs', 'price' => 64000],
            ['id' => 'BRG-010', 'name' => 'Ban Luar 14"', 'category' => 'Ban', 'unit' => 'Pcs', 'price' => 385000],
            ['id' => 'BRG-011', 'name' => 'Lampu LED H4', 'category' => 'Kelistrikan', 'unit' => 'Pcs', 'price' => 132000],
            ['id' => 'BRG-012', 'name' => 'Kabel Jumper', 'category' => 'Tools', 'unit' => 'Set', 'price' => 210000],
        ]);
    }
}
