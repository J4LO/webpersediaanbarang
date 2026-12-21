<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateRole = $authUser?->hasPermission('peran', 'create') ?? false;
        $canUpdateRole = $authUser?->hasPermission('peran', 'update') ?? false;
        $canDeleteRole = $authUser?->hasPermission('peran', 'delete') ?? false;
        $managingIds = $managingRoleIds ?? [];
    @endphp

    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Peran Pengguna') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola daftar peran dan hak akses pengguna.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('roles.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari nama peran...') }}" aria-label="{{ __('Cari nama peran...') }}" class="h-11 w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-64" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateRole)
                                <a href="{{ route('roles.create') }}" class="inline-flex h-11 items-center justify-center gap-1.5 rounded-xl border border-[#284034] bg-white px-3.5 text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8]">
                                    <x-lucide-plus class="h-4 w-4" />
                                    <span>{{ __('Tambah Peran Baru') }}</span>
                                </a>
                            @endif

                            <a href="{{ route('roles.export', ['q' => $search]) }}" class="inline-flex h-11 items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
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
                                <th class="whitespace-nowrap text-center">{{ __('No') }}</th>
                                <th>{{ __('Nama Peran') }}</th>
                                <th>{{ __('Deskripsi') }}</th>
                                <th class="whitespace-nowrap">{{ __('Izin Aktif') }}</th>
                                <th class="whitespace-nowrap">{{ __('Diupdate') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($roles as $role)
                            @php
                                $permissionCount = collect($role->permissions)->flatten()->filter()->count();
                                $hasAssignedUsers = (int) $role->users_count > 0;
                                $isLastManagingRole = count($managingIds) <= 1 && in_array($role->id, $managingIds, true);
                                $deleteBlockedReason = $hasAssignedUsers
                                    ? __('Peran tidak bisa dihapus karena masih digunakan oleh pengguna.')
                                    : ($isLastManagingRole ? __('Peran terakhir yang memiliki akses manajemen peran tidak dapat dihapus.') : null);
                                $canHardDelete = $canDeleteRole && $deleteBlockedReason === null;
                            @endphp
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="whitespace-nowrap text-center">{{ $roles->firstItem() + $loop->index }}</td>
                                <td>
                                    <div class="font-semibold text-slate-900">{{ $role->name }}</div>
                                    <div class="mt-0.5 text-[11px] text-slate-500">
                                        {{ __('Dipakai oleh :count pengguna', ['count' => $role->users_count]) }}
                                    </div>
                                </td>
                                <td class="break-words text-slate-500">{{ $role->description ?: '-' }}</td>
                                <td class="whitespace-nowrap">
                                    <span class="inline-flex rounded-full bg-[#e6ede8] px-2.5 py-1 text-xs font-semibold text-[#284034]">
                                        {{ $permissionCount }} {{ __('izin') }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap text-slate-500">{{ optional($role->updated_at)->format('d M Y, H:i') }}</td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="app-table-actions">
                                        @if ($canUpdateRole)
                                            <a href="{{ route('roles.edit', $role) }}" class="app-table-action-btn border-[#d0ddd4] text-[#284034] hover:bg-[#e6ede8]" title="{{ __('Edit Peran') }}" aria-label="{{ __('Edit :name', ['name' => $role->name]) }}">
                                                <x-lucide-pencil class="h-4 w-4" />
                                            </a>
                                        @endif

                                        @if ($canDeleteRole)
                                            @if ($canHardDelete)
                                                <button
                                                    type="button"
                                                    x-on:click="$dispatch('open-modal', 'role-delete-{{ $role->id }}')"
                                                    class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50"
                                                    title="{{ __('Hapus Peran') }}"
                                                    aria-label="{{ __('Hapus Peran :name', ['name' => $role->name]) }}"
                                                    aria-haspopup="dialog"
                                                    aria-controls="delete-role-{{ $role->id }}"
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
                                                        aria-label="{{ __('Hapus Peran Tidak Tersedia') }}"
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
                                <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                                    {{ __('Belum ada data peran. Klik "Tambah Peran" untuk mulai.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$roles" />
            </section>
        </div>
    </div>

    @foreach ($roles as $role)
        @php
            $hasAssignedUsers = (int) $role->users_count > 0;
            $isLastManagingRole = count($managingIds) <= 1 && in_array($role->id, $managingIds, true);
        @endphp
        @if ($canDeleteRole && ! $hasAssignedUsers && ! $isLastManagingRole)
            <x-confirm-delete-modal
                name="role-delete-{{ $role->id }}"
                dialogId="delete-role-{{ $role->id }}"
                :title="__('Hapus Peran?')"
                :subtitle="__('Konfirmasi penghapusan data peran pengguna')"
                :action="route('roles.destroy', $role)"
                :confirmLabel="__('Hapus Peran')"
                :loadingLabel="__('Menghapus...')"
                :cancelLabel="__('Kembali')"
                :details="[
                    ['label' => __('Nama Peran'), 'value' => $role->name],
                    ['label' => __('Jumlah Pengguna'), 'value' => $role->users_count . ' ' . __('pengguna')],
                ]"
                :noticeTitle="__('Peran ini tidak sedang digunakan oleh pengguna mana pun.')"
                :notice="__('Penghapusan peran bersifat permanen dan peran ini akan dihapus dari daftar otorisasi sistem.')"
            />
        @endif
    @endforeach
</x-app-layout>
