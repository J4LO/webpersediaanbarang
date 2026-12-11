<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateUser = $authUser?->hasPermission('pengguna', 'create') ?? false;
        $canUpdateUser = $authUser?->hasPermission('pengguna', 'update') ?? false;
        $canDeleteUser = $authUser?->hasPermission('pengguna', 'delete') ?? false;
    @endphp

    <div class="table-page-shell">
        <div class="mx-auto max-w-7xl space-y-5">
            @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ session('status') }}
            </div>
            @endif

            <section class="flex flex-col gap-2 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Pengguna') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola akun pengguna aplikasi dan perannya.') }}</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('users.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-52" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateUser)
                                <a href="{{ route('users.create') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                                    <x-lucide-plus class="h-4 w-4" />
                                    <span>{{ __('Tambah Pengguna Baru') }}</span>
                                </a>
                            @endif

                            <a href="{{ route('users.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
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
                                <th class="whitespace-nowrap text-right">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($users as $user)
                            @php
                            $userCode = 'P' . str_pad((string) $user->id, 2, '0', STR_PAD_LEFT);
                            $isActive = $user->status === 'active';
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
                                    <span @class([ 'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold' , 'bg-emerald-50 text-emerald-700'=> $isActive,
                                        'bg-slate-100 text-slate-500' => ! $isActive,
                                        ])>
                                        {{ $isActive ? __('Active') : __('Inactive') }}
                                    </span>
                                </td>
                                <td class="break-words text-slate-600">{{ $user->role?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap">
                                    <div class="app-table-actions">
                                        @if ($canUpdateUser)
                                            <a href="{{ route('users.edit', $user) }}" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Edit') }}">
                                                <x-lucide-pencil class="h-4 w-4" />
                                            </a>
                                        @endif

                                        @if ($canDeleteUser)
                                            <form method="POST" action="{{ route('users.destroy', $user) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50" aria-label="{{ __('Hapus') }}" onclick="return confirm('{{ __('Hapus pengguna ini?') }}')">
                                                    <x-lucide-trash-2 class="h-4 w-4" />
                                                </button>
                                            </form>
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
</x-app-layout>
