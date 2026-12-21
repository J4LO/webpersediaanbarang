<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Laporan Barang Keluar') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Laporan histori transaksi barang keluar dan nilai HPP.') }}</p>
                </div>
            </x-page-header>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <x-report-filters kind="keluar" :filters="$filters" :options="$filterOptions" />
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
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($entries as $entry)
                                <tr class="transition hover:bg-slate-50/80">
                                    <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ $entries->firstItem() + $loop->index }}</td>
                                    <td class="whitespace-nowrap text-left font-semibold text-slate-900">
                                        {{ $entry->displayCode() }}
                                        @if ($entry->replaces)
                                            <span class="block text-[11px] font-normal text-slate-400">{{ __('Pengganti :code', ['code' => $entry->replaces->displayCode()]) }}</span>
                                        @elseif ($entry->replacedBy)
                                            <span class="block text-[11px] font-normal text-amber-600">{{ __('-> :code', ['code' => $entry->replacedBy->displayCode()]) }}</span>
                                        @endif
                                    </td>
                                    <td class="break-words text-left text-slate-600">{{ $entry->pengguna?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap text-left text-slate-600">{{ $entry->barang_id }}</td>
                                    <td class="break-words text-left font-medium text-slate-900">{{ $entry->barang?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ number_format((int) $entry->jumlah_keluar, 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap text-left text-slate-600">{{ \App\Support\InventoryDisplay::date($entry->tanggal_keluar) }}</td>
                                    <td class="whitespace-nowrap text-right tabular-nums text-slate-600">{{ \App\Support\InventoryDisplay::unitHpp($entry->total_hpp, (int) $entry->jumlah_keluar) }}</td>
                                    <td class="whitespace-nowrap text-right tabular-nums font-semibold text-slate-900">{{ \App\Support\InventoryDisplay::rupiah($entry->total_hpp) }}</td>
                                    <td class="whitespace-nowrap text-center">
                                        <x-transaction-status-badge :status="$entry->statusLabel()" />
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="px-6 py-12 text-center text-slate-500">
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
