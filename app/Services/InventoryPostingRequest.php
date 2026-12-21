<?php

namespace App\Services;

use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class InventoryPostingRequest
{
    public static function available(): bool
    {
        return Schema::hasTable('inventory_posting_requests');
    }

    public static function run(string $operation, array $payload, Closure $post): BarangMasuk|BarangKeluar
    {
        if (! self::available()) {
            if (isset($payload['idempotency_key'])) {
                throw ValidationException::withMessages(['idempotency_key' => 'Penyimpanan kunci transaksi belum tersedia.']);
            }

            // Keep the previous form usable during the pre-migration window.
            return DB::transaction($post, 3);
        }

        $key = $payload['idempotency_key'] ?? (string) Str::uuid();
        if (! is_string($key) || ! Str::isUuid($key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Kunci transaksi tidak valid. Muat ulang formulir.']);
        }
        $isIncoming = in_array($operation, ['receive', 'edit_in'], true);
        $isEdit = in_array($operation, ['edit_in', 'correct_out'], true);
        $identity = ['actor_id' => $payload['pengguna_id'], 'operation' => $operation, 'request_key' => strtolower($key)];
        $fields = [
            $isEdit ? ($payload['target_id'] ?? null) : null,
            $payload['barang_id'],
            $payload[$isIncoming ? 'tanggal_masuk' : 'tanggal_keluar'],
            (int) $payload[$isIncoming ? 'jumlah_barang' : 'jumlah_keluar'],
            $isIncoming ? $payload['supplier_id'] : ($payload['recipient_name'] ?? null),
            $isIncoming ? InventoryMoney::cents((string) $payload['hpp']) : null,
            $isEdit ? ($payload['edit_reason'] ?? null) : null,
            $payload['keterangan'] ?? null,
            $payload['attachment_digest'] ?? $payload[$isIncoming ? 'bukti_masuk_path' : 'bukti_keluar_path'] ?? null,
        ];
        $fingerprint = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($post, $identity, $fingerprint, $isIncoming) {
            // A competing INSERT waits for the original transaction to commit or roll back.
            DB::table('inventory_posting_requests')->upsert([$identity + ['fingerprint' => $fingerprint]], array_keys($identity), ['request_key']);
            $claim = DB::table('inventory_posting_requests')->where($identity);
            $record = $claim->lockForUpdate()->firstOrFail();
            if ($record->fingerprint !== $fingerprint) {
                throw new ConflictHttpException('Kunci transaksi sudah digunakan dengan data berbeda. Buka formulir baru untuk transaksi lain.');
            }
            $column = $isIncoming ? 'receipt_id' : 'issue_id';
            if ($record->$column !== null) {
                return ($isIncoming ? BarangMasuk::query() : BarangKeluar::query())->useWritePdo()->findOrFail($record->$column);
            }

            $entry = $post();
            $claim->update([$column => $entry->getKey()]);

            return $entry;
        }, 3);
    }
}
