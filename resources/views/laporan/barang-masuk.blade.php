<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <section class="flex flex-col gap-2 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Laporan Barang Masuk') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Laporan histori transaksi barang masuk dari supplier.') }}</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('laporan.barang-masuk.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400 md:w-64" />
                            </label>
                        </form>

                        <a href="{{ route('laporan.barang-masuk.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#5f12f2] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
                            <x-lucide-download class="h-4 w-4" />
                            <span>{{ __('Export') }}</span>
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="p-6">{{ __('No') }}</th>
                                <th class="p-6">{{ __('ID Barang Masuk') }}</th>
                                <th class="p-6">{{ __('ID Barang') }}</th>
                                <th class="p-6">{{ __('ID Pengguna') }}</th>
                                <th class="p-6">{{ __('Nama Pengguna') }}</th>
                                <th class="p-6">{{ __('ID Supplier') }}</th>
                                <th class="p-6">{{ __('Nama Supplier') }}</th>
                                <th class="p-6">{{ __('Jumlah Barang') }}</th>
                                <th class="p-6">{{ __('Tanggal Masuk') }}</th>
                                <th class="p-6">{{ __('Total Harga') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($entries as $entry)
                                @php
                                    $penggunaCode = 'P' . str_pad((string) $entry->pengguna_id, 2, '0', STR_PAD_LEFT);
                                @endphp
                                <tr class="transition hover:bg-slate-50/80">
                                    <td class="p-6 text-slate-600">{{ $entries->firstItem() + $loop->index }}</td>
                                    <td class="p-6 font-semibold text-slate-900">{{ $entry->kode_barang_masuk }}</td>
                                    <td class="p-6 text-slate-600">{{ $entry->barang_id }}</td>
                                    <td class="p-6 text-slate-600">{{ $penggunaCode }}</td>
                                    <td class="p-6 text-slate-600">{{ $entry->pengguna?->name ?? '-' }}</td>
                                    <td class="p-6 text-slate-600">{{ $entry->supplier_id }}</td>
                                    <td class="p-6 text-slate-600">{{ $entry->supplier_name }}</td>
                                    <td class="p-6 text-slate-600">{{ number_format((int) $entry->jumlah_barang, 0, ',', '.') }}</td>
                                    <td class="p-6 text-slate-600">{{ optional($entry->tanggal_masuk)->format('d M Y') }}</td>
                                    <td class="p-6 font-semibold text-slate-700">{{ __('Rp') }} {{ number_format((float) $entry->total_harga, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="px-6 py-12 text-center text-slate-500">
                                        {{ __('Data laporan barang masuk belum tersedia.') }}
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
