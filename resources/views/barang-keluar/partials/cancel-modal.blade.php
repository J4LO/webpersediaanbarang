<x-modal name="barang-keluar-cancel-{{ $entry->id }}" maxWidth="lg" focusable restore-focus>
    <section id="cancel-barang-keluar-{{ $entry->id }}" role="dialog" aria-modal="true" aria-labelledby="cancel-title-{{ $entry->id }}" aria-describedby="cancel-description-{{ $entry->id }}" class="p-6">
        <h2 id="cancel-title-{{ $entry->id }}" class="text-xl font-semibold text-slate-900">{{ __('Batalkan Transaksi') }}</h2>
        <p class="mt-3 text-sm font-medium text-slate-700">{{ $entry->displayCode() }} &middot; {{ $entry->barang?->name ?? $entry->barang_id }}</p>
        <p id="cancel-description-{{ $entry->id }}" class="mt-3 text-sm leading-relaxed text-slate-600">
            {{ __('Pembatalan akan mengembalikan :quantity unit ke batch penerimaan asal dan menambah stok tersedia. Riwayat transaksi serta alokasi FIFO tetap disimpan.', ['quantity' => number_format((int) $entry->jumlah_keluar, 0, ',', '.')]) }}
        </p>
        <p class="mt-2 text-sm text-slate-500">{{ __('Hanya transaksi keluar aktif terakhir untuk barang ini yang dapat dibatalkan.') }}</p>
        <form method="POST" action="{{ route('barang-keluar.destroy', $entry) }}" class="mt-6 flex flex-wrap justify-end gap-3">
            @csrf
            @method('DELETE')
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Kembali') }}</x-secondary-button>
            <x-danger-button>{{ __('Ya, Batalkan Transaksi') }}</x-danger-button>
        </form>
    </section>
</x-modal>
