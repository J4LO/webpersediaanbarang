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
        'hpp',
        'total_hpp',
        'reversed_at',
        'reversed_by',
        'fifo_processed_at',
        'original_hpp',
        'original_total_hpp',
        'bukti_keluar_path',
    ];

    protected function casts(): array
    {
        return [
            'reversed_at' => 'datetime',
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
}
