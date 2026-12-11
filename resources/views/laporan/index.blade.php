<x-app-layout>
    <div class="table-page-shell">
        <div class="mx-auto max-w-7xl space-y-5">
            <section class="flex flex-col gap-2 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Laporan') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Ringkasan dan histori transaksi barang masuk serta barang keluar.') }}</p>
                </div>
            </section>

            <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-sm font-medium text-slate-600">{{ __('Total Barang Masuk') }}</p>
                    <p class="mt-3 text-3xl font-semibold leading-none text-slate-900">{{ number_format($summary['total_incoming_qty']) }}</p>
                    <p class="mt-2 text-xs font-medium text-slate-500">
                        {{ __('Nilai: Rp :amount', ['amount' => number_format($summary['total_incoming_value'], 0, ',', '.')]) }}
                    </p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-sm font-medium text-slate-600">{{ __('Total Barang Keluar') }}</p>
                    <p class="mt-3 text-3xl font-semibold leading-none text-slate-900">{{ number_format($summary['total_outgoing_qty']) }}</p>
                    <p class="mt-2 text-xs font-medium text-slate-500">
                        {{ __('Nilai: Rp :amount', ['amount' => number_format($summary['total_outgoing_value'], 0, ',', '.')]) }}
                    </p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-sm font-medium text-slate-600">{{ __('Stok Saat Ini') }}</p>
                    <p class="mt-3 text-3xl font-semibold leading-none text-slate-900">{{ number_format($summary['current_stock']) }}</p>
                    <p class="mt-2 text-xs font-medium text-slate-500">{{ __('Selisih akumulasi masuk dan keluar') }}</p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-sm font-medium text-slate-600">{{ __('Total Transaksi') }}</p>
                    <p class="mt-3 text-3xl font-semibold leading-none text-slate-900">{{ number_format($transactions->total()) }}</p>
                    <p class="mt-2 text-xs font-medium text-slate-500">{{ __('Data transaksi yang tercatat') }}</p>
                </article>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('laporan.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-64" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            <a href="{{ route('laporan.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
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
                                <th class="whitespace-nowrap">{{ __('Kode Transaksi') }}</th>
                                <th class="whitespace-nowrap">{{ __('Jenis') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Barang') }}</th>
                                <th class="whitespace-nowrap">{{ __('Jumlah') }}</th>
                                <th class="whitespace-nowrap">{{ __('Tanggal') }}</th>
                                <th class="whitespace-nowrap">{{ __('Nilai') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($transactions as $transaction)
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="whitespace-nowrap font-semibold text-slate-900">{{ $transaction['code'] }}</td>
                                <td class="whitespace-nowrap">
                                    <span @class([ 'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold' , 'bg-emerald-50 text-emerald-700'=> $transaction['type'] === 'Masuk',
                                        'bg-amber-50 text-amber-700' => $transaction['type'] === 'Keluar',
                                        ])>
                                        {{ $transaction['type'] }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap text-slate-600">{{ $transaction['item_id'] }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ number_format($transaction['quantity'], 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ $transaction['date_label'] }}</td>
                                <td class="whitespace-nowrap font-semibold text-slate-700">{{ __('Rp') }} {{ number_format($transaction['value'], 0, ',', '.') }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-slate-500">
                                    {{ __('Data laporan belum tersedia.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$transactions" />
            </section>
        </div>
    </div>
</x-app-layout>