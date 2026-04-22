<?php

namespace App\Http\Controllers;

use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleController extends Controller
{
    private const PERMISSION_ACTIONS = ['create', 'read', 'update', 'delete'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $roles = Role::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest('updated_at')
            ->paginate(10)
            ->withQueryString();

        return view('roles.index', [
            'roles' => $roles,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('roles.create', [
            'role' => new Role(),
            'features' => $this->permissionFeatures(),
            'actions' => $this->permissionActionLabels(),
            'permissions' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);

        Role::query()->create($data);

        return redirect()
            ->route('roles.index')
            ->with('status', __('Peran berhasil ditambahkan.'));
    }

    public function edit(Role $role): View
    {
        return view('roles.edit', [
            'role' => $role,
            'features' => $this->permissionFeatures(),
            'actions' => $this->permissionActionLabels(),
            'permissions' => $role->permissions ?? [],
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $this->validatedData($request, $role);

        $role->update($data);

        return redirect()
            ->route('roles.index')
            ->with('status', __('Peran berhasil diperbarui.'));
    }

    public function destroy(Role $role): RedirectResponse
    {
        $role->delete();

        return redirect()
            ->route('roles.index')
            ->with('status', __('Peran berhasil dihapus.'));
    }

    private function validatedData(Request $request, ?Role $role = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')->ignore($role?->id),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => ['nullable', 'in:1'],
        ]);

        $validated['permissions'] = $this->sanitizePermissions($validated['permissions'] ?? []);

        return $validated;
    }

    private function sanitizePermissions(array $permissions): array
    {
        $clean = [];

        foreach ($this->permissionFeatures() as $feature) {
            $featureKey = $feature['key'];
            $clean[$featureKey] = [];

            foreach (self::PERMISSION_ACTIONS as $action) {
                $clean[$featureKey][$action] = data_get($permissions, "{$featureKey}.{$action}") === '1';
            }
        }

        return $clean;
    }

    private function permissionFeatures(): array
    {
        return [
            ['key' => 'dashboard', 'label' => __('Dashboard')],
            ['key' => 'peran', 'label' => __('Peran')],
            ['key' => 'pengguna', 'label' => __('Pengguna')],
            ['key' => 'data_supplier', 'label' => __('Data Supplier')],
            ['key' => 'data_barang', 'label' => __('Data Barang')],
            ['key' => 'data_persediaan', 'label' => __('Data Persediaan')],
            ['key' => 'barang_masuk', 'label' => __('Data Barang Masuk')],
            ['key' => 'barang_keluar', 'label' => __('Data Barang Keluar')],
            ['key' => 'data_pembelian', 'label' => __('Data Pembelian')],
            ['key' => 'pengaturan', 'label' => __('Pengaturan')],
        ];
    }

    private function permissionActionLabels(): array
    {
        return [
            'create' => __('Create'),
            'read' => __('Read'),
            'update' => __('Update'),
            'delete' => __('Delete'),
        ];
    }
}
