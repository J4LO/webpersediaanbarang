<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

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
        'bukti_masuk_path',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_masuk' => 'date',
            'harga_beli' => 'decimal:2',
            'total_harga' => 'decimal:2',
            'hpp' => 'decimal:2',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengguna_id');
    }
}
