<?php

namespace App\Http\Controllers;

use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $items = $this->allItems($request);
        $suppliers = $this->allSuppliers($request);
        $dateRange = $this->lastNDates(7);
        $startDate = $dateRange->first();
        $endDate = $dateRange->last();

        $incomingByDay = $this->aggregateByDate(
            BarangMasuk::query(),
            'tanggal_masuk',
            'jumlah_barang',
            $startDate,
            $endDate
        );

        $outgoingByDay = $this->aggregateByDate(
            BarangKeluar::query(),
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

        $totalIncoming = (int) BarangMasuk::query()->sum('jumlah_barang');
        $totalOutgoing = (int) BarangKeluar::query()->sum('jumlah_keluar');
        $totalStock = $totalIncoming - $totalOutgoing;

        $stockBeforeRange = (int) BarangMasuk::query()
                ->whereDate('tanggal_masuk', '<', $startDate)
                ->sum('jumlah_barang')
            - (int) BarangKeluar::query()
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

        $topIncomingItems = BarangMasuk::query()
            ->select('barang_id')
            ->selectRaw('SUM(jumlah_barang) as total')
            ->groupBy('barang_id')
            ->orderByDesc('total')
            ->limit(7)
            ->get();

        $topOutgoingItems = BarangKeluar::query()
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

    private function allSuppliers(Request $request): Collection
    {
        $overrides = collect($request->session()->get('supplier_overrides', []));
        $deletedSupplierIds = collect($request->session()->get('supplier_deleted_ids', []))
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        return $this->supplierData()
            ->concat(collect($request->session()->get('custom_suppliers', [])))
            ->map(function (array $supplier) use ($overrides): array {
                $supplierId = (string) ($supplier['id'] ?? '');
                $override = $overrides->get($supplierId, []);

                if (! is_array($override)) {
                    return $supplier;
                }

                return array_merge($supplier, $override);
            })
            ->reject(fn (array $supplier): bool => in_array((string) ($supplier['id'] ?? ''), $deletedSupplierIds, true))
            ->values();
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

    private function supplierData(): Collection
    {
        return collect([
            [
                'id' => 'SUP-001',
                'name' => 'PT Atlas Niaga',
                'contact_name' => 'Mercy Natalia',
                'email' => 'mercy@atlasniaga.co.id',
                'address' => 'Jl. Dr. Sutomo No. 18, Jakarta Pusat',
                'phone' => '0812-1456-7788',
            ],
            [
                'id' => 'SUP-002',
                'name' => 'CV Bintang Sumber',
                'contact_name' => 'Rizki Pratama',
                'email' => 'rizki@bintangsumber.id',
                'address' => 'Jl. M.H. Thamrin No. 22, Bandung',
                'phone' => '0813-9087-6612',
            ],
            [
                'id' => 'SUP-003',
                'name' => 'PT Cakra Industri',
                'contact_name' => 'Dewi Anggraeni',
                'email' => 'dewi@cakraindustri.com',
                'address' => 'Jl. Pahlawan No. 9, Semarang',
                'phone' => '0821-3344-9001',
            ],
            [
                'id' => 'SUP-004',
                'name' => 'UD Delta Logistik',
                'contact_name' => 'Andri Wijaya',
                'email' => 'andri@deltalogistik.co.id',
                'address' => 'Jl. Ahmad Yani No. 34, Surabaya',
                'phone' => '0819-2233-1100',
            ],
            [
                'id' => 'SUP-005',
                'name' => 'PT Era Konstruksi',
                'contact_name' => 'Fani Oktavia',
                'email' => 'fani@erakonstruksi.id',
                'address' => 'Jl. Sultan Agung No. 11, Yogyakarta',
                'phone' => '0817-4455-7621',
            ],
            [
                'id' => 'SUP-006',
                'name' => 'PT Fortuna Makmur',
                'contact_name' => 'Hendra Setiawan',
                'email' => 'hendra@fortunamakmur.co.id',
                'address' => 'Jl. Kawi Atas No. 7, Malang',
                'phone' => '0822-1888-0092',
            ],
            [
                'id' => 'SUP-007',
                'name' => 'CV Garuda Prima',
                'contact_name' => 'Indah Melati',
                'email' => 'indah@garudaprima.id',
                'address' => 'Jl. Slamet Riyadi No. 55, Solo',
                'phone' => '0813-5534-8210',
            ],
            [
                'id' => 'SUP-008',
                'name' => 'PT Harmoni Abadi',
                'contact_name' => 'Johan Simanjuntak',
                'email' => 'johan@harmoniabadi.com',
                'address' => 'Jl. Gatot Subroto No. 6, Medan',
                'phone' => '0815-6721-3345',
            ],
            [
                'id' => 'SUP-009',
                'name' => 'CV Inti Karya',
                'contact_name' => 'Karin Amelia',
                'email' => 'karin@intikarya.id',
                'address' => 'Jl. Veteran No. 88, Palembang',
                'phone' => '0821-9921-1187',
            ],
            [
                'id' => 'SUP-010',
                'name' => 'PT Jaya Distribusi',
                'contact_name' => 'Lukman Hakim',
                'email' => 'lukman@jayadistribusi.co.id',
                'address' => 'Jl. Diponegoro No. 17, Makassar',
                'phone' => '0812-6677-9913',
            ],
            [
                'id' => 'SUP-011',
                'name' => 'CV Kencana Trada',
                'contact_name' => 'Maya Safitri',
                'email' => 'maya@kencanatrada.id',
                'address' => 'Jl. Bypass Ngurah Rai No. 19, Denpasar',
                'phone' => '0818-7744-2291',
            ],
            [
                'id' => 'SUP-012',
                'name' => 'PT Langit Timur',
                'contact_name' => 'Naufal Ilham',
                'email' => 'naufal@langittimur.com',
                'address' => 'Jl. Yos Sudarso No. 45, Balikpapan',
                'phone' => '0823-1100-5548',
            ],
        ]);
    }
}
