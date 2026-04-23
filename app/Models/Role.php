<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public const ACTIONS = ['create', 'read', 'update', 'delete'];

    public const FEATURES = [
        'dashboard' => 'Dashboard',
        'peran' => 'Peran',
        'pengguna' => 'Pengguna',
        'data_supplier' => 'Data Supplier',
        'data_barang' => 'Data Barang',
        'data_persediaan' => 'Data Persediaan',
        'laporan' => 'Laporan',
        'barang_masuk' => 'Data Barang Masuk',
        'barang_keluar' => 'Data Barang Keluar',
        'pengaturan' => 'Pengaturan',
    ];

    protected $fillable = [
        'name',
        'description',
        'permissions',
    ];

    protected $casts = [
        'permissions' => 'array',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function featureOptions(): array
    {
        return collect(self::FEATURES)
            ->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ])
            ->values()
            ->all();
    }

    public static function actionLabels(): array
    {
        return [
            'create' => __('Create'),
            'read' => __('Read'),
            'update' => __('Update'),
            'delete' => __('Delete'),
        ];
    }

    public static function emptyPermissions(): array
    {
        $permissions = [];

        foreach (array_keys(self::FEATURES) as $feature) {
            foreach (self::ACTIONS as $action) {
                $permissions[$feature][$action] = false;
            }
        }

        return $permissions;
    }

    public static function fullPermissions(): array
    {
        $permissions = [];

        foreach (array_keys(self::FEATURES) as $feature) {
            foreach (self::ACTIONS as $action) {
                $permissions[$feature][$action] = true;
            }
        }

        return $permissions;
    }

    public static function normalizePermissions(?array $permissions): array
    {
        $normalized = self::emptyPermissions();
        $permissions = $permissions ?? [];

        foreach (array_keys(self::FEATURES) as $feature) {
            foreach (self::ACTIONS as $action) {
                $normalized[$feature][$action] = (bool) data_get($permissions, "{$feature}.{$action}", false);
            }
        }

        return $normalized;
    }

    public function hasPermission(string $feature, string $action = 'read'): bool
    {
        if (! array_key_exists($feature, self::FEATURES)) {
            return false;
        }

        if (! in_array($action, self::ACTIONS, true)) {
            return false;
        }

        return (bool) data_get($this->permissions, "{$feature}.{$action}", false);
    }
}
