<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Role;
use App\Support\FilterFlashGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RoleController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        FilterFlashGuard::isolate($request, ['q']);
        $search = trim((string) $request->query('q', ''));

        $roles = $this->roleQuery($search)
            ->latest('updated_at')
            ->paginate(10)
            ->withQueryString();

        return view('roles.index', [
            'roles' => $roles,
            'search' => $search,
            'managingRoleIds' => $this->managingRoleIds(),
        ]);
    }

    public function create(): View
    {
        return view('roles.create', [
            'role' => new Role,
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
            ->with('success', __('Peran berhasil ditambahkan.'));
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
            ->with('success', __('Peran berhasil diperbarui.'));
    }

    public function destroy(Role $role): RedirectResponse
    {
        $blockedMessage = null;

        DB::transaction(function () use ($role, &$blockedMessage): void {
            $lockedRole = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();

            if ($lockedRole->users()->exists()) {
                $blockedMessage = __('Peran tidak bisa dihapus karena masih digunakan oleh pengguna.');

                return;
            }

            $managingIds = $this->managingRoleIds();
            if (count($managingIds) <= 1 && in_array($lockedRole->id, $managingIds, true)) {
                $blockedMessage = __('Peran terakhir yang memiliki akses manajemen peran tidak dapat dihapus.');

                return;
            }

            $lockedRole->delete();
        }, 3);

        if ($blockedMessage !== null) {
            return redirect()
                ->route('roles.index')
                ->with('warning', $blockedMessage);
        }

        return redirect()
            ->route('roles.index')
            ->with('success', __('Peran berhasil dihapus.'));
    }

    private function managingRoleIds(): array
    {
        return Role::query()
            ->get(['id', 'permissions'])
            ->filter(fn (Role $candidate): bool => $candidate->hasPermission('peran', 'update') || $candidate->hasPermission('peran', 'delete'))
            ->pluck('id')
            ->all();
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
