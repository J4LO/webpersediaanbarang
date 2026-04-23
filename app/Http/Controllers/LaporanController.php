<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsCsv;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    use ExportsCsv;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $transactions = $this->transactionData($search);

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $paginatedTransactions = new LengthAwarePaginator(
            $transactions->forPage($currentPage, $perPage)->values(),
            $transactions->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );

        $paginatedTransactions->appends($request->query());

        $totalIncomingQty = (int) BarangMasuk::query()->sum('jumlah_barang');
        $totalOutgoingQty = (int) BarangKeluar::query()->sum('jumlah_keluar');

        return view('laporan.index', [
            'search' => $search,
            'transactions' => $paginatedTransactions,
            'summary' => [
                'total_incoming_qty' => $totalIncomingQty,
                'total_outgoing_qty' => $totalOutgoingQty,
                'current_stock' => $totalIncomingQty - $totalOutgoingQty,
                'total_incoming_value' => (float) BarangMasuk::query()->sum('total_harga'),
                'total_outgoing_value' => (float) BarangKeluar::query()->sum('total_hpp'),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $search = trim((string) $request->query('q', ''));
        $transactions = $this->transactionData($search);

        $rows = $transactions->map(function (array $transaction): array {
            return [
                $transaction['code'],
                $transaction['type'],
                $transaction['item_id'],
                (int) $transaction['quantity'],
                $transaction['date'],
                (float) $transaction['value'],
            ];
        })->all();

        return $this->streamCsvDownload(
            'laporan',
            ['Kode Transaksi', 'Jenis', 'ID Barang', 'Jumlah', 'Tanggal', 'Nilai'],
            $rows
        );
    }

    private function transactionData(string $search): Collection
    {
        $incomingRows = BarangMasuk::query()
            ->select([
                'kode_barang_masuk',
                'barang_id',
                'jumlah_barang',
                'tanggal_masuk',
                'total_harga',
            ])
            ->get()
            ->map(function (BarangMasuk $entry): array {
                $date = optional($entry->tanggal_masuk)->format('Y-m-d') ?: '';

                return [
                    'code' => (string) $entry->kode_barang_masuk,
                    'type' => 'Masuk',
                    'item_id' => (string) $entry->barang_id,
                    'quantity' => (int) $entry->jumlah_barang,
                    'date' => $date,
                    'date_label' => $date !== '' ? optional($entry->tanggal_masuk)->format('d M Y') : '-',
                    'value' => (float) $entry->total_harga,
                    'sort_key' => $date !== '' ? $date : '0000-00-00',
                ];
            });

        $outgoingRows = BarangKeluar::query()
            ->select([
                'kode_barang_keluar',
                'barang_id',
                'jumlah_keluar',
                'tanggal_keluar',
                'total_hpp',
            ])
            ->get()
            ->map(function (BarangKeluar $entry): array {
                $date = optional($entry->tanggal_keluar)->format('Y-m-d') ?: '';

                return [
                    'code' => (string) $entry->kode_barang_keluar,
                    'type' => 'Keluar',
                    'item_id' => (string) $entry->barang_id,
                    'quantity' => (int) $entry->jumlah_keluar,
                    'date' => $date,
                    'date_label' => $date !== '' ? optional($entry->tanggal_keluar)->format('d M Y') : '-',
                    'value' => (float) $entry->total_hpp,
                    'sort_key' => $date !== '' ? $date : '0000-00-00',
                ];
            });

        $rows = $incomingRows
            ->concat($outgoingRows)
            ->sortByDesc(fn (array $row): string => $row['sort_key'] . '|' . $row['code'])
            ->values();

        if ($search === '') {
            return $rows;
        }

        $keyword = mb_strtolower($search);

        return $rows->filter(function (array $row) use ($keyword): bool {
            return str_contains(mb_strtolower($row['code']), $keyword)
                || str_contains(mb_strtolower($row['type']), $keyword)
                || str_contains(mb_strtolower($row['item_id']), $keyword)
                || str_contains(mb_strtolower($row['date']), $keyword)
                || str_contains(mb_strtolower((string) $row['quantity']), $keyword)
                || str_contains(mb_strtolower((string) $row['value']), $keyword);
        })->values();
    }
}
