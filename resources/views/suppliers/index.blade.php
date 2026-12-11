<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateSupplier = $authUser?->hasPermission('data_supplier', 'create') ?? false;
        $canReadSupplier = $authUser?->hasPermission('data_supplier', 'read') ?? false;
        $canUpdateSupplier = $authUser?->hasPermission('data_supplier', 'update') ?? false;
        $canDeleteSupplier = $authUser?->hasPermission('data_supplier', 'delete') ?? false;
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
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-56" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateSupplier)
                            <a href="{{ route('suppliers.create') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                                <x-lucide-plus class="h-4 w-4" />
                                <span>{{ __('Tambah Supplier Baru') }}</span>
                            </a>
                            @endif

                            <a href="{{ route('suppliers.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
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
                                <th class="whitespace-nowrap">{{ __('No') }}</th>
                                <th>{{ __('Nama Supplier') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Supplier') }}</th>
                                <th>{{ __('Nama Kontak') }}</th>
                                <th>{{ __('Email') }}</th>
                                <th>{{ __('Alamat') }}</th>
                                <th class="whitespace-nowrap">{{ __('No Telfon') }}</th>
                                <th class="whitespace-nowrap text-right">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($suppliers as $supplier)
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="whitespace-nowrap text-slate-600">{{ $suppliers->firstItem() + $loop->index }}</td>
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <div class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-[#e6ede8] via-[#d8e4dc] to-[#f4ece0] text-xs font-semibold text-slate-700">
                                            {{ strtoupper(substr($supplier['name'], 0, 1)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="font-semibold leading-snug text-slate-900">{{ $supplier['name'] }}</p>
                                            <p class="text-[11px] text-slate-500">{{ __('Profile Supplier') }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap font-medium text-slate-700">{{ $supplier['id'] }}</td>
                                <td class="break-words text-slate-600">{{ $supplier['contact_name'] }}</td>
                                <td class="break-all text-slate-600">{{ $supplier['email'] }}</td>
                                <td class="break-words text-slate-600">{{ $supplier['address'] }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ $supplier['phone'] }}</td>
                                <td class="whitespace-nowrap">
                                    <div class="app-table-actions">
                                        @if ($canReadSupplier)
                                        <a href="{{ route('suppliers.show', $supplier['id']) }}" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Detail') }}">
                                            <x-lucide-eye class="h-4 w-4" />
                                        </a>
                                        @endif

                                        @if ($canUpdateSupplier)
                                        <a href="{{ route('suppliers.edit', $supplier['id']) }}" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Edit') }}">
                                            <x-lucide-pencil class="h-4 w-4" />
                                        </a>
                                        @endif

                                        @if ($canDeleteSupplier)
                                        <form method="POST" action="{{ route('suppliers.destroy', $supplier['id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50" aria-label="{{ __('Hapus') }}" onclick="return confirm('{{ __('Hapus supplier ini?') }}')">
                                                <x-lucide-trash-2 class="h-4 w-4" />
                                            </button>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center text-slate-500">
                                    {{ __('Data supplier belum tersedia.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$suppliers" />
            </section>
        </div>
    </div>
</x-app-layout>
