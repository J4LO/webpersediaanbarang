<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Barang extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'category',
        'unit',
        'price',
        'minimum_stock',
        'is_active',
        'deactivated_at',
        'deactivated_by',
        'deactivation_reason',
        'reactivated_at',
        'reactivated_by',
        'reactivation_reason',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'minimum_stock' => 'integer',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'reactivated_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function barangMasuks(): HasMany
    {
        return $this->hasMany(BarangMasuk::class, 'barang_id');
    }

    public function barangKeluars(): HasMany
    {
        return $this->hasMany(BarangKeluar::class, 'barang_id');
    }

    public function deactivatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function reactivatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reactivated_by');
    }

    public function auditTrails(): HasMany
    {
        return $this->hasMany(InventoryAuditTrail::class, 'transaction_code', 'id')
            ->where('transaction_type', 'barang')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function statusLabel(): string
    {
        return $this->is_active ? 'Aktif' : 'Nonaktif';
    }

    public function hasTransactionHistory(): bool
    {
        $hasIn = $this->getAttribute('barang_masuks_exists') !== null
            ? (bool) $this->getAttribute('barang_masuks_exists')
            : $this->barangMasuks()->exists();

        if ($hasIn) {
            return true;
        }

        $hasOut = $this->getAttribute('barang_keluars_exists') !== null
            ? (bool) $this->getAttribute('barang_keluars_exists')
            : $this->barangKeluars()->exists();

        return $hasOut;
    }

    public function hasBlockingDependencies(): bool
    {
        if ($this->hasTransactionHistory()) {
            return true;
        }

        if (BarangKeluarAlokasi::whereHas('barangMasuk', fn ($q) => $q->where('barang_id', $this->id))->exists()
            || BarangKeluarAlokasi::whereHas('barangKeluar', fn ($q) => $q->where('barang_id', $this->id))->exists()) {
            return true;
        }

        if (DB::getSchemaBuilder()->hasTable('inventory_stock_episodes')
            && DB::table('inventory_stock_episodes')->where('barang_id', $this->id)->exists()) {
            return true;
        }

        return false;
    }
}
