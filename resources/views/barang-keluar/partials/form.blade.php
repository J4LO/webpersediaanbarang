@php
    $isEdit = $entry->exists;
    $canChangeFifo = ! $isEdit || ($isLatestActive ?? false);
    $barangIdValue = old('barang_id', $entry->barang_id);
    $jumlahKeluarValue = max((int) old('jumlah_keluar', $entry->jumlah_keluar ?: 1), 1);
    $tanggalKeluarValue = old('tanggal_keluar', optional($entry->tanggal_keluar)->format('d-m-Y') ?: now()->format('d-m-Y'));
    $recipientNameValue = old('recipient_name', $entry->recipient_name);
    $keteranganValue = old('keterangan', $entry->keterangan);
    $editReasonValue = old('edit_reason', '');
    $previewUrl = $isEdit ? route('barang-keluar.preview-correction', $entry) : route('barang-keluar.preview');
@endphp

<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-barang-keluar-form data-fifo-preview-url="{{ $previewUrl }}">
    @if ($isEdit)
        @if ($canChangeFifo)
            <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-900">
                <p class="font-semibold">{{ __('Mekanisme Koreksi FIFO & Transaksi Pengganti:') }}</p>
                <p class="mt-1">
                    {{ __('Jika barang, jumlah keluar, atau tanggal keluar diubah, sistem akan membatalkan (reversal) transaksi asli :code, mengembalikan alokasi ke batch asal, lalu menerbitkan transaksi pengganti baru secara atomik. Perubahan hanya pada Penerima/Tujuan atau Keterangan tidak memengaruhi FIFO maupun menerbitkan transaksi baru. Nilai HPP dihitung otomatis sesuai aturan FIFO.', ['code' => $generatedCode]) }}
                </p>
            </div>
        @else
            <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-900">
                <p class="font-semibold">{{ __('Mode Edit Terbatas (Keterangan Nonfinansial):') }}</p>
                <p class="mt-1">
                    {{ __('Sudah terdapat transaksi barang keluar lebih baru pada barang ini sehingga barang, jumlah keluar, dan tanggal keluar tidak dapat diubah untuk menjaga konsistensi alokasi FIFO historis. Anda tetap dapat memperbarui informasi Penerima/Tujuan atau Keterangan dengan alasan perubahan.') }}
                </p>
            </div>
        @endif
    @endif

    <div class="grid min-w-0 grid-cols-1 gap-x-6 gap-y-7 md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang Keluar') }}</label>
            <input type="text" value="{{ $generatedCode }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm font-semibold text-slate-700 shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="posting-user" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Pengguna') }}</label>
            <input id="posting-user" type="text" value="{{ auth()->user()->name }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm" readonly />
        </div>

        <div>
            <label for="barang_id" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang') }}</label>
            @if ($canChangeFifo)
                <select id="barang_id" name="barang_id" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" required>
                    <option value="">{{ __('Pilih ID Barang') }}</option>
                    @foreach ($items as $item)
                        <option
                            value="{{ $item['id'] }}"
                            @selected((string) $barangIdValue === (string) $item['id'])
                        >
                            {{ $item['id'] }} - {{ $item['name'] }}@if (! ($item['is_active'] ?? true)) — {{ __('Nonaktif') }}@endif
                        </option>
                    @endforeach
                </select>
            @else
                <input type="hidden" name="barang_id" value="{{ $entry->barang_id }}" />
                <input id="barang_id" type="text" value="{{ $entry->barang_id }} - {{ $entry->barang?->name }}" class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm text-slate-600" disabled />
            @endif
            @error('barang_id')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="tanggal_keluar" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Tanggal Keluar') }}</label>
            @if ($canChangeFifo)
                <x-business-date name="tanggal_keluar" :value="$tanggalKeluarValue" />
            @else
                <input type="hidden" name="tanggal_keluar" value="{{ $entry->tanggal_keluar->format('Y-m-d') }}" />
                <input id="tanggal_keluar" type="text" value="{{ $entry->tanggal_keluar->format('d-m-Y') }}" class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm text-slate-600" disabled />
            @endif
            @error('tanggal_keluar')
                <p id="tanggal_keluar-error" class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="jumlah_keluar" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Jumlah Barang Keluar') }}</label>
            @if ($canChangeFifo)
                <input id="jumlah_keluar" type="number" min="1" name="jumlah_keluar" value="{{ $jumlahKeluarValue }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" required />
            @else
                <input type="hidden" name="jumlah_keluar" value="{{ $entry->jumlah_keluar }}" />
                <input id="jumlah_keluar" type="number" value="{{ $entry->jumlah_keluar }}" class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm text-slate-600" disabled />
            @endif
            @error('jumlah_keluar')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        @include('barang-keluar.partials.fifo-preview')

        <div class="md:col-span-2">
            <label for="recipient_name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Tujuan / Penerima (Opsional)') }}</label>
            <input id="recipient_name" type="text" name="recipient_name" maxlength="120" value="{{ $recipientNameValue }}" placeholder="{{ __('Contoh: Gudang Cabang Barat / Divisi Produksi') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" />
            @error('recipient_name')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="md:col-span-2">
            <label for="keterangan" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Keterangan (Opsional)') }}</label>
            <textarea id="keterangan" name="keterangan" rows="2" maxlength="1000" placeholder="{{ __('Catatan pengeluaran barang...') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]">{{ $keteranganValue }}</textarea>
            @error('keterangan')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        @if ($isEdit)
            <div class="md:col-span-2">
                <label for="edit_reason" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Alasan Koreksi / Edit') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                <textarea id="edit_reason" name="edit_reason" rows="2" required minlength="3" maxlength="500" placeholder="{{ __('Jelaskan alasan koreksi transaksi ini (minimal 3 karakter)...') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]">{{ $editReasonValue }}</textarea>
                @error('edit_reason')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <x-transaction-evidence-field
            inputId="bukti_keluar"
            inputName="bukti_keluar"
            :isEdit="$isEdit"
            :modalTitle="__('Bukti Barang Keluar')"
            :transactionCode="$generatedCode"
            :existingPath="$entry->bukti_keluar_path"
            :existingPreviewUrl="($isEdit && filled($entry->bukti_keluar_path)) ? route('barang-keluar.bukti', $entry) : null"
        />
    </div>
</div>

<div class="flex items-center justify-end gap-2">
    <a href="{{ route('barang-keluar.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        {{ __('Kembali') }}
    </a>
    <button type="submit" :disabled="saving" :aria-busy="saving" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329] disabled:opacity-60">
        <x-lucide-save class="h-4 w-4" />
        <span x-text="saving ? 'Menyimpan…' : @js($submitLabel)">{{ $submitLabel }}</span>
    </button>
</div>
