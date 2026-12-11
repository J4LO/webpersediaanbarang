<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateBarang = $authUser?->hasPermission('data_barang', 'create') ?? false;
        $canUpdateBarang = $authUser?->hasPermission('data_barang', 'update') ?? false;
        $canDeleteBarang = $authUser?->hasPermission('data_barang', 'delete') ?? false;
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
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Barang') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola master barang berdasarkan kategori, satuan, dan harga.') }}</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('barang.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-56" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateBarang)
                            <a href="{{ route('barang.create') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                                <x-lucide-plus class="h-4 w-4" />
                                <span>{{ __('Tambah Barang Baru') }}</span>
                            </a>
                            @endif

                            <a href="{{ route('barang.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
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
                                <th>{{ __('Nama Barang') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Barang') }}</th>
                                <th>{{ __('Kategori Barang') }}</th>
                                <th class="whitespace-nowrap">{{ __('Satuan') }}</th>
                                <th class="whitespace-nowrap">{{ __('Harga') }}</th>
                                <th class="whitespace-nowrap text-right">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($items as $item)
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="whitespace-nowrap text-slate-600">{{ $items->firstItem() + $loop->index }}</td>
                                <td class="break-words font-semibold text-slate-900">{{ $item['name'] }}</td>
                                <td class="whitespace-nowrap font-medium text-slate-700">{{ $item['id'] }}</td>
                                <td class="break-words text-slate-600">{{ $item['category'] }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ $item['unit'] }}</td>
                                <td class="whitespace-nowrap text-slate-700">{{ __('Rp') }} {{ number_format($item['price'], 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap">
                                    <div class="app-table-actions">
                                        @if ($canUpdateBarang)
                                        <a href="{{ route('barang.edit', $item['id']) }}" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Edit') }}">
                                            <x-lucide-pencil class="h-4 w-4" />
                                        </a>
                                        @endif

                                        @if ($canDeleteBarang)
                                        <form method="POST" action="{{ route('barang.destroy', $item['id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50" aria-label="{{ __('Hapus') }}" onclick="return confirm('{{ __('Hapus barang ini?') }}')">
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
                                    {{ __('Data barang belum tersedia.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$items" />
            </section>
        </div>
    </div>
</x-app-layout>
