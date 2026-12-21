<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Persediaan') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Monitoring stok barang dan nilai persediaan terkini.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <x-barang-filters
                        :filters="$filters"
                        :categories="$categories"
                        :action="route('persediaan.index')"
                        :exportRoute="route('persediaan.export')"
                        :canCreate="false"
                        searchPlaceholder="Cari nama atau ID barang..."
                        searchSrLabel="Cari persediaan berdasarkan nama barang, ID barang, atau ID persediaan"
                        filterPanelId="persediaan-filters-panel"
                        filterTitle="Filter Data Persediaan"
                        filterAriaLabel="Filter data persediaan"
                        statusParam="stock_state"
                        statusLabel="Status Stok"
                        statusPlaceholder="Semua Status"
                        :statusOptions="['available' => 'Tersedia', 'low' => 'Menipis', 'empty' => 'Habis']"
                    />
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table">
                        <thead>
                            <tr>
                                <th class="whitespace-nowrap text-center">{{ __('No') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Persediaan') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Barang') }}</th>
                                <th>{{ __('Nama Barang') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Stok Tersedia') }}</th>
                                <th class="whitespace-nowrap">{{ __('Satuan') }}</th>
                                <th class="whitespace-nowrap text-center" title="{{ __('Batas minimum stok sebelum status Menipis') }}">{{ __('Stok Minimum') }}</th>
                                <th class="whitespace-nowrap text-right">{{ __('HPP Rata-rata Saldo') }}</th>
                                <th class="whitespace-nowrap text-right">{{ __('Nilai Persediaan') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Status Stok') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($stocks as $stock)
                                @php
                                    $qty = (int) $stock['stock'];
                                @endphp
                                <tr class="transition hover:bg-slate-50/80">
                                    <td class="whitespace-nowrap text-center text-slate-600">{{ $stocks->firstItem() + $loop->index }}</td>
                                    <td class="whitespace-nowrap font-medium text-slate-700">{{ $stock['inventory_id'] }}</td>
                                    <td class="whitespace-nowrap text-slate-600">{{ $stock['item_id'] }}</td>
                                    <td class="break-words font-medium text-slate-900">
                                        <span>{{ $stock['item_name'] }}</span>
                                        @if (! ($stock['is_active'] ?? true))
                                            <span class="ml-1.5 inline-flex items-center rounded bg-[#F1F5F9] px-1.5 py-0.5 text-[11px] font-medium text-[#64748B]">{{ __('Nonaktif') }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-center font-medium {{ $qty < 0 ? 'text-rose-700' : 'text-slate-700' }}">
                                        {{ number_format($qty, 0, ',', '.') }}
                                    </td>
                                    <td class="whitespace-nowrap text-slate-600">{{ $stock['unit'] ?: '-' }}</td>
                                    <td class="whitespace-nowrap text-center text-slate-600">{{ number_format((int) $stock['minimum_stock'], 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap text-right text-slate-700">{{ $stock['fifo_ready'] ? \App\Support\InventoryDisplay::rupiah($stock['hpp']) : 'Belum direkonsiliasi' }}</td>
                                    <td class="whitespace-nowrap text-right font-semibold text-slate-900">{{ $stock['inventory_value'] === null ? '-' : \App\Support\InventoryDisplay::rupiah($stock['inventory_value']) }}</td>
                                    <td class="whitespace-nowrap text-center">
                                        <x-transaction-status-badge :status="$stock['stock_status']" />
                                    </td>
                                    <td class="whitespace-nowrap text-center">
                                        <div class="app-table-actions">
                                            <button
                                                type="button"
                                                x-on:click="$dispatch('open-persediaan-detail', { url: @js(route('persediaan.show', $stock['item_id'])), id: @js($stock['inventory_id']), name: @js($stock['item_name']) })"
                                                class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                                                title="{{ __('Lihat Detail Persediaan') }}"
                                                aria-label="{{ __('Lihat Detail Persediaan :name', ['name' => $stock['item_name']]) }}"
                                                aria-haspopup="dialog"
                                                aria-controls="persediaan-detail-dialog"
                                            >
                                                <x-lucide-eye class="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="px-6 py-12 text-center text-slate-500">
                                        @if (($search ?? '') !== '' || filled($filters['stock_state'] ?? null) || filled($filters['category'] ?? null))
                                            {{ __('Tidak ada data persediaan yang sesuai dengan filter atau pencarian.') }}
                                        @else
                                            {{ __('Data persediaan belum tersedia.') }}
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$stocks" />
            </section>
        </div>
    </div>

    @include('persediaan.partials.detail-modal')
</x-app-layout>
