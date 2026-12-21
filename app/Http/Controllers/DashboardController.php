<?php

namespace App\Http\Controllers;

use App\Services\DashboardAnalyticsService;
use App\Support\FilterFlashGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardAnalyticsService $analytics): View
    {
        $periodFilter = $analytics->resolvePeriod($request);
        FilterFlashGuard::isolate($request, ['period', 'start_date', 'end_date']);

        try {
            return view('dashboard', $analytics->build($periodFilter, $request->user()) + [
                'analyticsError' => false,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Gagal memuat data dashboard persediaan FIFO.', [
                'error' => $exception->getMessage(),
                'period' => $periodFilter['period'] ?? 'month',
            ]);

            return view('dashboard', [
                'analyticsError' => true,
                'fifoReady' => false,
                'periodFilter' => $periodFilter,
                'summaryCards' => [],
                'anomalies' => [],
                'conditionSummary' => ['total_active' => 0, 'attention_total' => 0, 'categories' => []],
                'agingSummary' => [
                    'business_date' => now()->format('d-m-Y'),
                    'timezone' => 'Asia/Jakarta',
                    'groups' => [],
                    'total_aged_stock' => 0,
                    'total_batch_stock' => 0,
                    'future_stock' => 0,
                    'future_batches' => 0,
                    'has_stock' => false,
                ],
                'trendSummary' => ['has_data' => false, 'total_in' => 0, 'total_out' => 0],
                'chartData' => [],
            ]);
        }
    }
}
