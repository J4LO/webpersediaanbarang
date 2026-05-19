<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $superAdminRole = Role::query()->firstOrCreate(
            ['name' => 'Super Admin'],
            [
                'description' => 'Mengelola seluruh modul dan pengaturan sistem.',
                'permissions' => Role::fullPermissions(),
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'superadmin@example.com'],
            [
                'name' => 'Super Admin',
                'role_id' => $superAdminRole->id,
                'status' => 'active',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );
    }
}
