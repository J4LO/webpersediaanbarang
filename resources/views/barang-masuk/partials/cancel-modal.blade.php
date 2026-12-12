<x-modal name="barang-masuk-cancel-{{ $entry->id }}" maxWidth="lg" focusable restore-focus>
    <section id="cancel-barang-masuk-{{ $entry->id }}" role="dialog" aria-modal="true" aria-labelledby="incoming-cancel-title-{{ $entry->id }}" aria-describedby="incoming-cancel-description-{{ $entry->id }}" class="p-6">
        <h2 id="incoming-cancel-title-{{ $entry->id }}" class="text-xl font-semibold text-slate-900">{{ __('Batalkan Transaksi') }}</h2>
        <p class="mt-3 text-sm font-medium text-slate-700">{{ $entry->displayCode() }} &middot; {{ $entry->barang?->name ?? $entry->barang_id }}</p>
        <p id="incoming-cancel-description-{{ $entry->id }}" class="mt-3 text-sm leading-relaxed text-slate-600">
            {{ __('Pembatalan akan mengurangi stok tersedia sebesar :quantity unit dari batch ini. Riwayat penerimaan tetap disimpan.', ['quantity' => number_format((int) $entry->remaining_quantity, 0, ',', '.')]) }}
        </p>
        <p class="mt-2 text-sm text-slate-500">{{ __('Penerimaan hanya dapat dibatalkan jika batch belum pernah dialokasikan ke transaksi keluar.') }}</p>
        <form method="POST" action="{{ route('barang-masuk.destroy', $entry) }}" class="mt-6 flex flex-wrap justify-end gap-3">
            @csrf
            @method('DELETE')
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Kembali') }}</x-secondary-button>
            <x-danger-button>{{ __('Ya, Batalkan Transaksi') }}</x-danger-button>
        </form>
    </section>
</x-modal>
