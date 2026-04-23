<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateUser = $authUser?->hasPermission('pengguna', 'create') ?? false;
        $canUpdateUser = $authUser?->hasPermission('pengguna', 'update') ?? false;
        $canDeleteUser = $authUser?->hasPermission('pengguna', 'delete') ?? false;
    @endphp

    <div class="px-4 py-6 sm:px-6 lg:px-8">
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
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400 md:w-52" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateUser)
                                <a href="{{ route('users.create') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                                    <x-lucide-plus class="h-4 w-4" />
                                    <span>{{ __('Tambah Pengguna Baru') }}</span>
                                </a>
                            @endif

                            <a href="{{ route('users.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#5f12f2] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
                                <x-lucide-download class="h-4 w-4" />
                                <span>{{ __('Export') }}</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="p-6">{{ __('Nama') }}</th>
                                <th class="p-6">{{ __('ID Pengguna') }}</th>
                                <th class="p-6">{{ __('Email') }}</th>
                                <th class="p-6">{{ __('Password') }}</th>
                                <th class="p-6">{{ __('Status') }}</th>
                                <th class="p-6">{{ __('Peran') }}</th>
                                <th class="p-6 text-right">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($users as $user)
                            @php
                            $userCode = 'P' . str_pad((string) $user->id, 2, '0', STR_PAD_LEFT);
                            $isActive = $user->status === 'active';
                            @endphp
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="p-6">
                                    <div class="flex items-center gap-3">
                                        <div class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600">
                                            {{ strtoupper(substr($user->name, 0, 1)) }}
                                        </div>
                                        <span class="font-semibold text-slate-900">{{ $user->name }}</span>
                                    </div>
                                </td>
                                <td class="p-6">{{ $userCode }}</td>
                                <td class="p-6 text-slate-600">{{ $user->email }}</td>
                                <td class="p-6 text-slate-400">********</td>
                                <td class="p-6">
                                    <span @class([ 'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold' , 'bg-emerald-50 text-emerald-700'=> $isActive,
                                        'bg-slate-100 text-slate-500' => ! $isActive,
                                        ])>
                                        {{ $isActive ? __('Active') : __('Inactive') }}
                                    </span>
                                </td>
                                <td class="p-6 text-slate-600">{{ $user->role?->name ?? '-' }}</td>
                                <td class="p-6">
                                    <div class="flex items-center justify-end gap-2">
                                        @if ($canUpdateUser)
                                            <a href="{{ route('users.edit', $user) }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Edit') }}">
                                                <x-lucide-pencil class="h-4 w-4" />
                                            </a>
                                        @endif

                                        @if ($canDeleteUser)
                                            <form method="POST" action="{{ route('users.destroy', $user) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-rose-200 text-rose-500 transition hover:bg-rose-50" aria-label="{{ __('Hapus') }}" onclick="return confirm('{{ __('Hapus pengguna ini?') }}')">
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

                <div class="border-t border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center justify-between gap-2">
                        @if ($users->onFirstPage())
                        <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </button>
                        @else
                        <a href="{{ $users->previousPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </a>
                        @endif

                        <span class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-indigo-50 px-3 text-xs font-semibold text-indigo-700">
                            {{ $users->currentPage() }}
                        </span>

                        @if ($users->hasMorePages())
                        <a href="{{ $users->nextPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            <span>{{ __('Selanjutnya') }}</span>
                            <x-lucide-arrow-right class="h-3.5 w-3.5" />
                        </a>
                        @else
                        <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                            <span>{{ __('Selanjutnya') }}</span>
                            <x-lucide-arrow-right class="h-3.5 w-3.5" />
                        </button>
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
