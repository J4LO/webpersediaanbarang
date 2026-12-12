<x-modal name="barang-masuk-detail-{{ $entry->id }}" maxWidth="2xl" focusable restore-focus>
    <section id="detail-barang-masuk-{{ $entry->id }}" role="dialog" aria-modal="true" aria-labelledby="incoming-title-{{ $entry->id }}" class="p-6">
        <header class="flex items-start justify-between gap-4">
            <div>
                <h2 id="incoming-title-{{ $entry->id }}" class="text-xl font-semibold text-slate-900">{{ __('Detail Barang Masuk') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $entry->displayCode() }}</p>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]" aria-label="{{ __('Tutup detail transaksi') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </header>
        <dl class="mt-6 grid grid-cols-1 gap-5 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">{{ __('ID Transaksi') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $entry->displayCode() }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Status Transaksi') }}</dt><dd class="mt-1 font-semibold {{ $entry->reversed_at ? 'text-rose-600' : 'text-[#284034]' }}">{{ $entry->reversed_at ? __('Dibatalkan') : __('Aktif') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('ID Barang') }}</dt><dd class="mt-1 text-slate-900">{{ $entry->barang_id }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Nama Barang') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->barang?->name ?? '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Pengguna') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->pengguna?->name ?? '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Supplier') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->supplier?->name ?? $entry->supplier_name ?? '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Tanggal Masuk') }}</dt><dd class="mt-1 text-slate-900">{{ \App\Support\InventoryDisplay::date($entry->tanggal_masuk) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Jumlah Barang Masuk') }}</dt><dd class="mt-1 text-slate-900">{{ number_format((int) $entry->jumlah_barang, 0, ',', '.') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Harga Perolehan per Unit') }}</dt><dd class="mt-1 text-slate-900">{{ $formatRupiah($entry->harga_beli) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Total Harga') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $formatRupiah($entry->total_harga) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Stok Batch Terpakai') }}</dt><dd class="mt-1 text-slate-900">{{ $entry->remaining_quantity === null ? __('Belum direkonsiliasi') : number_format((int) $entry->used_quantity, 0, ',', '.') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Sisa Stok Batch FIFO') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $entry->remaining_quantity === null ? __('Belum direkonsiliasi') : number_format($entry->remaining_quantity, 0, ',', '.') }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('Kode Referensi') }}</dt><dd class="mt-1 break-all text-slate-900">{{ $entry->kode_barang_masuk }}</dd></div>
        </dl>
        <p class="mt-5 text-xs leading-relaxed text-slate-500">{{ __('Stok terpakai mengikuti alokasi pengeluaran aktif. Stok yang dikembalikan melalui reversal kembali tersedia pada batch asal.') }}</p>
        @if ($entry->alokasis_exists && ! $entry->reversed_at)
            <p class="mt-2 text-xs text-slate-500">{{ __('Batch ini pernah dialokasikan dan tidak dapat dibatalkan, termasuk setelah reversal pengeluaran.') }}</p>
        @endif
        <footer class="mt-6 flex justify-end">
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Tutup') }}</x-secondary-button>
        </footer>
    </section>
</x-modal>
