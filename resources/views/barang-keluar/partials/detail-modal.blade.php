<x-modal name="barang-keluar-detail-{{ $entry->id }}" maxWidth="2xl" focusable restore-focus>
    <section id="detail-barang-keluar-{{ $entry->id }}" role="dialog" aria-modal="true" aria-labelledby="detail-title-{{ $entry->id }}" class="p-6">
        <header class="flex items-start justify-between gap-4">
            <div>
                <h2 id="detail-title-{{ $entry->id }}" class="text-xl font-semibold text-slate-900">{{ __('Detail Barang Keluar') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $entry->displayCode() }}</p>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]" aria-label="{{ __('Tutup detail transaksi') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </header>

        <dl class="mt-6 grid grid-cols-1 gap-5 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">{{ __('ID Transaksi') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $entry->displayCode() }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Pengguna') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->pengguna?->name ?? '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Barang') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->barang?->name ?? '-' }} <span class="block text-slate-500">{{ $entry->barang_id }}</span></dd></div>
            <div><dt class="text-slate-500">{{ __('Tanggal Keluar') }}</dt><dd class="mt-1 text-slate-900">{{ \App\Support\InventoryDisplay::date($entry->tanggal_keluar) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Jumlah Keluar') }}</dt><dd class="mt-1 text-slate-900">{{ number_format((int) $entry->jumlah_keluar, 0, ',', '.') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Status Transaksi') }}</dt><dd class="mt-1 font-semibold {{ $entry->reversed_at ? 'text-rose-600' : 'text-[#284034]' }}">{{ $entry->reversed_at ? __('Dibatalkan') : __('Aktif') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('HPP per Unit') }}</dt><dd class="mt-1 text-slate-900">{{ $formatRupiah($entry->hpp) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Total HPP') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $formatRupiah($entry->total_hpp) }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('Kode Referensi') }}</dt><dd class="mt-1 break-all text-slate-900">{{ $entry->kode_barang_keluar }}</dd></div>
        </dl>

        <section class="mt-6" aria-labelledby="allocation-title-{{ $entry->id }}">
            <h3 id="allocation-title-{{ $entry->id }}" class="text-sm font-semibold text-slate-900">{{ __('Detail Alokasi FIFO') }}</h3>
            <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                <table class="app-table">
                    <caption class="sr-only">{{ __('Alokasi batch untuk transaksi :code', ['code' => $entry->displayCode()]) }}</caption>
                    <thead><tr>
                        <th scope="col">{{ __('Batch Penerimaan') }}</th>
                        <th scope="col">{{ __('Tanggal Masuk') }}</th>
                        <th scope="col" class="text-right">{{ __('Jumlah') }}</th>
                        <th scope="col" class="text-right">{{ __('Harga Perolehan per Unit') }}</th>
                        <th scope="col" class="text-right">{{ __('Subtotal HPP') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse ($entry->alokasis as $allocation)
                            <tr>
                                <td class="break-all">{{ $allocation->barangMasuk?->kode_barang_masuk ?? '-' }}</td>
                                <td class="whitespace-nowrap">{{ \App\Support\InventoryDisplay::date($allocation->barangMasuk?->tanggal_masuk) }}</td>
                                <td class="text-right">{{ number_format((int) $allocation->quantity, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap text-right">{{ $formatRupiah($allocation->unit_cost) }}</td>
                                <td class="whitespace-nowrap text-right">{{ $formatRupiah($allocation->total_cost) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">{{ __('Detail alokasi belum tersedia.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="border-t border-slate-200 bg-slate-50 text-slate-900">
                        <tr><th scope="row" colspan="4" class="px-4 py-3 text-right">{{ __('Total HPP') }}</th><td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ $formatRupiah($entry->total_hpp) }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </section>
        <footer class="mt-6 flex justify-end">
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Tutup') }}</x-secondary-button>
        </footer>
    </section>
</x-modal>
