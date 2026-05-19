<?php

use App\Models\Role;
use App\Models\User;

function rolePermissions(array $enabled): array
{
    $permissions = Role::emptyPermissions();

    foreach ($enabled as $feature => $actions) {
        foreach ($actions as $action) {
            $permissions[$feature][$action] = true;
        }
    }

    return $permissions;
}

test('user without pengguna read permission cannot access users index', function () {
    $role = Role::query()->create([
        'name' => 'No User Access',
        'description' => 'Tidak punya akses data pengguna.',
        'permissions' => Role::emptyPermissions(),
    ]);

    $user = User::factory()->create(['role_id' => $role->id]);

    $response = $this->actingAs($user)->get(route('users.index'));

    $response->assertForbidden();
});

test('user with pengguna read permission can access users index', function () {
    $role = Role::query()->create([
        'name' => 'User Reader',
        'description' => 'Hanya bisa melihat data pengguna.',
        'permissions' => rolePermissions([
            'pengguna' => ['read'],
        ]),
    ]);

    $user = User::factory()->create(['role_id' => $role->id]);

    $response = $this->actingAs($user)->get(route('users.index'));

    $response->assertOk();
});

test('user with laporan read permission can access laporan menu pages', function () {
    $role = Role::query()->create([
        'name' => 'Laporan Reader',
        'description' => 'Hanya bisa melihat laporan.',
        'permissions' => rolePermissions([
            'laporan' => ['read'],
        ]),
    ]);

    $user = User::factory()->create(['role_id' => $role->id]);

    $this->actingAs($user)->get(route('laporan.index'))->assertOk();
    $this->actingAs($user)->get(route('laporan.barang-masuk.index'))->assertOk();
    $this->actingAs($user)->get(route('laporan.barang-keluar.index'))->assertOk();
    $this->actingAs($user)->get(route('laporan.stock.index'))->assertOk();
});

test('user with laporan read permission can export laporan pages', function () {
    $role = Role::query()->create([
        'name' => 'Laporan Exporter',
        'description' => 'Bisa export laporan.',
        'permissions' => rolePermissions([
            'laporan' => ['read'],
        ]),
    ]);

    $user = User::factory()->create(['role_id' => $role->id]);

    $response = $this->actingAs($user)->get(route('laporan.export'));
    $response->assertOk();
    $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $response = $this->actingAs($user)->get(route('laporan.barang-masuk.export'));
    $response->assertOk();
    $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $response = $this->actingAs($user)->get(route('laporan.barang-keluar.export'));
    $response->assertOk();
    $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $response = $this->actingAs($user)->get(route('laporan.stock.export'));
    $response->assertOk();
    $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
});

test('role can be created updated and deleted with proper permissions', function () {
    $adminRole = Role::query()->create([
        'name' => 'Role Manager',
        'description' => 'Mengelola role.',
        'permissions' => rolePermissions([
            'peran' => ['create', 'read', 'update', 'delete'],
        ]),
    ]);

    $admin = User::factory()->create(['role_id' => $adminRole->id]);

    $this->actingAs($admin)->post(route('roles.store'), [
        'name' => 'Kasir',
        'description' => 'Peran kasir.',
        'permissions' => [
            'dashboard' => ['read' => '1'],
            'barang_keluar' => ['read' => '1'],
        ],
    ])->assertRedirect(route('roles.index'));

    $createdRole = Role::query()->where('name', 'Kasir')->firstOrFail();

    $this->actingAs($admin)->patch(route('roles.update', $createdRole), [
        'name' => 'Kasir Update',
        'description' => 'Peran kasir update.',
        'permissions' => [
            'dashboard' => ['read' => '1'],
            'barang_keluar' => ['read' => '1', 'create' => '1'],
        ],
    ])->assertRedirect(route('roles.index'));

    $this->assertDatabaseHas('roles', [
        'id' => $createdRole->id,
        'name' => 'Kasir Update',
    ]);

    $this->actingAs($admin)->delete(route('roles.destroy', $createdRole))
        ->assertRedirect(route('roles.index'));

    $this->assertDatabaseMissing('roles', [
        'id' => $createdRole->id,
    ]);
});

test('role that is still assigned to users cannot be deleted', function () {
    $adminRole = Role::query()->create([
        'name' => 'Role Admin',
        'description' => 'Admin role.',
        'permissions' => rolePermissions([
            'peran' => ['delete', 'read'],
        ]),
    ]);

    $assignedRole = Role::query()->create([
        'name' => 'Operator',
        'description' => 'Operator role.',
        'permissions' => rolePermissions([
            'dashboard' => ['read'],
        ]),
    ]);

    $admin = User::factory()->create(['role_id' => $adminRole->id]);
    User::factory()->create(['role_id' => $assignedRole->id]);

    $this->actingAs($admin)->delete(route('roles.destroy', $assignedRole))
        ->assertRedirect(route('roles.index'));

    $this->assertDatabaseHas('roles', [
        'id' => $assignedRole->id,
    ]);
});
