<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryStockService;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $items = $this->allItems();
        $suppliers = $this->allSuppliers();
        $dateRange = $this->lastNDates(7);
        $startDate = $dateRange->first();
        $endDate = $dateRange->last();

        $incomingByDay = $this->aggregateByDate(
            BarangMasuk::query()->whereNull('reversed_at'),
            'tanggal_masuk',
            'jumlah_barang',
            $startDate,
            $endDate
        );

        $outgoingByDay = $this->aggregateByDate(
            BarangKeluar::query()->whereNull('reversed_at'),
            'tanggal_keluar',
            'jumlah_keluar',
            $startDate,
            $endDate
        );

        $incomingSeries = $dateRange
            ->map(fn (string $day): int => (int) ($incomingByDay[$day] ?? 0))
            ->values();

        $outgoingSeries = $dateRange
            ->map(fn (string $day): int => (int) ($outgoingByDay[$day] ?? 0))
            ->values();

        $totalIncoming = (int) BarangMasuk::query()->whereNull('reversed_at')->sum('jumlah_barang');
        $totalOutgoing = (int) BarangKeluar::query()->whereNull('reversed_at')->sum('jumlah_keluar');
        $totalStock = app(InventoryStockService::class)->rows()->sum('stock');

        $stockBeforeRange = (int) BarangMasuk::query()->whereNull('reversed_at')
            ->whereDate('tanggal_masuk', '<', $startDate)
            ->sum('jumlah_barang')
            - (int) BarangKeluar::query()->whereNull('reversed_at')
                ->whereDate('tanggal_keluar', '<', $startDate)
                ->sum('jumlah_keluar');

        $runningStock = $stockBeforeRange;
        $stockSeries = $dateRange->map(function (string $day) use ($incomingByDay, $outgoingByDay, &$runningStock): int {
            $runningStock += (int) ($incomingByDay[$day] ?? 0);
            $runningStock -= (int) ($outgoingByDay[$day] ?? 0);

            return $runningStock;
        })->values();

        $userSeries = $this->buildUserSeries($dateRange);

        $categoryDistribution = $items
            ->groupBy(fn (array $item): string => (string) ($item['category'] ?? '-'))
            ->map->count()
            ->sortDesc();

        $categoryTop = $categoryDistribution
            ->take(5);

        $itemNameMap = $items
            ->pluck('name', 'id')
            ->map(fn (mixed $name): string => (string) $name)
            ->all();

        $topIncomingItems = BarangMasuk::query()->whereNull('reversed_at')
            ->select('barang_id')
            ->selectRaw('SUM(jumlah_barang) as total')
            ->groupBy('barang_id')
            ->orderByDesc('total')
            ->limit(7)
            ->get();

        $topOutgoingItems = BarangKeluar::query()->whereNull('reversed_at')
            ->select('barang_id')
            ->selectRaw('SUM(jumlah_keluar) as total')
            ->groupBy('barang_id')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        $summaryCards = [
            [
                'title' => __('Kategori Barang'),
                'value' => $categoryDistribution->count(),
                'subtitle' => __('Dari total :count data barang', ['count' => $items->count()]),
                'sparkline' => $categoryDistribution->take(7)->values()->all(),
            ],
            [
                'title' => __('Pengguna'),
                'value' => User::query()->count(),
                'subtitle' => __('Total akun terdaftar'),
                'sparkline' => $userSeries->all(),
            ],
            [
                'title' => __('Supplier'),
                'value' => $suppliers->count(),
                'subtitle' => __('Total supplier aktif saat ini'),
                'sparkline' => [],
            ],
            [
                'title' => __('Total Barang Masuk'),
                'value' => $totalIncoming,
                'subtitle' => __('Akumulasi barang masuk'),
                'sparkline' => $incomingSeries->all(),
            ],
            [
                'title' => __('Total Barang Keluar'),
                'value' => $totalOutgoing,
                'subtitle' => __('Akumulasi barang keluar'),
                'sparkline' => $outgoingSeries->all(),
            ],
            [
                'title' => __('Total Persediaan Barang'),
                'value' => $totalStock,
                'subtitle' => __('Selisih barang masuk dan keluar'),
                'sparkline' => $stockSeries->all(),
            ],
        ];

        $chartData = [
            'brand' => [
                'labels' => $topIncomingItems
                    ->map(fn (object $row): string => (string) ($itemNameMap[$row->barang_id] ?? $row->barang_id))
                    ->all(),
                'values' => $topIncomingItems
                    ->map(fn (object $row): int => (int) $row->total)
                    ->all(),
            ],
            'category' => [
                'labels' => $categoryTop->keys()->map(fn (mixed $label): string => (string) $label)->all(),
                'values' => $categoryTop->values()->map(fn (mixed $value): int => (int) $value)->all(),
            ],
            'outgoing' => [
                'labels' => $topOutgoingItems
                    ->map(fn (object $row): string => (string) ($itemNameMap[$row->barang_id] ?? $row->barang_id))
                    ->all(),
                'values' => $topOutgoingItems
                    ->map(fn (object $row): int => (int) $row->total)
                    ->all(),
            ],
        ];

        return view('dashboard', [
            'fifoReady' => app(InventoryStockService::class)->ready(),
            'summaryCards' => $summaryCards,
            'chartData' => $chartData,
        ]);
    }

    private function aggregateByDate($query, string $dateColumn, string $sumColumn, string $startDate, string $endDate): array
    {
        return $query
            ->whereBetween($dateColumn, [$startDate, $endDate])
            ->selectRaw("DATE({$dateColumn}) as day, COALESCE(SUM({$sumColumn}), 0) as total")
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn (mixed $value): int => (int) $value)
            ->all();
    }

    private function buildUserSeries(Collection $dateRange): Collection
    {
        $startDate = (string) $dateRange->first();
        $endDate = (string) $dateRange->last();

        $usersBeforeStart = (int) User::query()
            ->whereDate('created_at', '<', $startDate)
            ->count();

        $usersByDay = User::query()
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn (mixed $value): int => (int) $value)
            ->all();

        $runningTotal = $usersBeforeStart;

        return $dateRange->map(function (string $day) use (&$runningTotal, $usersByDay): int {
            $runningTotal += (int) ($usersByDay[$day] ?? 0);

            return $runningTotal;
        });
    }

    private function lastNDates(int $days): Collection
    {
        return collect(range(0, $days - 1))
            ->map(fn (int $offset): string => now()->subDays(($days - 1) - $offset)->toDateString())
            ->values();
    }

    private function allItems(): Collection
    {
        return Barang::query()
            ->orderBy('id')
            ->get(['id', 'name', 'category', 'unit', 'price'])
            ->map(fn (Barang $barang): array => [
                'id' => $barang->id,
                'name' => $barang->name,
                'category' => $barang->category,
                'unit' => $barang->unit,
                'price' => (float) $barang->price,
            ])
            ->values();
    }

    private function allSuppliers(): Collection
    {
        return Supplier::query()
            ->orderBy('id')
            ->get(['id', 'name', 'contact_name', 'email', 'address', 'phone'])
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'contact_name' => $supplier->contact_name,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'phone' => $supplier->phone,
            ])
            ->values();
    }
}
