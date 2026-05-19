<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsPdf;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    use ExportsPdf;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $users = $this->userQuery($search)
            ->latest('updated_at')
            ->paginate(10)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('users.create', [
            'user' => new User(),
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
            ->with('status', __('Pengguna berhasil ditambahkan.'));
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
            ->with('status', __('Pengguna berhasil diperbarui.'));
    }

    public function destroy(User $user): RedirectResponse
    {
        if ((int) auth()->id() === (int) $user->id) {
            return redirect()
                ->route('users.index')
                ->with('status', __('Akun login saat ini tidak bisa dihapus.'));
        }

        $user->delete();

        return redirect()
            ->route('users.index')
            ->with('status', __('Pengguna berhasil dihapus.'));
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
}
