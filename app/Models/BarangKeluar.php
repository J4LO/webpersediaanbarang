<?php

namespace App\Models;

use App\Casts\InventoryAmount;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BarangKeluar extends Model
{
    protected $table = 'barang_keluars';

    protected $fillable = [
        'kode_barang_keluar',
        'pengguna_id',
        'barang_id',
        'jumlah_keluar',
        'tanggal_keluar',
        'recipient_name',
        'hpp',
        'total_hpp',
        'reversed_at',
        'reversed_by',
        'cancel_reason',
        'correction_reason',
        'replaced_by_id',
        'replaces_id',
        'edited_at',
        'edited_by',
        'fifo_processed_at',
        'original_hpp',
        'original_total_hpp',
        'bukti_keluar_path',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'reversed_at' => 'datetime',
            'edited_at' => 'datetime',
            'original_hpp' => InventoryAmount::class,
            'original_total_hpp' => InventoryAmount::class,
            'fifo_processed_at' => 'datetime',
            'tanggal_keluar' => 'date',
            'hpp' => InventoryAmount::class,
            'total_hpp' => InventoryAmount::class,
        ];
    }

    protected function tanggalKeluar(): Attribute
    {
        return Attribute::set(fn ($date) => $this->asDate($date)->format('Y-m-d'));
    }

    public function displayCode(): string
    {
        return 'BK-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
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

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function auditTrails(): HasMany
    {
        return $this->hasMany(InventoryAuditTrail::class, 'transaction_id')
            ->where('transaction_type', 'barang_keluar')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function isActive(): bool
    {
        return $this->reversed_at === null;
    }

    public function isCorrected(): bool
    {
        return $this->reversed_at !== null && $this->replaced_by_id !== null;
    }

    public function isCancelled(): bool
    {
        return $this->reversed_at !== null;
    }

    public function statusLabel(): string
    {
        if ($this->isCorrected()) {
            return 'Dikoreksi';
        }

        return $this->isCancelled() ? 'Dibatalkan' : 'Aktif';
    }
}
