<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangMasuk;
use App\Models\InventoryAuditTrail;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Support\FilterFlashGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        FilterFlashGuard::isolate($request, ['q']);
        $search = trim((string) $request->query('q', ''));

        $users = $this->userQuery($search)
            ->latest('updated_at')
            ->paginate(10)
            ->withQueryString();

        $pageUserIds = $users->getCollection()->pluck('id')->all();

        return view('users.index', [
            'users' => $users,
            'search' => $search,
            'usersWithHistory' => $this->usersWithDependencyMap($pageUserIds),
            'activeAdminIds' => $this->activeAdminUserIds(),
        ]);
    }

    public function create(): View
    {
        return view('users.create', [
            'user' => new User,
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role_id' => ['required', 'exists:roles,id'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        User::query()->create($data);

        return redirect()
            ->route('users.index')
            ->with('success', __('Pengguna berhasil ditambahkan.'));
    }

    public function edit(User $user): View
    {
        return view('users.edit', [
            'user' => $user,
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'string',
                'email',
                'max:191',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role_id' => ['required', 'exists:roles,id'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->update($data);

        return redirect()
            ->route('users.index')
            ->with('success', __('Pengguna berhasil diperbarui.'));
    }

    public function destroy(User $user): RedirectResponse
    {
        $blockedMessage = null;

        DB::transaction(function () use ($user, &$blockedMessage): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ((int) auth()->id() === (int) $lockedUser->id) {
                $blockedMessage = __('Akun login saat ini tidak bisa dihapus.');

                return;
            }

            $activeAdmins = $this->activeAdminUserIds();
            if (count($activeAdmins) <= 1 && in_array($lockedUser->id, $activeAdmins, true)) {
                $blockedMessage = __('Pengguna terakhir yang memiliki hak administrasi peran tidak dapat dihapus.');

                return;
            }

            if ($this->usersWithDependencyMap([$lockedUser->id]) !== []) {
                $blockedMessage = __('Pengguna tidak dapat dihapus karena masih memiliki riwayat transaksi atau audit sistem.');

                return;
            }

            $lockedUser->delete();
        }, 3);

        if ($blockedMessage !== null) {
            return redirect()
                ->route('users.index')
                ->with('warning', $blockedMessage);
        }

        return redirect()
            ->route('users.index')
            ->with('success', __('Pengguna berhasil dihapus.'));
    }

    public function export(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $users = $this->userQuery($search)
            ->latest('updated_at')
            ->get();

        $rows = $users->map(function (User $user): array {
            $statusLabel = $user->status === 'active' ? 'Aktif' : 'Nonaktif';

            return [
                $user->name,
                $user->email,
                $statusLabel,
                $user->role?->name ?? '-',
                optional($user->updated_at)->translatedFormat('d M Y, H:i') ?? '-',
            ];
        })->all();

        return $this->streamPdfDownload(
            'Laporan Data Pengguna',
            'users',
            ['Nama', 'Email', 'Status', 'Peran', 'Terakhir Diupdate'],
            $rows,
            'landscape'
        );
    }

    private function userQuery(string $search)
    {
        return User::query()
            ->with('role')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($innerQuery) use ($search): void {
                    $innerQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('status', 'like', "%{$search}%")
                        ->orWhereHas('role', function ($roleQuery) use ($search): void {
                            $roleQuery->where('name', 'like', "%{$search}%");
                        });
                });
            });
    }

    private function activeAdminUserIds(): array
    {
        return User::query()
            ->with('role')
            ->where('status', 'active')
            ->get(['id', 'role_id', 'status'])
            ->filter(fn (User $candidate): bool => ($candidate->role?->hasPermission('peran', 'update') ?? false)
                || ($candidate->role?->hasPermission('peran', 'delete') ?? false))
            ->pluck('id')
            ->all();
    }

    private function usersWithDependencyMap(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $used = [];
        $collect = function (iterable $ids) use (&$used): void {
            foreach ($ids as $id) {
                if ($id !== null) {
                    $used[(int) $id] = true;
                }
            }
        };

        $collect(BarangMasuk::query()->whereIn('pengguna_id', $userIds)->distinct()->pluck('pengguna_id'));
        $collect(BarangMasuk::query()->whereIn('edited_by', $userIds)->distinct()->pluck('edited_by'));
        $collect(BarangMasuk::query()->whereIn('reversed_by', $userIds)->distinct()->pluck('reversed_by'));

        $collect(BarangKeluar::query()->whereIn('pengguna_id', $userIds)->distinct()->pluck('pengguna_id'));
        $collect(BarangKeluar::query()->whereIn('edited_by', $userIds)->distinct()->pluck('edited_by'));
        $collect(BarangKeluar::query()->whereIn('reversed_by', $userIds)->distinct()->pluck('reversed_by'));

        if (Schema::hasTable('inventory_audit_trails')) {
            $collect(InventoryAuditTrail::query()->whereIn('user_id', $userIds)->distinct()->pluck('user_id'));
        }
        if (Schema::hasTable('inventory_posting_requests')) {
            $collect(DB::table('inventory_posting_requests')->whereIn('actor_id', $userIds)->distinct()->pluck('actor_id'));
        }
        if (Schema::hasColumn('barangs', 'deactivated_by')) {
            $collect(Barang::query()->whereIn('deactivated_by', $userIds)->distinct()->pluck('deactivated_by'));
            $collect(Barang::query()->whereIn('reactivated_by', $userIds)->distinct()->pluck('reactivated_by'));
        }
        if (Schema::hasColumn('suppliers', 'deactivated_by')) {
            $collect(Supplier::query()->whereIn('deactivated_by', $userIds)->distinct()->pluck('deactivated_by'));
            $collect(Supplier::query()->whereIn('reactivated_by', $userIds)->distinct()->pluck('reactivated_by'));
        }

        return $used;
    }
}
