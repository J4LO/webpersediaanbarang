<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $roles = DB::table('roles')->select('id', 'name', 'permissions')->get();

        foreach ($roles as $role) {
            $decodedPermissions = json_decode((string) ($role->permissions ?? '[]'), true);
            $normalized = Role::normalizePermissions(is_array($decodedPermissions) ? $decodedPermissions : []);

            $shouldEnableRead = in_array((string) $role->name, ['Super Admin', 'Admin Gudang', 'Petugas Gudang', 'Viewer'], true)
                || (bool) data_get($normalized, 'data_persediaan.read', false);

            if ($shouldEnableRead) {
                $normalized['laporan']['read'] = true;
            }

            DB::table('roles')
                ->where('id', $role->id)
                ->update([
                    'permissions' => json_encode($normalized),
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        $now = now();
        $roles = DB::table('roles')->select('id', 'permissions')->get();

        foreach ($roles as $role) {
            $decodedPermissions = json_decode((string) ($role->permissions ?? '[]'), true);
            $normalized = Role::normalizePermissions(is_array($decodedPermissions) ? $decodedPermissions : []);
            $normalized['laporan']['read'] = false;
            $normalized['laporan']['create'] = false;
            $normalized['laporan']['update'] = false;
            $normalized['laporan']['delete'] = false;

            DB::table('roles')
                ->where('id', $role->id)
                ->update([
                    'permissions' => json_encode($normalized),
                    'updated_at' => $now,
                ]);
        }
    }
};

