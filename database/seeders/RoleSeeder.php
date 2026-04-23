<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->roleDefinitions() as $definition) {
            Role::query()->updateOrCreate(
                ['name' => $definition['name']],
                [
                    'description' => $definition['description'],
                    'permissions' => $definition['permissions'],
                ]
            );
        }

        Role::query()->get()->each(function (Role $role): void {
            $normalizedPermissions = Role::normalizePermissions($role->permissions ?? []);
            $hasConnectedPermissions = collect($normalizedPermissions)->flatten()->contains(true);

            if (! $hasConnectedPermissions && ! $role->users()->exists()) {
                $role->delete();

                return;
            }

            if ($normalizedPermissions !== ($role->permissions ?? [])) {
                $role->update(['permissions' => $normalizedPermissions]);
            }
        });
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
        $permissions['barang_masuk']['read'] = true;
        $permissions['barang_keluar']['read'] = true;
        $permissions['pengaturan']['read'] = true;

        return $permissions;
    }
}
