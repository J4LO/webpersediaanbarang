<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateUser = $authUser?->hasPermission('pengguna', 'create') ?? false;
        $canUpdateUser = $authUser?->hasPermission('pengguna', 'update') ?? false;
        $canDeleteUser = $authUser?->hasPermission('pengguna', 'delete') ?? false;
        $adminIds = $activeAdminIds ?? [];
        $historyMap = $usersWithHistory ?? [];
    @endphp

    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Pengguna') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola akun pengguna aplikasi dan perannya.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('users.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari nama atau email pengguna...') }}" aria-label="{{ __('Cari nama atau email pengguna...') }}" class="h-11 w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-72" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateUser)
                                <a href="{{ route('users.create') }}" class="inline-flex h-11 items-center justify-center gap-1.5 rounded-xl border border-[#284034] bg-white px-3.5 text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8]">
                                    <x-lucide-plus class="h-4 w-4" />
                                    <span>{{ __('Tambah Pengguna Baru') }}</span>
                                </a>
                            @endif

                            <a href="{{ route('users.export', ['q' => $search]) }}" class="inline-flex h-11 items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                                <x-lucide-download class="h-4 w-4" />
                                <span>{{ __('Export') }}</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table">
                        <thead>
                            <tr>
                                <th>{{ __('Nama') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Pengguna') }}</th>
                                <th>{{ __('Email') }}</th>
                                <th class="whitespace-nowrap">{{ __('Password') }}</th>
                                <th class="whitespace-nowrap">{{ __('Status') }}</th>
                                <th>{{ __('Peran') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($users as $user)
                            @php
                                $userCode = 'P' . str_pad((string) $user->id, 2, '0', STR_PAD_LEFT);
                                $isActive = $user->status === 'active';
                                $isSelf = (int) auth()->id() === (int) $user->id;
                                $isLastAdmin = count($adminIds) <= 1 && in_array($user->id, $adminIds, true);
                                $hasHistory = isset($historyMap[$user->id]);
                                $deleteBlockedReason = $isSelf
                                    ? __('Akun login saat ini tidak bisa dihapus.')
                                    : ($isLastAdmin
                                        ? __('Pengguna terakhir yang memiliki hak administrasi peran tidak dapat dihapus.')
                                        : ($hasHistory ? __('Pengguna tidak dapat dihapus karena masih memiliki riwayat transaksi atau audit sistem.') : null));
                                $canHardDelete = $canDeleteUser && $deleteBlockedReason === null;
                            @endphp
                            <tr class="transition hover:bg-slate-50/80">
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <div class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600">
                                            {{ strtoupper(substr($user->name, 0, 1)) }}
                                        </div>
                                        <span class="break-words font-semibold text-slate-900">{{ $user->name }}</span>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap">{{ $userCode }}</td>
                                <td class="break-all text-slate-600">{{ $user->email }}</td>
                                <td class="whitespace-nowrap text-slate-400">********</td>
                                <td class="whitespace-nowrap">
                                    <x-transaction-status-badge :status="$isActive ? 'Aktif' : 'Nonaktif'" />
                                </td>
                                <td class="break-words text-slate-600">{{ $user->role?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="app-table-actions">
                                        @if ($canUpdateUser)
                                            <a href="{{ route('users.edit', $user) }}" class="app-table-action-btn border-[#d0ddd4] text-[#284034] hover:bg-[#e6ede8]" title="{{ __('Edit Pengguna') }}" aria-label="{{ __('Edit :name', ['name' => $user->name]) }}">
                                                <x-lucide-pencil class="h-4 w-4" />
                                            </a>
                                        @endif

                                        @if ($canDeleteUser)
                                            @if ($canHardDelete)
                                                <button
                                                    type="button"
                                                    x-on:click="$dispatch('open-modal', 'user-delete-{{ $user->id }}')"
                                                    class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50"
                                                    title="{{ __('Hapus Pengguna') }}"
                                                    aria-label="{{ __('Hapus Pengguna :name', ['name' => $user->name]) }}"
                                                    aria-haspopup="dialog"
                                                    aria-controls="delete-user-{{ $user->id }}"
                                                >
                                                    <x-lucide-trash-2 class="h-4 w-4" />
                                                </button>
                                            @else
                                                <span class="inline-flex" title="{{ $deleteBlockedReason }}">
                                                    <button
                                                        type="button"
                                                        disabled
                                                        class="app-table-action-btn cursor-not-allowed border-slate-200 bg-slate-100 text-slate-400"
                                                        title="{{ $deleteBlockedReason }}"
                                                        aria-label="{{ __('Hapus Pengguna Tidak Tersedia') }}"
                                                    >
                                                        <x-lucide-trash-2 class="h-4 w-4" />
                                                    </button>
                                                </span>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                    {{ __('Belum ada data pengguna. Klik "Tambah Pengguna Baru" untuk mulai.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$users" />
            </section>
        </div>
    </div>

    @foreach ($users as $user)
        @php
            $userCode = 'P' . str_pad((string) $user->id, 2, '0', STR_PAD_LEFT);
            $isSelf = (int) auth()->id() === (int) $user->id;
            $isLastAdmin = count($adminIds) <= 1 && in_array($user->id, $adminIds, true);
            $hasHistory = isset($historyMap[$user->id]);
        @endphp
        @if ($canDeleteUser && ! $isSelf && ! $isLastAdmin && ! $hasHistory)
            <x-confirm-delete-modal
                name="user-delete-{{ $user->id }}"
                dialogId="delete-user-{{ $user->id }}"
                :title="__('Hapus Pengguna?')"
                :subtitle="__('Konfirmasi penghapusan akun pengguna aplikasi')"
                :action="route('users.destroy', $user)"
                :confirmLabel="__('Hapus Pengguna')"
                :loadingLabel="__('Menghapus...')"
                :cancelLabel="__('Kembali')"
                :details="[
                    ['label' => __('ID Pengguna'), 'value' => $userCode],
                    ['label' => __('Nama Pengguna'), 'value' => $user->name],
                    ['label' => __('Email'), 'value' => $user->email],
                    ['label' => __('Peran'), 'value' => $user->role?->name ?? '-'],
                ]"
                :noticeTitle="__('Akun ini belum memiliki keterkaitan histori transaksi atau audit sistem.')"
                :notice="__('Penghapusan akun pengguna bersifat permanen dan pengguna tidak dapat lagi mengakses aplikasi.')"
            />
        @endif
    @endforeach
</x-app-layout>
