<x-app-layout>
    <div class="table-page-shell">
        <div class="mx-auto max-w-7xl space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Laporan Barang Keluar') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Laporan histori transaksi barang keluar dan nilai HPP.') }}</p>
                </div>
            </x-page-header>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('laporan.barang-keluar.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" aria-label="{{ __('Cari transaksi') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-56" />
                            </label>
                        </form>

                        <a href="{{ route('laporan.barang-keluar.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                            <x-lucide-download class="h-4 w-4" />
                            <span>{{ __('Export') }}</span>
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table inventory-table">
                        <thead>
                            <tr>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('No') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('ID Barang Keluar') }}</th>
                                <th scope="col" class="whitespace-nowrap text-left">{{ __('Pengguna') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('ID Barang') }}</th>
                                <th scope="col" class="whitespace-nowrap text-left">{{ __('Nama Barang') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Jumlah Keluar') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('Tanggal Keluar') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-right">{{ __('HPP per Unit') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-right">{{ __('Total HPP') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($entries as $entry)
                                <tr class="transition hover:bg-slate-50/80">
                                    <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ $entries->firstItem() + $loop->index }}</td>
                                    <td class="whitespace-nowrap text-left font-semibold text-slate-900">{{ $entry->displayCode() }}</td>
                                    <td class="break-words text-left text-slate-600">{{ $entry->pengguna?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap text-left text-slate-600">{{ $entry->barang_id }}</td>
                                    <td class="break-words text-left font-medium text-slate-900">{{ $entry->barang?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ number_format((int) $entry->jumlah_keluar, 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap text-left text-slate-600">{{ \App\Support\InventoryDisplay::date($entry->tanggal_keluar) }} @if($entry->reversed_at)<span class="text-rose-600">(Dibatalkan)</span>@endif</td>
                                    <td class="whitespace-nowrap text-right tabular-nums text-slate-600">{{ \App\Support\InventoryDisplay::unitHpp($entry->total_hpp, (int) $entry->jumlah_keluar) }}</td>
                                    <td class="whitespace-nowrap text-right tabular-nums font-semibold text-slate-900">{{ \App\Support\InventoryDisplay::rupiah($entry->total_hpp) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="px-6 py-12 text-center text-slate-500">
                                        {{ __('Data laporan barang keluar belum tersedia.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$entries" />
            </section>
        </div>
    </div>
</x-app-layout>
