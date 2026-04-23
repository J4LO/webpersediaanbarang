<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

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
        'bukti_keluar_path',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_keluar' => 'date',
            'hpp' => 'decimal:2',
            'total_hpp' => 'decimal:2',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengguna_id');
    }
}
