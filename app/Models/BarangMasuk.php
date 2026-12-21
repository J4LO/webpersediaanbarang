<?php

namespace App\Models;

use App\Casts\InventoryAmount;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BarangMasuk extends Model
{
    protected $table = 'barang_masuks';

    protected $fillable = [
        'kode_barang_masuk',
        'barang_id',
        'pengguna_id',
        'supplier_id',
        'supplier_name',
        'jumlah_barang',
        'tanggal_masuk',
        'harga_beli',
        'total_harga',
        'hpp',
        'reversed_at',
        'reversed_by',
        'cancel_reason',
        'edited_at',
        'edited_by',
        'remaining_quantity',
        'bukti_masuk_path',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'reversed_at' => 'datetime',
            'edited_at' => 'datetime',
            'remaining_quantity' => 'integer',
            'tanggal_masuk' => 'date',
            'harga_beli' => InventoryAmount::class,
            'total_harga' => InventoryAmount::class,
            'hpp' => InventoryAmount::class,
        ];
    }

    protected function tanggalMasuk(): Attribute
    {
        return Attribute::set(fn ($date) => $this->asDate($date)->format('Y-m-d'));
    }

    public function displayCode(): string
    {
        return 'BM-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function alokasis(): HasMany
    {
        return $this->hasMany(BarangKeluarAlokasi::class);
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengguna_id');
    }

    public function reversedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function editedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function auditTrails(): HasMany
    {
        return $this->hasMany(InventoryAuditTrail::class, 'transaction_id')
            ->where('transaction_type', 'barang_masuk')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function isActive(): bool
    {
        return $this->reversed_at === null;
    }

    public function isCancelled(): bool
    {
        return $this->reversed_at !== null;
    }

    public function statusLabel(): string
    {
        return $this->isCancelled() ? 'Dibatalkan' : 'Aktif';
    }
}
