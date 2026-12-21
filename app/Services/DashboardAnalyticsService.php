<?php

namespace App\Services;

use App\Models\BarangMasuk;
use App\Models\BarangKeluar;
use App\Models\User;
use App\Support\InventoryDate;
use App\Support\InventoryDisplay;
use App\Support\InventoryTime;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DashboardAnalyticsService
{
    public const PERIOD_OPTIONS = [
        'today' => 'Hari Ini',
        'week' => 'Minggu Ini',
        'month' => 'Bulan Ini',
        '3_months' => '3 Bulan Terakhir',
        '6_months' => '6 Bulan Terakhir',
        'year' => 'Tahun Ini',
        'custom' => 'Rentang Tanggal',
    ];

    public function __construct(
        private readonly InventoryStockService $stockService,
        private readonly InventoryAgingService $agingService,
    ) {}

    public function resolvePeriod(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', 'in:'.implode(',', array_keys(self::PERIOD_OPTIONS))],
            'start_date' => ['nullable', 'string'],
            'end_date' => ['nullable', 'string'],
        ], [
            'period.in' => 'Pilihan periode dashboard tidak valid.',
        ]);

        $period = (string) ($validated['period'] ?? 'month');
        $today = InventoryTime::businessToday();

        if ($period === 'custom') {
            if (empty($validated['start_date']) || empty($validated['end_date'])) {
                throw ValidationException::withMessages([
                    'start_date' => empty($validated['start_date']) ? 'Tanggal awal wajib diisi untuk rentang kustom.' : [],
                    'end_date' => empty($validated['end_date']) ? 'Tanggal akhir wajib diisi untuk rentang kustom.' : [],
                ]);
            }

            $startDate = CarbonImmutable::instance(InventoryDate::parse($validated['start_date'], 'start_date'))->startOfDay();
            $endDate = CarbonImmutable::instance(InventoryDate::parse($validated['end_date'], 'end_date'))->startOfDay();

            if ($startDate->greaterThan($endDate)) {
                throw ValidationException::withMessages([
                    'end_date' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
                ]);
            }
        } else {
            [$startDate, $endDate] = match ($period) {
                'today' => [$today, $today],
                'week' => [$today->startOfWeek(CarbonInterface::MONDAY), $today->endOfWeek(CarbonInterface::SUNDAY)],
                '3_months' => [$today->subMonthsNoOverflow(2)->startOfMonth(), $today->endOfMonth()],
                '6_months' => [$today->subMonthsNoOverflow(5)->startOfMonth(), $today->endOfMonth()],
                'year' => [$today->startOfYear(), $today->endOfYear()],
                default => [$today->startOfMonth(), $today->endOfMonth()],
            };
        }

        $label = self::PERIOD_OPTIONS[$period] ?? 'Bulan Ini';
        $rangeText = $startDate->isSameDay($endDate)
            ? $startDate->format('d-m-Y')
            : $startDate->format('d-m-Y').' s/d '.$endDate->format('d-m-Y');

        return [
            'period' => $period,
            'label' => $label,
            'range_text' => $rangeText,
            'start' => $startDate,
            'end' => $endDate,
            'start_date' => $period === 'custom' ? $startDate->format('Y-m-d') : ($validated['start_date'] ?? ''),
            'end_date' => $period === 'custom' ? $endDate->format('Y-m-d') : ($validated['end_date'] ?? ''),
            'is_custom' => $period === 'custom',
            'is_default' => $period === 'month',
        ];
    }

    public function build(array $periodFilter, ?User $viewer = null): array
    {
        $startYmd = $periodFilter['start']->format('Y-m-d');
        $endYmd = $periodFilter['end']->format('Y-m-d');

        $fifoReady = $this->stockService->ready();
        $stockRows = $this->stockService->rows();
        $activeRows = $stockRows->filter(fn (array $row): bool => (bool) ($row['is_active'] ?? true))->values();

        // Determine active items with at least one valid (non-cancelled) incoming receipt.
        $activeItemIds = $activeRows->pluck('item_id')->all();
        $validReceiptItems = $activeItemIds === []
            ? []
            : array_flip(
                BarangMasuk::query()
                    ->whereIn('barang_id', $activeItemIds)
                    ->whereNull('reversed_at')
                    ->distinct()
                    ->pluck('barang_id')
                    ->all()
            );

        // Card 1: Total Jenis Barang (active masters)
        $totalActiveItems = $activeRows->count();

        // Card 2 & 3: Active period inflow/outflow quantities (business date)
        $totalIncoming = (int) BarangMasuk::query()
            ->whereNull('reversed_at')
            ->whereBetween('tanggal_masuk', [$startYmd, $endYmd])
            ->sum('jumlah_barang');

        $totalOutgoing = (int) BarangKeluar::query()
            ->whereNull('reversed_at')
            ->whereBetween('tanggal_keluar', [$startYmd, $endYmd])
            ->sum('jumlah_keluar');

        // Card 4 & 5: Actual FIFO remaining balance & valuation across all active batches
        $totalStock = (int) $stockRows->sum('stock');
        $totalValue = BigDecimal::of('0.00');
        foreach ($stockRows as $row) {
            if (($row['inventory_value'] ?? null) !== null) {
                $totalValue = $totalValue->plus(BigDecimal::of((string) $row['inventory_value']));
            }
        }
        $totalValueFormatted = $fifoReady
            ? InventoryDisplay::rupiah((string) $totalValue->toScale(2, RoundingMode::HalfUp))
            : 'Belum direkonsiliasi';

        // Graphic 2 + Card 6: Inventory Condition across active items only
        $safeCount = 0;
        $lowCount = 0;
        $emptyCount = 0;
        $unstockedCount = 0;
        $anomalies = [];

        foreach ($activeRows as $row) {
            $stock = (int) $row['stock'];
            $minStock = (int) $row['minimum_stock'];
            $itemId = (string) $row['item_id'];

            if ($stock < 0) {
                $anomalies[] = [
                    'item_id' => $itemId,
                    'item_name' => $row['item_name'],
                    'stock' => $stock,
                ];

                continue;
            }

            if ($stock === 0) {
                if (isset($validReceiptItems[$itemId])) {
                    $emptyCount++;
                } else {
                    $unstockedCount++;
                }
            } elseif ($minStock > 0 && $stock <= $minStock) {
                $lowCount++;
            } else {
                $safeCount++;
            }
        }

        // Also catch negative anomaly on inactive items if any exist
        foreach ($stockRows as $row) {
            if (! ($row['is_active'] ?? true) && (int) $row['stock'] < 0) {
                $anomalies[] = [
                    'item_id' => $row['item_id'],
                    'item_name' => $row['item_name'],
                    'stock' => (int) $row['stock'],
                ];
            }
        }

        $attentionTotal = $emptyCount + $lowCount;
        $attentionSubtitle = "{$emptyCount} habis · {$lowCount} menipis";
        if (count($anomalies) > 0) {
            $attentionSubtitle .= ' · '.count($anomalies).' anomali';
        }

        $canReadStock = $viewer?->hasPermission('data_persediaan', 'read') ?? false;

        $conditionCategories = [
            [
                'key' => 'safe',
                'label' => 'Stok Aman',
                'count' => $safeCount,
                'percent' => $totalActiveItems > 0 ? round(($safeCount / $totalActiveItems) * 100, 1) : 0.0,
                'color' => '#16A34A',
                'url' => $canReadStock ? route('persediaan.index', ['stock_state' => 'available']) : null,
            ],
            [
                'key' => 'low',
                'label' => 'Stok Menipis',
                'count' => $lowCount,
                'percent' => $totalActiveItems > 0 ? round(($lowCount / $totalActiveItems) * 100, 1) : 0.0,
                'color' => '#EAB308',
                'url' => $canReadStock ? route('persediaan.index', ['stock_state' => 'low']) : null,
            ],
            [
                'key' => 'empty',
                'label' => 'Stok Habis',
                'count' => $emptyCount,
                'percent' => $totalActiveItems > 0 ? round(($emptyCount / $totalActiveItems) * 100, 1) : 0.0,
                'color' => '#DC2626',
                'url' => $canReadStock ? route('persediaan.index', ['stock_state' => 'empty']) : null,
            ],
            [
                'key' => 'unstocked',
                'label' => 'Belum Ada Stok',
                'count' => $unstockedCount,
                'percent' => $totalActiveItems > 0 ? round(($unstockedCount / $totalActiveItems) * 100, 1) : 0.0,
                'color' => '#94A3B8',
                'url' => $canReadStock ? route('persediaan.index', ['stock_state' => 'empty']) : null,
            ],
        ];

        // Graphic 1: Movement Trend Line Chart matching periodFilter strictly
        $trend = $this->buildMovementTrend($periodFilter['period'], $periodFilter['start'], $periodFilter['end']);

        // Graphic 3: Independent Batch Aging Distribution
        $aging = $this->agingService->distribution();

        $summaryCards = [
            [
                'key' => 'total_items',
                'title' => 'Total Jenis Barang',
                'value' => number_format($totalActiveItems, 0, ',', '.'),
                'raw_value' => $totalActiveItems,
                'subtitle' => 'Jenis barang aktif',
                'icon' => 'boxes',
            ],
            [
                'key' => 'total_in',
                'title' => 'Total Barang Masuk',
                'value' => number_format($totalIncoming, 0, ',', '.'),
                'raw_value' => $totalIncoming,
                'subtitle' => 'Unit · '.$periodFilter['label'],
                'icon' => 'arrow-down-to-line',
            ],
            [
                'key' => 'total_out',
                'title' => 'Total Barang Keluar',
                'value' => number_format($totalOutgoing, 0, ',', '.'),
                'raw_value' => $totalOutgoing,
                'subtitle' => 'Unit · '.$periodFilter['label'],
                'icon' => 'arrow-up-from-line',
            ],
            [
                'key' => 'total_stock',
                'title' => 'Total Persediaan',
                'value' => number_format($totalStock, 0, ',', '.'),
                'raw_value' => $totalStock,
                'subtitle' => 'Unit tersedia saat ini',
                'icon' => 'archive',
            ],
            [
                'key' => 'inventory_value',
                'title' => 'Nilai Persediaan',
                'value' => $totalValueFormatted,
                'raw_value' => $fifoReady ? (string) $totalValue->toScale(2, RoundingMode::HalfUp) : null,
                'subtitle' => 'Nilai stok saat ini',
                'icon' => 'wallet',
                'is_warning' => ! $fifoReady,
            ],
            [
                'key' => 'attention_stock',
                'title' => 'Stok Perlu Perhatian',
                'value' => number_format($attentionTotal, 0, ',', '.'),
                'raw_value' => $attentionTotal,
                'subtitle' => $attentionSubtitle,
                'icon' => 'triangle-alert',
                'is_warning' => $attentionTotal > 0,
            ],
        ];

        return [
            'fifoReady' => $fifoReady,
            'periodFilter' => $periodFilter,
            'summaryCards' => $summaryCards,
            'anomalies' => $anomalies,
            'conditionSummary' => [
                'total_active' => $totalActiveItems,
                'attention_total' => $attentionTotal,
                'categories' => $conditionCategories,
            ],
            'agingSummary' => $aging,
            'trendSummary' => $trend,
            'chartData' => [
                'trend' => $trend,
                'condition' => [
                    'total' => $totalActiveItems,
                    'labels' => array_column($conditionCategories, 'label'),
                    'values' => array_column($conditionCategories, 'count'),
                    'colors' => array_column($conditionCategories, 'color'),
                    'urls' => array_column($conditionCategories, 'url'),
                    'percents' => array_column($conditionCategories, 'percent'),
                ],
                'aging' => [
                    'labels' => array_column($aging['groups'], 'label'),
                    'values' => array_column($aging['groups'], 'quantity'),
                    'colors' => array_column($aging['groups'], 'color'),
                    'batches' => array_column($aging['groups'], 'batches'),
                    'total_aged_stock' => $aging['total_aged_stock'],
                    'total_batch_stock' => $aging['total_batch_stock'],
                    'future_stock' => $aging['future_stock'],
                ],
            ],
        ];
    }

    private function buildMovementTrend(string $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $startYmd = $start->format('Y-m-d');
        $endYmd = $end->format('Y-m-d');

        $incomingByDay = BarangMasuk::query()
            ->whereNull('reversed_at')
            ->whereBetween('tanggal_masuk', [$startYmd, $endYmd])
            ->selectRaw('DATE(tanggal_masuk) as day, COALESCE(SUM(jumlah_barang), 0) as total')
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn ($v): int => (int) $v)
            ->all();

        $outgoingByDay = BarangKeluar::query()
            ->whereNull('reversed_at')
            ->whereBetween('tanggal_keluar', [$startYmd, $endYmd])
            ->selectRaw('DATE(tanggal_keluar) as day, COALESCE(SUM(jumlah_keluar), 0) as total')
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn ($v): int => (int) $v)
            ->all();

        $buckets = $this->resolveBuckets($period, $start, $end);
        $labels = [];
        $tooltips = [];
        $incomingSeries = [];
        $outgoingSeries = [];

        foreach ($buckets as $bucket) {
            $inSum = 0;
            $outSum = 0;
            $cursor = $bucket['start'];
            while ($cursor->lessThanOrEqualTo($bucket['end'])) {
                $ymd = $cursor->format('Y-m-d');
                $inSum += (int) ($incomingByDay[$ymd] ?? 0);
                $outSum += (int) ($outgoingByDay[$ymd] ?? 0);
                $cursor = $cursor->addDay();
            }

            $labels[] = $bucket['label'];
            $tooltips[] = $bucket['tooltip'];
            $incomingSeries[] = $inSum;
            $outgoingSeries[] = $outSum;
        }

        $totalIn = array_sum($incomingSeries);
        $totalOut = array_sum($outgoingSeries);

        return [
            'granularity' => $this->resolveGranularity($period, $start, $end),
            'labels' => $labels,
            'tooltips' => $tooltips,
            'incoming' => $incomingSeries,
            'outgoing' => $outgoingSeries,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'has_data' => ($totalIn + $totalOut) > 0,
        ];
    }

    private function resolveGranularity(string $period, CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($period === 'today') {
            return 'daily';
        }
        if (in_array($period, ['week', 'month'], true)) {
            return 'daily';
        }
        if ($period === '3_months') {
            return 'weekly';
        }
        if (in_array($period, ['6_months', 'year'], true)) {
            return 'monthly';
        }

        $days = (int) $start->diffInDays($end) + 1;
        if ($days <= 31) {
            return 'daily';
        }
        if ($days <= 120) {
            return 'weekly';
        }

        return 'monthly';
    }

    /** @return list<array{start: CarbonImmutable, end: CarbonImmutable, label: string, tooltip: string}> */
    private function resolveBuckets(string $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $granularity = $this->resolveGranularity($period, $start, $end);
        $buckets = [];

        if ($period === 'today' || $start->isSameDay($end)) {
            return [[
                'start' => $start,
                'end' => $end,
                'label' => $start->format('d-m-Y'),
                'tooltip' => 'Tanggal '.$start->format('d-m-Y'),
            ]];
        }

        if ($granularity === 'daily') {
            $cursor = $start;
            while ($cursor->lessThanOrEqualTo($end)) {
                $buckets[] = [
                    'start' => $cursor,
                    'end' => $cursor,
                    'label' => $cursor->format('d/m'),
                    'tooltip' => $cursor->format('d-m-Y'),
                ];
                $cursor = $cursor->addDay();
            }

            return $buckets;
        }

        if ($granularity === 'weekly') {
            $cursor = $start;
            $weekNumber = 1;
            while ($cursor->lessThanOrEqualTo($end)) {
                $weekEnd = $cursor->endOfWeek(CarbonInterface::SUNDAY);
                if ($weekEnd->greaterThan($end)) {
                    $weekEnd = $end;
                }
                $buckets[] = [
                    'start' => $cursor,
                    'end' => $weekEnd,
                    'label' => $cursor->format('d/m').'–'.$weekEnd->format('d/m'),
                    'tooltip' => 'Minggu '.$weekNumber.' ('.$cursor->format('d-m-Y').' s/d '.$weekEnd->format('d-m-Y').')',
                ];
                $cursor = $weekEnd->addDay();
                $weekNumber++;
            }

            return $buckets;
        }

        // monthly buckets partitioned strictly within [$start, $end]
        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $cursor = $start;
        while ($cursor->lessThanOrEqualTo($end)) {
            $monthEnd = $cursor->endOfMonth()->startOfDay();
            if ($monthEnd->greaterThan($end)) {
                $monthEnd = $end;
            }
            $monthLabel = ($monthNames[(int) $cursor->format('n')] ?? $cursor->format('M')).' '.$cursor->format('Y');
            $buckets[] = [
                'start' => $cursor,
                'end' => $monthEnd,
                'label' => $monthLabel,
                'tooltip' => $monthLabel.' ('.$cursor->format('d-m-Y').' s/d '.$monthEnd->format('d-m-Y').')',
            ];
            $cursor = $monthEnd->addDay();
        }

        return $buckets;
    }
}
