<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class BarangController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $items = $this->allItems($request)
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

    public function create(Request $request): View
    {
        return view('barang.create', [
            'generatedId' => $this->generateBarangId($this->allItems($request)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $payload = [
            'id' => $this->generateBarangId($this->allItems($request)),
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit' => $validated['unit'],
            'price' => (float) $validated['price'],
        ];

        $customItems = collect($request->session()->get('custom_items', []))
            ->push($payload)
            ->values()
            ->all();

        $request->session()->put('custom_items', $customItems);

        return redirect()
            ->route('barang.index')
            ->with('status', __('Barang berhasil ditambahkan.'));
    }

    public function edit(Request $request, string $barangId): View
    {
        return view('barang.edit', [
            'item' => $this->findItemOrFail($request, $barangId),
        ]);
    }

    public function update(Request $request, string $barangId): RedirectResponse
    {
        $this->findItemOrFail($request, $barangId);
        $validated = $this->validatePayload($request);

        $overrides = collect($request->session()->get('item_overrides', []));
        $overrides->put($barangId, [
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit' => $validated['unit'],
            'price' => (float) $validated['price'],
        ]);

        $request->session()->put('item_overrides', $overrides->all());

        return redirect()
            ->route('barang.index')
            ->with('status', __('Barang berhasil diperbarui.'));
    }

    private function allItems(Request $request): Collection
    {
        $overrides = collect($request->session()->get('item_overrides', []));

        return $this->itemData()
            ->concat(collect($request->session()->get('custom_items', [])))
            ->map(function (array $item) use ($overrides): array {
                $itemId = (string) ($item['id'] ?? '');
                $override = $overrides->get($itemId, []);

                if (! is_array($override)) {
                    return $item;
                }

                return array_merge($item, $override);
            })
            ->values();
    }

    private function generateBarangId(Collection $items): string
    {
        $latestNumber = (int) $items
            ->map(function (array $item): int {
                if (preg_match('/^BRG-(\d+)$/', (string) ($item['id'] ?? ''), $matches) !== 1) {
                    return 0;
                }

                return (int) $matches[1];
            })
            ->max();

        return 'BRG-' . str_pad((string) ($latestNumber + 1), 3, '0', STR_PAD_LEFT);
    }

    private function findItemOrFail(Request $request, string $barangId): array
    {
        $item = $this->allItems($request)
            ->first(fn (array $entry): bool => (string) ($entry['id'] ?? '') === $barangId);

        if (! is_array($item)) {
            abort(404);
        }

        return $item;
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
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
