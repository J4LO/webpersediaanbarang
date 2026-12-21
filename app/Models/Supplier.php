<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'contact_name',
        'address',
        'email',
        'phone',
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
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'reactivated_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function statusLabel(): string
    {
        return $this->is_active ? __('Aktif') : __('Nonaktif');
    }

    public function barangMasuks(): HasMany
    {
        return $this->hasMany(BarangMasuk::class, 'supplier_id');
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
            ->where('transaction_type', 'supplier')
            ->orderByDesc('id');
    }

    public function hasTransactionHistory(): bool
    {
        return $this->barangMasuks()->exists();
    }

    public function hasBlockingDependencies(): bool
    {
        return $this->hasTransactionHistory();
    }
}
