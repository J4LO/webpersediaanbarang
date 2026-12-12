<x-app-layout>
    <div class="table-page-shell">
        <div class="mx-auto max-w-7xl space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Laporan Stock') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Laporan persediaan barang dan nilai HPP terbaru per item.') }}</p>
                </div>
            </x-page-header>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('laporan.stock.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-64" />
                            </label>
                        </form>

                        <a href="{{ route('laporan.stock.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                            <x-lucide-download class="h-4 w-4" />
                            <span>{{ __('Export') }}</span>
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table">
                        <thead>
                            <tr>
                                <th class="whitespace-nowrap">{{ __('No') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Persediaan') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Barang') }}</th>
                                <th>{{ __('Nama Barang') }}</th>
                                <th class="whitespace-nowrap">{{ __('Persediaan') }}</th>
                                <th class="whitespace-nowrap">{{ __('HPP rata-rata saldo') }}</th>
                                <th class="whitespace-nowrap">{{ __('Nilai Persediaan') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($stocks as $stock)
                                <tr class="transition hover:bg-slate-50/80">
                                    <td class="whitespace-nowrap text-slate-600">{{ $stocks->firstItem() + $loop->index }}</td>
                                    <td class="whitespace-nowrap font-medium text-slate-700">{{ $stock['inventory_id'] }}</td>
                                    <td class="whitespace-nowrap text-slate-600">{{ $stock['item_id'] }}</td>
                                    <td class="break-words font-semibold text-slate-900">{{ $stock['item_name'] }}</td>
                                    <td class="whitespace-nowrap text-slate-600">{{ number_format($stock['stock'], 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap text-slate-700">{{ $stock['fifo_ready'] ? \App\Support\InventoryDisplay::rupiah($stock['hpp']) : '? (belum direkonsiliasi)' }}</td>
                                    <td class="whitespace-nowrap">{{ $stock['inventory_value'] === null ? '?' : \App\Support\InventoryDisplay::rupiah($stock['inventory_value']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                        {{ __('Data laporan stock belum tersedia.') }}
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
</x-app-layout>
