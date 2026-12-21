<x-modal name="supplier-activate-{{ $supplier->id }}" maxWidth="confirm" focusable restore-focus>
    <section
        id="activate-supplier-{{ $supplier->id }}"
        role="dialog"
        aria-modal="true"
        aria-labelledby="activate-supplier-title-{{ $supplier->id }}"
        class="p-6"
    >
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                    <x-lucide-circle-check class="h-5 w-5" />
                </span>
                <div>
                    <h2 id="activate-supplier-title-{{ $supplier->id }}" class="text-lg font-semibold text-slate-900">{{ __('Aktifkan Kembali Supplier?') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Kembalikan supplier ke status Aktif agar dapat dipilih di transaksi masuk') }}</p>
                </div>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="{{ __('Tutup') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <dl class="mt-4 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs text-slate-500">{{ __('ID Supplier') }}</dt>
                <dd class="mt-0.5 font-semibold text-slate-900">{{ $supplier->id }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Nama Supplier') }}</dt>
                <dd class="mt-0.5 break-words font-medium text-slate-900">{{ $supplier->name }}</dd>
            </div>
        </dl>

        <form
            method="POST"
            action="{{ route('suppliers.activate', $supplier->id) }}"
            x-data="{ submitting: false }"
            @submit="if (submitting) { $event.preventDefault() } else { submitting = true; $dispatch('modal-busy', { name: 'supplier-activate-{{ $supplier->id }}', busy: true }) }"
            class="mt-4 space-y-4"
        >
            @csrf
            @method('PATCH')

            <div>
                <label for="reactivation_reason_sup_{{ $supplier->id }}" class="mb-1.5 block text-sm font-semibold text-slate-700">
                    {{ __('Alasan Pengaktifan Kembali') }} <span class="text-rose-600" aria-hidden="true">*</span>
                </label>
                <textarea
                    id="reactivation_reason_sup_{{ $supplier->id }}"
                    name="reactivation_reason"
                    rows="3"
                    required
                    minlength="3"
                    maxlength="500"
                    placeholder="{{ __('Contoh: Kerja sama pengadaan dengan supplier dilanjutkan kembali...') }}"
                    class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                ></textarea>
            </div>

            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900">
                {{ __('Supplier yang diaktifkan kembali dapat langsung dipilih pada form transaksi Barang Masuk baru.') }}
            </div>

            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" x-on:click="$dispatch('close')" x-bind:disabled="submitting" class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">
                    {{ __('Kembali') }}
                </button>
                <button type="submit" :disabled="submitting" class="inline-flex h-10 items-center justify-center rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white transition hover:bg-[#1f3329] disabled:opacity-60">
                    <span x-text="submitting ? '{{ __('Memproses...') }}' : '{{ __('Aktifkan Kembali') }}'">{{ __('Aktifkan Kembali') }}</span>
                </button>
            </div>
        </form>
    </section>
</x-modal>
