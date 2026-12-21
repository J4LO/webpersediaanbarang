@php
    $unitLabel = $item->unit ?: 'unit';
@endphp

<x-modal name="barang-deactivate-{{ $item->id }}" maxWidth="confirm" focusable restore-focus>
    <section id="deactivate-barang-{{ $item->id }}" role="dialog" aria-modal="true" aria-labelledby="deactivate-barang-title-{{ $item->id }}" class="p-6">
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                    <x-lucide-power class="h-5 w-5" />
                </span>
                <div>
                    <h2 id="deactivate-barang-title-{{ $item->id }}" class="text-lg font-semibold text-slate-900">{{ __('Nonaktifkan Barang?') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Arsipkan barang yang stoknya sudah habis agar tidak dipilih di transaksi baru') }}</p>
                </div>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="{{ __('Tutup') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <dl class="mt-4 grid grid-cols-3 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
            <div>
                <dt class="text-xs text-slate-500">{{ __('ID Barang') }}</dt>
                <dd class="mt-0.5 font-semibold text-slate-900">{{ $item->id }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Nama Barang') }}</dt>
                <dd class="mt-0.5 font-medium text-slate-900">{{ $item->name }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Stok Tersedia') }}</dt>
                <dd class="mt-0.5 font-semibold text-slate-900">{{ number_format((int) $stock, 0, ',', '.') }} {{ $unitLabel }}</dd>
            </div>
        </dl>

        <form method="POST" action="{{ route('barang.deactivate', $item->id) }}" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault() } else { submitting = true; $dispatch('modal-busy', { name: 'barang-deactivate-{{ $item->id }}', busy: true }) }" class="mt-4 space-y-4">
            @csrf
            @method('PATCH')

            <div>
                <label for="deactivation_reason_{{ $item->id }}" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    {{ __('Alasan Penonaktifan') }} <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <textarea
                    id="deactivation_reason_{{ $item->id }}"
                    name="deactivation_reason"
                    rows="3"
                    required
                    minlength="3"
                    maxlength="500"
                    placeholder="{{ __('Contoh: Produk sudah dihentikan supplier / diganti model baru...') }}"
                    class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                ></textarea>
            </div>

            <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs leading-relaxed text-amber-900">
                <ul class="list-disc space-y-1 pl-4">
                    <li>{{ __('Barang nonaktif tidak dapat dipilih pada form transaksi Barang Masuk maupun Barang Keluar baru.') }}</li>
                    <li>{{ __('Seluruh histori transaksi FIFO, HPP, dan laporan terdahulu tetap tersimpan aman.') }}</li>
                    <li>{{ __('Barang dapat diaktifkan kembali kapan saja sesuai kebutuhan.') }}</li>
                </ul>
            </div>

            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    {{ __('Kembali') }}
                </button>
                <button type="submit" :disabled="submitting" class="inline-flex h-10 items-center justify-center rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white transition hover:bg-[#1f3329] disabled:opacity-60">
                    <span x-text="submitting ? '{{ __('Memproses...') }}' : '{{ __('Nonaktifkan') }}'">{{ __('Nonaktifkan') }}</span>
                </button>
            </div>
        </form>
    </section>
</x-modal>
