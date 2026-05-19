<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RoleController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $roles = $this->roleQuery($search)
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
            'features' => Role::featureOptions(),
            'actions' => Role::actionLabels(),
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
            'features' => Role::featureOptions(),
            'actions' => Role::actionLabels(),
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
        if ($role->users()->exists()) {
            return redirect()
                ->route('roles.index')
                ->with('status', __('Peran tidak bisa dihapus karena masih digunakan oleh pengguna.'));
        }

        $role->delete();

        return redirect()
            ->route('roles.index')
            ->with('status', __('Peran berhasil dihapus.'));
    }

    public function export(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $roles = $this->roleQuery($search)
            ->latest('updated_at')
            ->get();

        $rows = $roles->map(function (Role $role): array {
            $permissionCount = collect($role->permissions)->flatten()->filter()->count();

            return [
                $role->name,
                $role->description ?: '-',
                $permissionCount,
                (int) $role->users_count,
                optional($role->updated_at)->translatedFormat('d M Y, H:i') ?? '-',
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Data Peran',
            'roles',
            ['Nama Peran', 'Deskripsi', 'Izin Aktif', 'Jumlah Pengguna', 'Terakhir Diupdate'],
            $rows,
            'landscape'
        );
    }

    private function roleQuery(string $search)
    {
        return Role::query()
            ->withCount('users')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            });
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
            'permissions' => ['required', 'array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => ['nullable', 'in:1'],
        ]);

        $validated['permissions'] = Role::normalizePermissions($validated['permissions'] ?? []);

        if (! collect($validated['permissions'])->flatten()->contains(true)) {
            throw ValidationException::withMessages([
                'permissions' => __('Pilih minimal satu hak akses untuk peran ini.'),
            ]);
        }

        return $validated;
    }
}
