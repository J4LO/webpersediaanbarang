<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A clean initialization imports the original roles without sample data.
        if (config('inventory.importing_master', false)) {
            return;
        }

        $now = now();

        foreach ($this->roleDefinitions() as $definition) {
            $existingRole = DB::table('roles')->where('name', $definition['name'])->first();

            if ($existingRole === null) {
                DB::table('roles')->insert([
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'permissions' => json_encode($definition['permissions']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                continue;
            }

            DB::table('roles')
                ->where('id', $existingRole->id)
                ->update([
                    'description' => $definition['description'],
                    'permissions' => json_encode($definition['permissions']),
                    'updated_at' => $now,
                ]);
        }

        $roles = DB::table('roles')->select('id', 'permissions')->get();

        foreach ($roles as $role) {
            $decodedPermissions = json_decode((string) ($role->permissions ?? '[]'), true);
            $normalized = Role::normalizePermissions(is_array($decodedPermissions) ? $decodedPermissions : []);

            DB::table('roles')
                ->where('id', $role->id)
                ->update([
                    'permissions' => json_encode($normalized),
                    'updated_at' => $now,
                ]);
        }

        $superAdminRoleId = DB::table('roles')
            ->where('name', 'Super Admin')
            ->value('id');

        if ($superAdminRoleId !== null) {
            DB::table('users')
                ->whereNull('role_id')
                ->update([
                    'role_id' => $superAdminRoleId,
                ]);
        }

        DB::table('users')
            ->where(function ($query): void {
                $query->whereNull('status')->orWhere('status', '');
            })
            ->update([
                'status' => 'active',
            ]);
    }

    public function down(): void
    {
        // Intentionally left blank because this migration only normalizes data.
    }

    private function roleDefinitions(): array
    {
        return [
            [
                'name' => 'Super Admin',
                'description' => 'Mengelola seluruh modul dan pengaturan sistem.',
                'permissions' => Role::fullPermissions(),
            ],
            [
                'name' => 'Admin Gudang',
                'description' => 'Mengelola pengguna operasional, data master, dan transaksi gudang.',
                'permissions' => $this->adminGudangPermissions(),
            ],
            [
                'name' => 'Petugas Gudang',
                'description' => 'Menginput dan memperbarui transaksi barang masuk/keluar.',
                'permissions' => $this->petugasGudangPermissions(),
            ],
            [
                'name' => 'Viewer',
                'description' => 'Hanya melihat ringkasan dan data tanpa melakukan perubahan.',
                'permissions' => $this->viewerPermissions(),
            ],
        ];
    }

    private function adminGudangPermissions(): array
    {
        $permissions = Role::emptyPermissions();

        $permissions['dashboard']['read'] = true;
        $permissions['peran']['read'] = true;
        $permissions['pengguna']['create'] = true;
        $permissions['pengguna']['read'] = true;
        $permissions['pengguna']['update'] = true;
        $permissions['pengguna']['delete'] = true;
        $permissions['data_supplier']['read'] = true;
        $permissions['data_barang']['read'] = true;
        $permissions['data_persediaan']['read'] = true;
        $permissions['laporan']['read'] = true;
        $permissions['barang_masuk']['create'] = true;
        $permissions['barang_masuk']['read'] = true;
        $permissions['barang_masuk']['update'] = true;
        $permissions['barang_masuk']['delete'] = true;
        $permissions['barang_keluar']['create'] = true;
        $permissions['barang_keluar']['read'] = true;
        $permissions['barang_keluar']['update'] = true;
        $permissions['barang_keluar']['delete'] = true;
        $permissions['pengaturan']['read'] = true;
        $permissions['pengaturan']['update'] = true;

        return $permissions;
    }

    private function petugasGudangPermissions(): array
    {
        $permissions = Role::emptyPermissions();

        $permissions['dashboard']['read'] = true;
        $permissions['data_supplier']['read'] = true;
        $permissions['data_barang']['read'] = true;
        $permissions['data_persediaan']['read'] = true;
        $permissions['laporan']['read'] = true;
        $permissions['barang_masuk']['create'] = true;
        $permissions['barang_masuk']['read'] = true;
        $permissions['barang_masuk']['update'] = true;
        $permissions['barang_keluar']['create'] = true;
        $permissions['barang_keluar']['read'] = true;
        $permissions['barang_keluar']['update'] = true;
        $permissions['pengaturan']['read'] = true;
        $permissions['pengaturan']['update'] = true;

        return $permissions;
    }

    private function viewerPermissions(): array
    {
        $permissions = Role::emptyPermissions();

        $permissions['dashboard']['read'] = true;
        $permissions['data_supplier']['read'] = true;
        $permissions['data_barang']['read'] = true;
        $permissions['data_persediaan']['read'] = true;
        $permissions['laporan']['read'] = true;
        $permissions['barang_masuk']['read'] = true;
        $permissions['barang_keluar']['read'] = true;
        $permissions['pengaturan']['read'] = true;

        return $permissions;
    }
};
