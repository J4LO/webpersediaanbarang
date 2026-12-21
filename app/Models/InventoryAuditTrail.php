<?php

namespace App\Models;

use App\Casts\InventoryAmount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryAuditTrail extends Model
{
    public $timestamps = false;

    protected $table = 'inventory_audit_trails';

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Audit trail bersifat permanen dan tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Audit trail bersifat permanen dan tidak dapat dihapus.');
        });
    }

    protected $fillable = [
        'action',
        'transaction_type',
        'transaction_id',
        'transaction_code',
        'replacement_transaction_id',
        'replacement_transaction_code',
        'before_data',
        'after_data',
        'reason',
        'user_id',
        'stock_delta',
        'value_delta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'stock_delta' => 'integer',
            'value_delta' => InventoryAmount::class,
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'edit_incoming' => __('Edit Barang Masuk'),
            'edit_incoming_note' => __('Ubah Keterangan Barang Masuk'),
            'correct_outgoing' => __('Koreksi FIFO Barang Keluar'),
            'correct_outgoing_note' => __('Ubah Keterangan Barang Keluar'),
            'cancel_incoming' => __('Pembatalan Barang Masuk'),
            'cancel_outgoing' => __('Pembatalan Barang Keluar'),
            'create_item' => __('Tambah Master Barang'),
            'update_item' => __('Edit Master Barang'),
            'delete_item' => __('Hapus Master Barang'),
            'deactivate_item' => __('Nonaktifkan Barang'),
            'activate_item' => __('Aktifkan Kembali Barang'),
            'auto_reactivate_item' => __('Aktifkan Otomatis (Reversal Stok)'),
            'create_supplier' => __('Tambah Master Supplier'),
            'update_supplier' => __('Edit Master Supplier'),
            'delete_supplier' => __('Hapus Master Supplier'),
            'deactivate_supplier' => __('Nonaktifkan Supplier'),
            'activate_supplier' => __('Aktifkan Kembali Supplier'),
            default => ucfirst(str_replace('_', ' ', (string) $this->action)),
        };
    }
}
