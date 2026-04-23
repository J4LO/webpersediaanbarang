<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsCsv;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    use ExportsCsv;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $transactions = $this->transactionQuery($search)
            ->orderByDesc('transaction_date')
            ->orderByDesc('code')
            ->paginate(10)
            ->withQueryString();

        $transactions->setCollection(
            $transactions->getCollection()->map(function (object $transaction): array {
                $date = (string) ($transaction->transaction_date ?? '');

                return [
                    'code' => (string) $transaction->code,
                    'type' => (string) $transaction->type,
                    'item_id' => (string) $transaction->item_id,
                    'quantity' => (int) $transaction->quantity,
                    'date' => $date,
                    'date_label' => $date !== '' ? Carbon::parse($date)->format('d M Y') : '-',
                    'value' => (float) $transaction->value,
                ];
            })
        );

        $totalIncomingQty = (int) BarangMasuk::query()->sum('jumlah_barang');
        $totalOutgoingQty = (int) BarangKeluar::query()->sum('jumlah_keluar');

        return view('laporan.index', [
            'search' => $search,
            'transactions' => $transactions,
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
        $transactions = $this->transactionQuery($search)
            ->orderByDesc('transaction_date')
            ->orderByDesc('code')
            ->get();

        $rows = $transactions->map(function (object $transaction): array {
            return [
                (string) $transaction->code,
                (string) $transaction->type,
                (string) $transaction->item_id,
                (int) $transaction->quantity,
                (string) $transaction->transaction_date,
                (float) $transaction->value,
            ];
        })->all();

        return $this->streamCsvDownload(
            'laporan',
            ['Kode Transaksi', 'Jenis', 'ID Barang', 'Jumlah', 'Tanggal', 'Nilai'],
            $rows
        );
    }

    private function transactionQuery(string $search): Builder
    {
        $incomingQuery = DB::table('barang_masuks')
            ->selectRaw(
                "kode_barang_masuk as code, 'Masuk' as type, barang_id as item_id, jumlah_barang as quantity, tanggal_masuk as transaction_date, total_harga as value"
            );

        $outgoingQuery = DB::table('barang_keluars')
            ->selectRaw(
                "kode_barang_keluar as code, 'Keluar' as type, barang_id as item_id, jumlah_keluar as quantity, tanggal_keluar as transaction_date, total_hpp as value"
            );

        return DB::query()
            ->fromSub($incomingQuery->unionAll($outgoingQuery), 'transactions')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $innerQuery) use ($search): void {
                    $innerQuery
                        ->where('code', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%")
                        ->orWhere('item_id', 'like', "%{$search}%")
                        ->orWhere('transaction_date', 'like', "%{$search}%")
                        ->orWhere('quantity', 'like', "%{$search}%")
                        ->orWhere('value', 'like', "%{$search}%");
                });
            });
    }
}
