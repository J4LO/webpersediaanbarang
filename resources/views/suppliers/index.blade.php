<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateSupplier = $authUser?->hasPermission('data_supplier', 'create') ?? false;
        $canReadSupplier = $authUser?->hasPermission('data_supplier', 'read') ?? false;
        $canUpdateSupplier = $authUser?->hasPermission('data_supplier', 'update') ?? false;
        $canDeleteSupplier = $authUser?->hasPermission('data_supplier', 'delete') ?? false;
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
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Supplier') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola daftar supplier beserta kontak dan informasi profilnya.') }}</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('suppliers.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400 md:w-56" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateSupplier)
                            <a href="{{ route('suppliers.create') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                                <x-lucide-plus class="h-4 w-4" />
                                <span>{{ __('Tambah Supplier Baru') }}</span>
                            </a>
                            @endif

                            <a href="{{ route('suppliers.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#5f12f2] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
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
                                <th class="p-6">{{ __('Nama Supplier') }}</th>
                                <th class="p-6">{{ __('ID Supplier') }}</th>
                                <th class="p-6">{{ __('Nama Kontak') }}</th>
                                <th class="p-6">{{ __('Email') }}</th>
                                <th class="p-6">{{ __('Alamat') }}</th>
                                <th class="p-6">{{ __('No Telfon') }}</th>
                                <th class="p-6 text-right">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($suppliers as $supplier)
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="p-6">
                                    <div class="flex items-center gap-3">
                                        <div class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-sky-100 via-indigo-100 to-purple-100 text-xs font-semibold text-slate-700">
                                            {{ strtoupper(substr($supplier['name'], 0, 1)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-900">{{ $supplier['name'] }}</p>
                                            <p class="text-xs text-slate-500">{{ __('Profile Supplier') }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-6 font-medium text-slate-700">{{ $supplier['id'] }}</td>
                                <td class="p-6 text-slate-600">{{ $supplier['contact_name'] }}</td>
                                <td class="p-6 text-slate-600">{{ $supplier['email'] }}</td>
                                <td class="p-6 text-slate-600">{{ $supplier['address'] }}</td>
                                <td class="p-6 text-slate-600">{{ $supplier['phone'] }}</td>
                                <td class="p-6">
                                    <div class="flex items-center justify-end gap-2">
                                        @if ($canReadSupplier)
                                        <a href="{{ route('suppliers.show', $supplier['id']) }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Detail') }}">
                                            <x-lucide-eye class="h-4 w-4" />
                                        </a>
                                        @endif

                                        @if ($canUpdateSupplier)
                                        <a href="{{ route('suppliers.edit', $supplier['id']) }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Edit') }}">
                                            <x-lucide-pencil class="h-4 w-4" />
                                        </a>
                                        @endif

                                        @if ($canDeleteSupplier)
                                        <form method="POST" action="{{ route('suppliers.destroy', $supplier['id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-rose-200 text-rose-500 transition hover:bg-rose-50" aria-label="{{ __('Hapus') }}" onclick="return confirm('{{ __('Hapus supplier ini?') }}')">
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
                                    {{ __('Data supplier belum tersedia.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center justify-between gap-2">
                        @if ($suppliers->onFirstPage())
                        <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </button>
                        @else
                        <a href="{{ $suppliers->previousPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </a>
                        @endif

                        <span class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-indigo-50 px-3 text-xs font-semibold text-indigo-700">
                            {{ $suppliers->currentPage() }}
                        </span>

                        @if ($suppliers->hasMorePages())
                        <a href="{{ $suppliers->nextPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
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
