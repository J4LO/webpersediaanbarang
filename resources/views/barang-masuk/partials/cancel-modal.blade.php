@php
    $snapshot = $itemStocks[$entry->barang_id] ?? ['stock' => 0, 'value_cents' => 0];
    $currentStock = (int) ($snapshot['stock'] ?? 0);
    $batchQty = (int) $entry->remaining_quantity;
    $projectedStock = max(0, $currentStock - $batchQty);
    $unitLabel = $entry->barang?->unit ?: 'unit';
@endphp

<x-modal name="barang-masuk-cancel-{{ $entry->id }}" maxWidth="lg" focusable restore-focus>
    <section id="cancel-barang-masuk-{{ $entry->id }}" role="dialog" aria-modal="true" aria-labelledby="incoming-cancel-title-{{ $entry->id }}" aria-describedby="incoming-cancel-description-{{ $entry->id }}" class="p-6">
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                    <x-lucide-ban class="h-5 w-5" />
                </span>
                <div>
                    <h2 id="incoming-cancel-title-{{ $entry->id }}" class="text-lg font-semibold text-slate-900">{{ __('Batalkan Transaksi') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Konfirmasi pembatalan transaksi barang masuk') }}</p>
                </div>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="{{ __('Tutup') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <dl class="mt-4 grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
            <div>
                <dt class="text-xs text-slate-500">{{ __('ID Transaksi') }}</dt>
                <dd class="mt-0.5 font-semibold text-slate-900">{{ $entry->displayCode() }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Nama Barang') }}</dt>
                <dd class="mt-0.5 font-medium text-slate-900">{{ $entry->barang?->name ?? $entry->barang_id }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Jumlah Transaksi') }}</dt>
                <dd class="mt-0.5 font-medium text-slate-900">{{ number_format((int) $entry->jumlah_barang, 0, ',', '.') }} {{ $unitLabel }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Dampak Nilai Persediaan') }}</dt>
                <dd class="mt-0.5 font-semibold text-rose-600">-{{ $formatRupiah($entry->total_harga) }}</dd>
            </div>
            <div class="col-span-2 border-t border-slate-200 pt-2">
                <dt class="text-xs text-slate-500">{{ __('Dampak terhadap Stok Tersedia') }}</dt>
                <dd id="incoming-cancel-description-{{ $entry->id }}" class="mt-0.5 font-semibold text-rose-600">
                    {{ __('Pembatalan akan mengurangi stok tersedia sebesar :quantity :unit (:before -> :after :unit).', [
                        'quantity' => number_format($batchQty, 0, ',', '.'),
                        'unit' => $unitLabel,
                        'before' => number_format($currentStock, 0, ',', '.'),
                        'after' => number_format($projectedStock, 0, ',', '.'),
                    ]) }}
                </dd>
            </div>
        </dl>

        <form method="POST" action="{{ route('barang-masuk.destroy', $entry) }}" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault() } else { submitting = true; $dispatch('modal-busy', { name: 'barang-masuk-cancel-{{ $entry->id }}', busy: true }) }" class="mt-4 space-y-4">
            @csrf
            @method('DELETE')

            <div>
                <label for="cancel_reason_bm_{{ $entry->id }}" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    {{ __('Alasan Pembatalan') }} <span class="text-red-600" aria-hidden="true">*</span>
                </label>
                <textarea id="cancel_reason_bm_{{ $entry->id }}" name="cancel_reason" rows="3" required minlength="3" maxlength="500" placeholder="{{ __('Tuliskan alasan pembatalan transaksi barang masuk (minimal 3 karakter)...') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]">{{ old('cancel_reason') }}</textarea>
            </div>

            <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
                {{ __('Histori transaksi, data batch penerimaan, dan audit trail tetap tersimpan secara permanen setelah dibatalkan. Nilai dampak divalidasi ulang oleh sistem saat diproses.') }}
            </div>

            <div class="flex flex-wrap justify-end gap-2 pt-1">
                <button type="button" x-on:click="$dispatch('close')" x-bind:disabled="submitting" class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">{{ __('Kembali') }}</button>
                <button type="submit" :disabled="submitting" class="inline-flex h-10 items-center justify-center rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white transition hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-2 disabled:opacity-60">
                    <span x-text="submitting ? '{{ __('Memproses...') }}' : '{{ __('Batalkan Transaksi') }}'">{{ __('Batalkan Transaksi') }}</span>
                </button>
            </div>
        </form>
    </section>
</x-modal>
