<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Support\InventoryDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FifoInventoryService
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['barang_id' => $message]);
    }

    private function lockItem(string $itemId): Barang
    {
        // Every inventory writer takes this lock, including receipts and reversals.
        if (DB::connection()->getDriverName() === 'sqlite') {
            // SQLite has no row locks; acquire its writer lock before any balance read.
            DB::table('barangs')->where('id', $itemId)->update(['id' => $itemId]);
        }
        $item = Barang::query()->whereKey($itemId)->lockForUpdate()->firstOrFail();
        $this->assertReady($itemId);

        return $item;
    }

    private function assertReady(string $itemId): void
    {
        if (BarangMasuk::where('barang_id', $itemId)->whereNull('remaining_quantity')->exists()
            || BarangKeluar::where('barang_id', $itemId)->whereNull('fifo_processed_at')->exists()) {
            $this->reject('Riwayat barang belum direkonsiliasi. Jalankan audit FIFO dan backfill yang disetujui.');
        }
    }

    private function checkDate(string $itemId, \DateTimeImmutable $date): void
    {
        $lastDate = BarangKeluar::where('barang_id', $itemId)->max('tanggal_keluar');
        if ($lastDate !== null && $date < CarbonImmutable::parse($lastDate, 'UTC')->startOfDay()) {
            $this->reject('Tanggal sebelum pengeluaran terakhir memerlukan rekalkulasi historis terkontrol.');
        }
    }

    public function receive(array $payload): BarangMasuk
    {
        $date = InventoryDate::parse($payload['tanggal_masuk'] ?? null, 'tanggal_masuk');
        $payload['tanggal_masuk'] = $date->format('Y-m-d');

        return InventoryPostingRequest::run('receive', $payload, function () use ($payload, $date): BarangMasuk {
            unset($payload['idempotency_key'], $payload['attachment_digest']);
            $item = $this->lockItem($payload['barang_id']);
            $this->checkDate($payload['barang_id'], $date);
            $quantity = (int) $payload['jumlah_barang'];
            $cost = InventoryMoney::decimal(InventoryMoney::cents((string) $payload['hpp']));
            $payload['harga_beli'] = $cost;
            $payload['total_harga'] = InventoryMoney::decimal(InventoryMoney::total($cost, $quantity));
            $payload['remaining_quantity'] = $quantity;
            $payload['kode_barang_masuk'] = 'BM-'.Str::ulid();
            $entry = BarangMasuk::create($payload);
            $this->notify('stock_in', $entry);
            $this->stockChanged($item, $quantity);

            return $entry;
        });
    }

    public function issue(array $payload): BarangKeluar
    {
        $date = InventoryDate::parse($payload['tanggal_keluar'] ?? null, 'tanggal_keluar');
        $payload['tanggal_keluar'] = $date->format('Y-m-d');

        return InventoryPostingRequest::run('issue', $payload, function () use ($payload, $date): BarangKeluar {
            unset($payload['idempotency_key'], $payload['attachment_digest']);
            $item = $this->lockItem($payload['barang_id']);
            $this->checkDate($payload['barang_id'], $date);
            $quantity = (int) $payload['jumlah_keluar'];
            $batches = $this->eligibleBatches($payload['barang_id'], $date)->lockForUpdate()->get();
            $plan = $this->allocationPlan($batches, $quantity);
            $entry = BarangKeluar::create(array_merge($payload, [
                'kode_barang_keluar' => 'BK-'.Str::ulid(),
                'hpp' => '0.00', 'total_hpp' => '0.00', 'fifo_processed_at' => now(),
            ]));
            foreach ($plan['allocations'] as $allocation) {
                $entry->alokasis()->create([
                    'barang_masuk_id' => $allocation['batch']->id,
                    'quantity' => $allocation['quantity'],
                    'unit_cost' => $allocation['unit_cost'],
                    'total_cost' => $allocation['total_cost'],
                ]);
                $allocation['batch']->decrement('remaining_quantity', $allocation['quantity']);
            }
            $entry->update(['total_hpp' => $plan['total_hpp'], 'hpp' => $plan['hpp']]);
            $this->notify('stock_out', $entry);
            $this->stockChanged($item, -$quantity);

            return $entry;
        });
    }

    public function previewIssue(array $payload): array
    {
        $date = InventoryDate::parse($payload['tanggal_keluar'] ?? null, 'tanggal_keluar');

        // Read from one database snapshot without claiming stock or posting requests.
        return DB::transaction(function () use ($payload, $date): array {
            Barang::whereKey($payload['barang_id'])->firstOrFail();
            $this->assertReady($payload['barang_id']);
            $this->checkDate($payload['barang_id'], $date);

            return $this->allocationPlan(
                $this->eligibleBatches($payload['barang_id'], $date)->get(),
                (int) $payload['jumlah_keluar']
            );
        });
    }

    private function eligibleBatches(string $itemId, \DateTimeImmutable $date): Builder
    {
        return BarangMasuk::where('barang_id', $itemId)
            ->whereNull('reversed_at')->where('remaining_quantity', '>', 0)
            ->whereDate('tanggal_masuk', '<=', $date->format('Y-m-d'))
            ->orderBy('tanggal_masuk')->orderBy('id');
    }

    private function allocationPlan(Collection $batches, int $quantity): array
    {
        if ($quantity < 1) {
            $this->reject('Jumlah keluar harus positif.');
        }
        $available = (int) $batches->sum('remaining_quantity');
        if ($available < $quantity) {
            throw ValidationException::withMessages(['jumlah_keluar' => 'Stok tidak mencukupi. Stok tersedia '.$available.' unit, sedangkan jumlah yang diminta '.$quantity.' unit.']);
        }
        $needed = $quantity;
        $total = 0;
        $allocations = [];
        foreach ($batches as $batch) {
            if ($needed === 0) {
                break;
            }
            $take = min($needed, $batch->remaining_quantity);
            $cost = InventoryMoney::total($batch->harga_beli, $take);
            $total += $cost;
            InventoryMoney::decimal($total);
            $allocations[] = [
                'batch' => $batch, 'quantity' => $take,
                'unit_cost' => $batch->harga_beli,
                'total_cost' => InventoryMoney::decimal($cost),
            ];
            $needed -= $take;
        }

        return [
            'available' => $available, 'quantity' => $quantity, 'allocations' => $allocations,
            'total_hpp' => InventoryMoney::decimal($total),
            'hpp' => InventoryMoney::decimal(intdiv($total, $quantity) + (($total % $quantity) * 2 >= $quantity ? 1 : 0)),
        ];
    }

    public function reverse(BarangMasuk|BarangKeluar $entry, int $actorId): void
    {
        DB::transaction(function () use ($entry, $actorId): void {
            $item = $this->lockItem($entry->barang_id);
            $entry = $entry->newQuery()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($entry->reversed_at !== null) {
                return;
            }
            if ($entry instanceof BarangMasuk) {
                if ($entry->alokasis()->exists()) {
                    $this->reject('Penerimaan yang pernah dialokasikan tidak dapat dibatalkan.');
                }
                $entry->remaining_quantity = 0;
            } else {
                $last = BarangKeluar::where('barang_id', $entry->barang_id)->whereNull('reversed_at')
                    ->orderByDesc('tanggal_keluar')->orderByDesc('id')->first();
                if ($last?->id !== $entry->id) {
                    $this->reject('Batalkan pengeluaran aktif terakhir terlebih dahulu.');
                }
                foreach ($entry->alokasis as $allocation) {
                    $allocation->barangMasuk()->increment('remaining_quantity', $allocation->quantity);
                }
            }
            $entry->reversed_at = now();
            $entry->reversed_by = $actorId;
            $entry->save();
            $this->stockChanged($item, $entry instanceof BarangMasuk ? -$entry->jumlah_barang : $entry->jumlah_keluar);
        }, 3);
    }

    private function stockChanged(Barang $item, int $delta): void
    {
        $episodes = InventoryStockEpisodes::available();
        if ($episodes) {
            app(InventoryStockEpisodes::class)->record($item, $delta);
        }
        DB::afterCommit(function () use ($item, $episodes): void {
            try {
                if ($episodes) {
                    app(InventoryStockEpisodes::class)->deliver($item->id);
                } else {
                    app(InventoryNotificationService::class)->checkStock($item);
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }

    private function notify(string $type, BarangMasuk|BarangKeluar $entry): void
    {
        DB::afterCommit(function () use ($type, $entry): void {
            try {
                $service = app(InventoryNotificationService::class);
                $service->transaction($type, $entry);
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }
}
