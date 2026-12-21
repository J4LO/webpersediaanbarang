<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\InventoryAuditTrail;
use App\Models\Supplier;
use App\Support\InventoryDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FifoInventoryService
{
    private function reject(string $message, string $field = 'barang_id'): never
    {
        throw ValidationException::withMessages([$field => $message]);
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

    private function checkDate(string $itemId, \DateTimeImmutable $date, ?int $ignoreOutgoingId = null): void
    {
        $query = BarangKeluar::where('barang_id', $itemId);
        if ($ignoreOutgoingId !== null) {
            $query->where('id', '!=', $ignoreOutgoingId);
        }
        $lastDate = $query->max('tanggal_keluar');
        if ($lastDate !== null && $date < CarbonImmutable::parse($lastDate, 'UTC')->startOfDay()) {
            $formattedLastDate = CarbonImmutable::parse($lastDate, 'UTC')->format('d-m-Y');
            $this->reject(
                "Transaksi tidak dapat disimpan karena tanggal yang dipilih lebih awal dari tanggal pengeluaran terakhir barang ini. Tanggal pengeluaran terakhir: {$formattedLastDate}. Perubahan tanggal dapat memengaruhi perhitungan stok dan HPP."
            );
        }
    }

    public function receive(array $payload): BarangMasuk
    {
        $date = InventoryDate::parse($payload['tanggal_masuk'] ?? null, 'tanggal_masuk');
        $payload['tanggal_masuk'] = $date->format('Y-m-d');

        return InventoryPostingRequest::run('receive', $payload, function () use ($payload, $date): BarangMasuk {
            unset($payload['idempotency_key'], $payload['attachment_digest']);
            $item = $this->lockItem($payload['barang_id']);
            $this->assertItemActive($item);
            if (! empty($payload['supplier_id'])) {
                $supplier = $this->lockSupplier((string) $payload['supplier_id']);
                $this->assertSupplierActive($supplier);
            }
            $this->checkDate($payload['barang_id'], $date);
            $quantity = (int) $payload['jumlah_barang'];
            $cost = InventoryMoney::decimal(InventoryMoney::cents((string) $payload['hpp']));
            $payload['harga_beli'] = $cost;
            $payload['total_harga'] = InventoryMoney::decimal(InventoryMoney::total($cost, $quantity));
            $payload['remaining_quantity'] = $quantity;
            $payload['kode_barang_masuk'] = 'BM-'.Str::ulid();
            $entry = BarangMasuk::create($payload);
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
            $this->assertItemActive($item);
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
            $this->stockChanged($item, -$quantity);

            return $entry;
        });
    }

    public function previewIssue(array $payload): array
    {
        $date = InventoryDate::parse($payload['tanggal_keluar'] ?? null, 'tanggal_keluar');

        // Read from one database snapshot without claiming stock or posting requests.
        return DB::transaction(function () use ($payload, $date): array {
            $item = Barang::whereKey($payload['barang_id'])->firstOrFail();
            $this->assertItemActive($item);
            $this->assertReady($payload['barang_id']);
            $this->checkDate($payload['barang_id'], $date);

            return $this->allocationPlan(
                $this->eligibleBatches($payload['barang_id'], $date)->get(),
                (int) $payload['jumlah_keluar']
            );
        });
    }

    public function previewCorrection(BarangKeluar $entry, array $payload): array
    {
        $date = InventoryDate::parse($payload['tanggal_keluar'] ?? null, 'tanggal_keluar');

        return DB::transaction(function () use ($entry, $payload, $date): array {
            $entry->loadMissing('alokasis');
            $targetItem = Barang::whereKey($payload['barang_id'])->firstOrFail();
            if ($targetItem->id !== $entry->barang_id) {
                $this->assertItemActive($targetItem);
            }
            $this->assertReady($entry->barang_id);
            $this->assertReady($targetItem->id);

            $fifoChanged = $entry->barang_id !== $targetItem->id
                || (int) $entry->jumlah_keluar !== (int) $payload['jumlah_keluar']
                || $entry->tanggal_keluar->format('Y-m-d') !== $date->format('Y-m-d');

            if (! $fifoChanged) {
                $entry->loadMissing('alokasis.barangMasuk');
                $currentTargetSnap = $this->inventorySnapshot($entry->barang_id);
                $storedAllocations = $entry->alokasis
                    ->map(fn ($allocation): array => [
                        'batch' => $allocation->barangMasuk,
                        'quantity' => (int) $allocation->quantity,
                        'unit_cost' => (string) $allocation->unit_cost,
                        'total_cost' => (string) $allocation->total_cost,
                    ])
                    ->filter(fn (array $allocation): bool => $allocation['batch'] !== null)
                    ->values()
                    ->all();

                return [
                    'available' => $currentTargetSnap['stock'],
                    'quantity' => (int) $entry->jumlah_keluar,
                    'allocations' => $storedAllocations,
                    'total_hpp' => (string) $entry->total_hpp,
                    'hpp' => (string) $entry->hpp,
                    'fifo_changed' => false,
                    'stock_delta' => 0,
                    'value_delta_cents' => 0,
                    'projected_stock' => $currentTargetSnap['stock'],
                ];
            }

            $last = BarangKeluar::where('barang_id', $entry->barang_id)
                ->whereNull('reversed_at')
                ->orderByDesc('tanggal_keluar')
                ->orderByDesc('id')
                ->first();
            if ($last?->id !== $entry->id) {
                $this->reject('Koreksi jumlah, barang, atau tanggal ditolak karena terdapat transaksi barang keluar lebih baru yang memerlukan perhitungan ulang alokasi FIFO historis.');
            }

            $this->checkDate($targetItem->id, $date, $entry->id);

            $restoredByBatch = [];
            if ($entry->barang_id === $targetItem->id) {
                foreach ($entry->alokasis as $allocation) {
                    $restoredByBatch[$allocation->barang_masuk_id] = ($restoredByBatch[$allocation->barang_masuk_id] ?? 0) + (int) $allocation->quantity;
                }
            }

            $candidateBatches = BarangMasuk::where('barang_id', $targetItem->id)
                ->whereNull('reversed_at')
                ->whereDate('tanggal_masuk', '<=', $date->format('Y-m-d'))
                ->where(function (Builder $query) use ($restoredByBatch): void {
                    $query->where('remaining_quantity', '>', 0);
                    if ($restoredByBatch !== []) {
                        $query->orWhereIn('id', array_keys($restoredByBatch));
                    }
                })
                ->orderBy('tanggal_masuk')
                ->orderBy('id')
                ->get()
                ->map(function (BarangMasuk $batch) use ($restoredByBatch): BarangMasuk {
                    $clone = clone $batch;
                    $clone->remaining_quantity = (int) $batch->remaining_quantity + ($restoredByBatch[$batch->id] ?? 0);

                    return $clone;
                })
                ->filter(fn (BarangMasuk $batch): bool => (int) $batch->remaining_quantity > 0)
                ->values();

            $plan = $this->allocationPlan($candidateBatches, (int) $payload['jumlah_keluar']);
            $currentTargetSnap = $this->inventorySnapshot($targetItem->id);
            $restoredValueCents = $entry->barang_id === $targetItem->id ? InventoryMoney::cents((string) $entry->total_hpp) : 0;
            $newCostCents = InventoryMoney::cents($plan['total_hpp']);

            return $plan + [
                'fifo_changed' => $fifoChanged,
                'stock_delta' => $entry->barang_id === $targetItem->id
                    ? ((int) $entry->jumlah_keluar - (int) $payload['jumlah_keluar'])
                    : -(int) $payload['jumlah_keluar'],
                'value_delta_cents' => $restoredValueCents - $newCostCents,
                'projected_stock' => $currentTargetSnap['stock']
                    + ($entry->barang_id === $targetItem->id ? (int) $entry->jumlah_keluar : 0)
                    - (int) $payload['jumlah_keluar'],
            ];
        });
    }

    public function updateReceipt(BarangMasuk $entry, array $payload, int $actorId): BarangMasuk
    {
        $date = InventoryDate::parse($payload['tanggal_masuk'] ?? null, 'tanggal_masuk');
        $normalizedDate = $date->format('Y-m-d');
        $reason = trim((string) ($payload['edit_reason'] ?? ''));
        if ($reason === '') {
            $this->reject('Alasan perubahan transaksi wajib diisi.', 'edit_reason');
        }

        $runnerPayload = array_merge($payload, [
            'target_id' => $entry->id,
            'pengguna_id' => $actorId,
            'tanggal_masuk' => $normalizedDate,
            'edit_reason' => $reason,
        ]);

        return InventoryPostingRequest::run('edit_in', $runnerPayload, function () use ($entry, $payload, $date, $normalizedDate, $reason, $actorId): BarangMasuk {
            $newItemId = (string) $payload['barang_id'];
            $lockIds = array_values(array_unique([(string) $entry->barang_id, $newItemId]));
            sort($lockIds);
            $lockedItems = [];
            foreach ($lockIds as $lockId) {
                $lockedItems[$lockId] = $this->lockItem($lockId);
            }

            $entry = BarangMasuk::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if (! isset($lockedItems[$entry->barang_id])) {
                $lockedItems[$entry->barang_id] = $this->lockItem($entry->barang_id);
            }

            if ($entry->reversed_at !== null) {
                $this->reject('Transaksi yang sudah dibatalkan tidak dapat diedit.');
            }

            if ($entry->alokasis()->exists() || (int) $entry->remaining_quantity !== (int) $entry->jumlah_barang) {
                $this->reject('Transaksi tidak dapat diedit karena batch barang masuk sudah pernah digunakan dalam transaksi barang keluar.');
            }

            $oldItemId = (string) $entry->barang_id;
            if ($newItemId !== $oldItemId) {
                $this->assertItemActive($lockedItems[$newItemId]);
            }
            $newSupplierId = (string) $payload['supplier_id'];
            if ($newSupplierId !== (string) $entry->supplier_id) {
                $supplier = $this->lockSupplier($newSupplierId);
                $this->assertSupplierActive($supplier);
            }
            $oldDate = $entry->tanggal_masuk->format('Y-m-d');
            if ($normalizedDate !== $oldDate || $newItemId !== $oldItemId) {
                $this->checkDate($newItemId, $date);
            }

            $oldQty = (int) $entry->jumlah_barang;
            $newQty = (int) $payload['jumlah_barang'];
            if ($newQty < 1) {
                $this->reject('Jumlah barang harus minimal 1 unit.', 'jumlah_barang');
            }

            $cost = InventoryMoney::decimal(InventoryMoney::cents((string) $payload['hpp']));
            $totalHarga = InventoryMoney::decimal(InventoryMoney::total($cost, $newQty));

            $beforeSnapOld = $this->inventorySnapshot($oldItemId);
            $beforeSnapNew = $oldItemId === $newItemId ? $beforeSnapOld : $this->inventorySnapshot($newItemId);

            $beforeData = [
                'kode_barang_masuk' => $entry->displayCode(),
                'barang_id' => $oldItemId,
                'supplier_id' => $entry->supplier_id,
                'supplier_name' => $entry->supplier_name,
                'tanggal_masuk' => $oldDate,
                'jumlah_barang' => $oldQty,
                'remaining_quantity' => (int) $entry->remaining_quantity,
                'harga_beli' => (string) $entry->harga_beli,
                'total_harga' => (string) $entry->total_harga,
                'keterangan' => $entry->keterangan,
                'stock_snapshot' => $beforeSnapOld['stock'],
                'inventory_value' => $beforeSnapOld['value_decimal'],
                'avg_hpp' => $beforeSnapOld['avg_hpp_decimal'],
            ];

            $entry->update([
                'barang_id' => $newItemId,
                'supplier_id' => $payload['supplier_id'],
                'supplier_name' => $payload['supplier_name'],
                'tanggal_masuk' => $normalizedDate,
                'jumlah_barang' => $newQty,
                'remaining_quantity' => $newQty,
                'harga_beli' => $cost,
                'total_harga' => $totalHarga,
                'hpp' => $cost,
                'keterangan' => $payload['keterangan'] ?? null,
                'bukti_masuk_path' => $payload['bukti_masuk_path'] ?? $entry->bukti_masuk_path,
                'edited_at' => now(),
                'edited_by' => $actorId,
            ]);

            if ($oldItemId === $newItemId) {
                $afterSnapNew = $this->inventorySnapshot($newItemId);
                $stockDelta = $newQty - $oldQty;
                $valueDeltaCents = $afterSnapNew['value_cents'] - $beforeSnapOld['value_cents'];
                $this->stockChanged($lockedItems[$newItemId], $stockDelta);
                $afterSnapOld = $afterSnapNew;
            } else {
                $afterSnapOld = $this->inventorySnapshot($oldItemId);
                $afterSnapNew = $this->inventorySnapshot($newItemId);
                $stockDelta = $newQty - $oldQty;
                $valueDeltaCents = ($afterSnapOld['value_cents'] - $beforeSnapOld['value_cents'])
                    + ($afterSnapNew['value_cents'] - $beforeSnapNew['value_cents']);
                $this->stockChanged($lockedItems[$oldItemId], -$oldQty);
                $this->stockChanged($lockedItems[$newItemId], $newQty);
            }

            $afterData = [
                'kode_barang_masuk' => $entry->displayCode(),
                'barang_id' => $newItemId,
                'supplier_id' => $entry->supplier_id,
                'supplier_name' => $entry->supplier_name,
                'tanggal_masuk' => $normalizedDate,
                'jumlah_barang' => $newQty,
                'remaining_quantity' => $newQty,
                'harga_beli' => (string) $entry->harga_beli,
                'total_harga' => (string) $entry->total_harga,
                'keterangan' => $entry->keterangan,
                'stock_snapshot' => $afterSnapNew['stock'],
                'inventory_value' => $afterSnapNew['value_decimal'],
                'avg_hpp' => $afterSnapNew['avg_hpp_decimal'],
                'previous_item_stock_after' => $oldItemId !== $newItemId ? $afterSnapOld['stock'] : null,
            ];

            $this->recordAuditTrail(
                'edit_incoming',
                'barang_masuk',
                $entry->id,
                $entry->displayCode(),
                $beforeData,
                $afterData,
                $reason,
                $actorId,
                $stockDelta,
                $valueDeltaCents,
            );

            DB::afterCommit(function () use ($entry, $newItemId, $oldItemId): void {
                try {
                    $notif = app(InventoryNotificationService::class);
                    $notif->closeResolvedAgingEpisodes($newItemId);
                    if ($oldItemId !== $newItemId) {
                        $notif->closeResolvedAgingEpisodes($oldItemId);
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn('inventory_stock_episodes', 'barang_masuk_id')
                        && DB::table('inventory_stock_episodes')->where('alert_type', 'aging_stock')->where('barang_masuk_id', $entry->id)->exists()) {
                        $notif->agingBatches($newItemId);
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

            return $entry->fresh();
        });
    }

    public function updateReceiptNote(BarangMasuk $entry, ?string $keterangan, string $reason, int $actorId): BarangMasuk
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            $this->reject('Alasan perubahan keterangan wajib diisi.', 'edit_reason');
        }

        return DB::transaction(function () use ($entry, $keterangan, $trimmedReason, $actorId): BarangMasuk {
            $this->lockItem($entry->barang_id);
            $entry = BarangMasuk::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->reversed_at !== null) {
                $this->reject('Transaksi yang sudah dibatalkan tidak dapat diedit.');
            }

            $beforeData = [
                'kode_barang_masuk' => $entry->displayCode(),
                'keterangan' => $entry->keterangan,
            ];

            $entry->update([
                'keterangan' => $keterangan,
                'edited_at' => now(),
                'edited_by' => $actorId,
            ]);

            $afterData = [
                'kode_barang_masuk' => $entry->displayCode(),
                'keterangan' => $entry->keterangan,
            ];

            $this->recordAuditTrail(
                'edit_incoming_note',
                'barang_masuk',
                $entry->id,
                $entry->displayCode(),
                $beforeData,
                $afterData,
                $trimmedReason,
                $actorId,
                0,
                0,
            );

            return $entry->fresh();
        }, 3);
    }

    public function correctOutgoing(BarangKeluar $entry, array $payload, int $actorId): BarangKeluar
    {
        $date = InventoryDate::parse($payload['tanggal_keluar'] ?? null, 'tanggal_keluar');
        $normalizedDate = $date->format('Y-m-d');
        $reason = trim((string) ($payload['edit_reason'] ?? ''));
        if ($reason === '') {
            $this->reject('Alasan koreksi transaksi wajib diisi.', 'edit_reason');
        }

        $runnerPayload = array_merge($payload, [
            'target_id' => $entry->id,
            'pengguna_id' => $actorId,
            'tanggal_keluar' => $normalizedDate,
            'edit_reason' => $reason,
        ]);

        return InventoryPostingRequest::run('correct_out', $runnerPayload, function () use ($entry, $payload, $date, $normalizedDate, $reason, $actorId): BarangKeluar {
            $newItemId = (string) $payload['barang_id'];
            $lockIds = array_values(array_unique([(string) $entry->barang_id, $newItemId]));
            sort($lockIds);
            $lockedItems = [];
            foreach ($lockIds as $lockId) {
                $lockedItems[$lockId] = $this->lockItem($lockId);
            }

            $entry = BarangKeluar::query()->with('alokasis')->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if (! isset($lockedItems[$entry->barang_id])) {
                $lockedItems[$entry->barang_id] = $this->lockItem($entry->barang_id);
            }

            if ($entry->reversed_at !== null) {
                $this->reject('Transaksi yang sudah dibatalkan atau dikoreksi tidak dapat diubah lagi.');
            }

            $newQty = (int) $payload['jumlah_keluar'];
            if ($newQty < 1) {
                $this->reject('Jumlah keluar harus positif.', 'jumlah_keluar');
            }

            $oldItemId = (string) $entry->barang_id;
            $oldQty = (int) $entry->jumlah_keluar;
            $oldDate = $entry->tanggal_keluar->format('Y-m-d');

            $fifoChanged = $oldItemId !== $newItemId
                || $oldQty !== $newQty
                || $oldDate !== $normalizedDate;

            if (! $fifoChanged) {
                $beforeData = [
                    'kode_barang_keluar' => $entry->displayCode(),
                    'recipient_name' => $entry->recipient_name,
                    'keterangan' => $entry->keterangan,
                ];

                $entry->update([
                    'recipient_name' => $payload['recipient_name'] ?? null,
                    'keterangan' => $payload['keterangan'] ?? null,
                    'bukti_keluar_path' => $payload['bukti_keluar_path'] ?? $entry->bukti_keluar_path,
                    'edited_at' => now(),
                    'edited_by' => $actorId,
                ]);

                $afterData = [
                    'kode_barang_keluar' => $entry->displayCode(),
                    'recipient_name' => $entry->recipient_name,
                    'keterangan' => $entry->keterangan,
                ];

                $this->recordAuditTrail(
                    'correct_outgoing_note',
                    'barang_keluar',
                    $entry->id,
                    $entry->displayCode(),
                    $beforeData,
                    $afterData,
                    $reason,
                    $actorId,
                    0,
                    0,
                );

                return $entry->fresh();
            }

            if ($oldItemId !== $newItemId) {
                $this->assertItemActive($lockedItems[$newItemId]);
            }

            $last = BarangKeluar::where('barang_id', $oldItemId)
                ->whereNull('reversed_at')
                ->orderByDesc('tanggal_keluar')
                ->orderByDesc('id')
                ->first();
            if ($last?->id !== $entry->id) {
                $this->reject('Koreksi jumlah, barang, atau tanggal ditolak karena terdapat transaksi barang keluar lebih baru yang memerlukan perhitungan ulang alokasi FIFO historis.');
            }

            $beforeSnapOld = $this->inventorySnapshot($oldItemId);
            $beforeSnapNew = $oldItemId === $newItemId ? $beforeSnapOld : $this->inventorySnapshot($newItemId);

            $beforeData = [
                'kode_barang_keluar' => $entry->displayCode(),
                'barang_id' => $oldItemId,
                'tanggal_keluar' => $oldDate,
                'jumlah_keluar' => $oldQty,
                'recipient_name' => $entry->recipient_name,
                'keterangan' => $entry->keterangan,
                'hpp' => (string) $entry->hpp,
                'total_hpp' => (string) $entry->total_hpp,
                'stock_snapshot' => $beforeSnapOld['stock'],
                'inventory_value' => $beforeSnapOld['value_decimal'],
                'avg_hpp' => $beforeSnapOld['avg_hpp_decimal'],
            ];

            foreach ($entry->alokasis as $allocation) {
                $batch = BarangMasuk::whereKey($allocation->barang_masuk_id)->lockForUpdate()->firstOrFail();
                if ($batch->reversed_at !== null || ((int) $batch->remaining_quantity + (int) $allocation->quantity) > (int) $batch->jumlah_barang) {
                    $this->reject('Pengembalian stok ke batch asal tidak valid saat koreksi.');
                }
                $batch->increment('remaining_quantity', (int) $allocation->quantity);
            }

            $entry->reversed_at = now();
            $entry->reversed_by = $actorId;
            $entry->cancel_reason = $reason;
            $entry->correction_reason = $reason;
            $entry->save();

            $this->checkDate($newItemId, $date, $entry->id);

            $batches = $this->eligibleBatches($newItemId, $date)->lockForUpdate()->get();
            $plan = $this->allocationPlan($batches, $newQty);

            $replacement = BarangKeluar::create([
                'kode_barang_keluar' => 'BK-'.Str::ulid(),
                'pengguna_id' => $actorId,
                'barang_id' => $newItemId,
                'jumlah_keluar' => $newQty,
                'tanggal_keluar' => $normalizedDate,
                'recipient_name' => $payload['recipient_name'] ?? null,
                'keterangan' => $payload['keterangan'] ?? null,
                'bukti_keluar_path' => $payload['bukti_keluar_path'] ?? $entry->bukti_keluar_path,
                'replaces_id' => $entry->id,
                'correction_reason' => $reason,
                'edited_at' => now(),
                'edited_by' => $actorId,
                'hpp' => $plan['hpp'],
                'total_hpp' => $plan['total_hpp'],
                'fifo_processed_at' => now(),
            ]);

            foreach ($plan['allocations'] as $allocation) {
                $replacement->alokasis()->create([
                    'barang_masuk_id' => $allocation['batch']->id,
                    'quantity' => $allocation['quantity'],
                    'unit_cost' => $allocation['unit_cost'],
                    'total_cost' => $allocation['total_cost'],
                ]);
                $allocation['batch']->decrement('remaining_quantity', $allocation['quantity']);
            }

            $entry->replaced_by_id = $replacement->id;
            $entry->save();

            if ($oldItemId === $newItemId) {
                $afterSnapNew = $this->inventorySnapshot($newItemId);
                $stockDelta = $oldQty - $newQty;
                $valueDeltaCents = $afterSnapNew['value_cents'] - $beforeSnapOld['value_cents'];
                $this->autoReactivateIfPositive($lockedItems[$newItemId], $afterSnapNew['stock'], $stockDelta, $actorId, $entry->displayCode());
                $this->stockChanged($lockedItems[$newItemId], $stockDelta);
                $afterSnapOld = $afterSnapNew;
            } else {
                $afterSnapOld = $this->inventorySnapshot($oldItemId);
                $afterSnapNew = $this->inventorySnapshot($newItemId);
                $stockDelta = $oldQty - $newQty;
                $valueDeltaCents = ($afterSnapOld['value_cents'] - $beforeSnapOld['value_cents'])
                    + ($afterSnapNew['value_cents'] - $beforeSnapNew['value_cents']);
                $this->autoReactivateIfPositive($lockedItems[$oldItemId], $afterSnapOld['stock'], $oldQty, $actorId, $entry->displayCode());
                $this->stockChanged($lockedItems[$oldItemId], $oldQty);
                $this->stockChanged($lockedItems[$newItemId], -$newQty);
            }

            $afterData = [
                'kode_barang_keluar' => $replacement->displayCode(),
                'replaces_kode' => $entry->displayCode(),
                'barang_id' => $newItemId,
                'tanggal_keluar' => $normalizedDate,
                'jumlah_keluar' => $newQty,
                'recipient_name' => $replacement->recipient_name,
                'keterangan' => $replacement->keterangan,
                'hpp' => (string) $replacement->hpp,
                'total_hpp' => (string) $replacement->total_hpp,
                'stock_snapshot' => $afterSnapNew['stock'],
                'inventory_value' => $afterSnapNew['value_decimal'],
                'avg_hpp' => $afterSnapNew['avg_hpp_decimal'],
                'previous_item_stock_after' => $oldItemId !== $newItemId ? $afterSnapOld['stock'] : null,
            ];

            $this->recordAuditTrail(
                'correct_outgoing',
                'barang_keluar',
                $entry->id,
                $entry->displayCode(),
                $beforeData,
                $afterData,
                $reason,
                $actorId,
                $stockDelta,
                $valueDeltaCents,
                $replacement->id,
                $replacement->displayCode(),
            );

            $this->recordAuditTrail(
                'correct_outgoing',
                'barang_keluar',
                $replacement->id,
                $replacement->displayCode(),
                $beforeData,
                $afterData,
                $reason,
                $actorId,
                $stockDelta,
                $valueDeltaCents,
                $entry->id,
                $entry->displayCode(),
            );

            return $replacement->fresh();
        });
    }

    public function cancelIncoming(BarangMasuk $entry, string $reason, int $actorId): BarangMasuk
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            $this->reject('Alasan pembatalan wajib diisi.', 'cancel_reason');
        }

        return DB::transaction(function () use ($entry, $trimmedReason, $actorId): BarangMasuk {
            $item = $this->lockItem($entry->barang_id);
            $entry = BarangMasuk::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->reversed_at !== null) {
                $this->reject('Transaksi sudah dibatalkan sebelumnya.', 'cancel_reason');
            }

            if ($entry->alokasis()->exists()) {
                $this->reject('Transaksi tidak dapat dibatalkan karena batch barang masuk sudah pernah digunakan dalam transaksi barang keluar.', 'cancel_reason');
            }

            if ((int) $entry->remaining_quantity !== (int) $entry->jumlah_barang) {
                $this->reject('Saldo batch tidak konsisten dengan jumlah penerimaan sehingga pembatalan ditolak.', 'cancel_reason');
            }

            $beforeSnap = $this->inventorySnapshot($entry->barang_id);
            $qty = (int) $entry->jumlah_barang;

            $beforeData = [
                'kode_barang_masuk' => $entry->displayCode(),
                'barang_id' => $entry->barang_id,
                'supplier_id' => $entry->supplier_id,
                'supplier_name' => $entry->supplier_name,
                'tanggal_masuk' => $entry->tanggal_masuk->format('Y-m-d'),
                'jumlah_barang' => $qty,
                'remaining_quantity' => (int) $entry->remaining_quantity,
                'harga_beli' => (string) $entry->harga_beli,
                'total_harga' => (string) $entry->total_harga,
                'status' => 'Aktif',
                'stock_snapshot' => $beforeSnap['stock'],
                'inventory_value' => $beforeSnap['value_decimal'],
                'avg_hpp' => $beforeSnap['avg_hpp_decimal'],
            ];

            $entry->remaining_quantity = 0;
            $entry->reversed_at = now();
            $entry->reversed_by = $actorId;
            $entry->cancel_reason = $trimmedReason;
            $entry->save();

            $afterSnap = $this->inventorySnapshot($entry->barang_id);
            $afterData = [
                'kode_barang_masuk' => $entry->displayCode(),
                'status' => 'Dibatalkan',
                'remaining_quantity' => 0,
                'cancel_reason' => $trimmedReason,
                'stock_snapshot' => $afterSnap['stock'],
                'inventory_value' => $afterSnap['value_decimal'],
                'avg_hpp' => $afterSnap['avg_hpp_decimal'],
            ];

            $this->recordAuditTrail(
                'cancel_incoming',
                'barang_masuk',
                $entry->id,
                $entry->displayCode(),
                $beforeData,
                $afterData,
                $trimmedReason,
                $actorId,
                -$qty,
                $afterSnap['value_cents'] - $beforeSnap['value_cents'],
            );

            $this->stockChanged($item, -$qty);

            $actorName = (string) (\App\Models\User::query()->whereKey($actorId)->value('name') ?? 'Sistem');
            DB::afterCommit(function () use ($entry, $item, $qty, $trimmedReason, $actorName): void {
                try {
                    $notif = app(InventoryNotificationService::class);
                    $notif->transactionCancelled('masuk', $entry, $item, $qty, $trimmedReason, $actorName);
                    $notif->closeResolvedAgingEpisodes($item->id);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

            return $entry->fresh();
        }, 3);
    }

    public function cancelOutgoing(BarangKeluar $entry, string $reason, int $actorId): BarangKeluar
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            $this->reject('Alasan pembatalan wajib diisi.', 'cancel_reason');
        }

        return DB::transaction(function () use ($entry, $trimmedReason, $actorId): BarangKeluar {
            $item = $this->lockItem($entry->barang_id);
            $entry = BarangKeluar::query()->with('alokasis')->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->reversed_at !== null) {
                $this->reject('Transaksi sudah dibatalkan sebelumnya.', 'cancel_reason');
            }

            $last = BarangKeluar::where('barang_id', $entry->barang_id)->whereNull('reversed_at')
                ->orderByDesc('tanggal_keluar')->orderByDesc('id')->first();
            if ($last?->id !== $entry->id) {
                $this->reject('Batalkan pengeluaran aktif terakhir terlebih dahulu.', 'cancel_reason');
            }

            $beforeSnap = $this->inventorySnapshot($entry->barang_id);
            $qty = (int) $entry->jumlah_keluar;

            $beforeData = [
                'kode_barang_keluar' => $entry->displayCode(),
                'barang_id' => $entry->barang_id,
                'tanggal_keluar' => $entry->tanggal_keluar->format('Y-m-d'),
                'jumlah_keluar' => $qty,
                'hpp' => (string) $entry->hpp,
                'total_hpp' => (string) $entry->total_hpp,
                'status' => 'Aktif',
                'stock_snapshot' => $beforeSnap['stock'],
                'inventory_value' => $beforeSnap['value_decimal'],
                'avg_hpp' => $beforeSnap['avg_hpp_decimal'],
            ];

            foreach ($entry->alokasis as $allocation) {
                $batch = BarangMasuk::whereKey($allocation->barang_masuk_id)->lockForUpdate()->firstOrFail();
                if ($batch->reversed_at !== null || ((int) $batch->remaining_quantity + (int) $allocation->quantity) > (int) $batch->jumlah_barang) {
                    $this->reject('Pengembalian stok melebihi kapasitas batch asal.', 'cancel_reason');
                }
                $batch->increment('remaining_quantity', (int) $allocation->quantity);
            }

            $entry->reversed_at = now();
            $entry->reversed_by = $actorId;
            $entry->cancel_reason = $trimmedReason;
            $entry->save();

            $afterSnap = $this->inventorySnapshot($entry->barang_id);
            $afterData = [
                'kode_barang_keluar' => $entry->displayCode(),
                'status' => 'Dibatalkan',
                'cancel_reason' => $trimmedReason,
                'reversed_total_hpp' => (string) $entry->total_hpp,
                'stock_snapshot' => $afterSnap['stock'],
                'inventory_value' => $afterSnap['value_decimal'],
                'avg_hpp' => $afterSnap['avg_hpp_decimal'],
            ];

            $this->recordAuditTrail(
                'cancel_outgoing',
                'barang_keluar',
                $entry->id,
                $entry->displayCode(),
                $beforeData,
                $afterData,
                $trimmedReason,
                $actorId,
                $qty,
                $afterSnap['value_cents'] - $beforeSnap['value_cents'],
            );

            $this->autoReactivateIfPositive($item, $afterSnap['stock'], $qty, $actorId, $entry->displayCode());
            $this->stockChanged($item, $qty);

            $restoredBatchIds = $entry->alokasis->pluck('barang_masuk_id')->all();
            $actorName = (string) (\App\Models\User::query()->whereKey($actorId)->value('name') ?? 'Sistem');
            DB::afterCommit(function () use ($entry, $item, $qty, $trimmedReason, $actorName, $restoredBatchIds): void {
                try {
                    $notif = app(InventoryNotificationService::class);
                    $notif->transactionCancelled('keluar', $entry, $item, $qty, $trimmedReason, $actorName);
                    if ($restoredBatchIds !== []
                        && \Illuminate\Support\Facades\Schema::hasColumn('inventory_stock_episodes', 'barang_masuk_id')
                        && DB::table('inventory_stock_episodes')->where('alert_type', 'aging_stock')->whereIn('barang_masuk_id', $restoredBatchIds)->exists()) {
                        $notif->agingBatches($item->id);
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

            return $entry->fresh();
        }, 3);
    }

    private function inventorySnapshot(string $itemId): array
    {
        $batches = BarangMasuk::where('barang_id', $itemId)
            ->whereNull('reversed_at')
            ->get(['remaining_quantity', 'harga_beli']);

        $stock = 0;
        $valueCents = 0;
        foreach ($batches as $batch) {
            $qty = (int) $batch->remaining_quantity;
            $stock += $qty;
            if ($qty > 0) {
                $valueCents += InventoryMoney::total($batch->harga_beli, $qty);
            }
        }

        $avgHppCents = $stock > 0
            ? intdiv($valueCents, $stock) + (($valueCents % $stock) * 2 >= $stock ? 1 : 0)
            : 0;

        return [
            'stock' => $stock,
            'value_cents' => $valueCents,
            'value_decimal' => InventoryMoney::decimal($valueCents),
            'avg_hpp_decimal' => InventoryMoney::decimal($avgHppCents),
        ];
    }

    private function recordAuditTrail(
        string $action,
        string $transactionType,
        int $transactionId,
        string $transactionCode,
        array $beforeData,
        array $afterData,
        string $reason,
        int $userId,
        int $stockDelta,
        int $valueDeltaCents,
        ?int $replacementId = null,
        ?string $replacementCode = null,
    ): void {
        $sign = $valueDeltaCents < 0 ? '-' : '';
        $valueDeltaDecimal = $sign.InventoryMoney::decimal(abs($valueDeltaCents));

        InventoryAuditTrail::create([
            'action' => $action,
            'transaction_type' => $transactionType,
            'transaction_id' => $transactionId,
            'transaction_code' => $transactionCode,
            'replacement_transaction_id' => $replacementId,
            'replacement_transaction_code' => $replacementCode,
            'before_data' => $beforeData,
            'after_data' => $afterData,
            'reason' => $reason,
            'user_id' => $userId,
            'stock_delta' => $stockDelta,
            'value_delta' => $valueDeltaDecimal,
            'created_at' => now(),
        ]);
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
            $delta = $entry instanceof BarangMasuk ? -$entry->jumlah_barang : $entry->jumlah_keluar;
            if ($entry instanceof BarangKeluar) {
                $afterSnap = $this->inventorySnapshot($entry->barang_id);
                $this->autoReactivateIfPositive($item, $afterSnap['stock'], $delta, $actorId, $entry->displayCode());
            }
            $this->stockChanged($item, $delta);
        }, 3);
    }

    private function assertItemActive(Barang $item, string $field = 'barang_id'): void
    {
        if (! $item->is_active) {
            $this->reject("Barang \"{$item->name}\" ({$item->id}) berstatus Nonaktif dan tidak dapat digunakan untuk transaksi baru.", $field);
        }
    }

    private function lockSupplier(string $supplierId): Supplier
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('suppliers')->where('id', $supplierId)->update(['id' => $supplierId]);
        }

        return Supplier::query()->whereKey($supplierId)->lockForUpdate()->firstOrFail();
    }

    private function assertSupplierActive(Supplier $supplier, string $field = 'supplier_id'): void
    {
        if (! $supplier->is_active) {
            $this->reject("Supplier \"{$supplier->name}\" ({$supplier->id}) berstatus Nonaktif dan tidak dapat dipilih untuk transaksi baru.", $field);
        }
    }

    private function autoReactivateIfPositive(Barang $item, int $currentStock, int $stockDelta, int $actorId, string $sourceCode): bool
    {
        if ($item->is_active || $currentStock <= 0) {
            return false;
        }

        $beforeData = [
            'id' => $item->id,
            'name' => $item->name,
            'is_active' => false,
            'status' => 'Nonaktif',
        ];

        $reason = "Pengaktifan otomatis karena pembatalan atau koreksi transaksi {$sourceCode} mengembalikan stok positif menjadi {$currentStock} {$item->unit}.";

        $item->forceFill([
            'is_active' => true,
            'reactivated_at' => now(),
            'reactivated_by' => $actorId,
            'reactivation_reason' => $reason,
        ])->save();

        $afterData = [
            'id' => $item->id,
            'name' => $item->name,
            'is_active' => true,
            'status' => 'Aktif',
            'stock' => $currentStock,
        ];

        $this->recordAuditTrail(
            'auto_reactivate_item',
            'barang',
            0,
            $item->id,
            $beforeData,
            $afterData,
            $reason,
            $actorId,
            $stockDelta,
            0,
        );

        return true;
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
                    app(InventoryNotificationService::class)->closeResolvedAgingEpisodes($item->id);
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
