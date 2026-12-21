@props([
    'inputId',
    'inputName',
    'isEdit' => false,
    'modalTitle',
    'transactionCode',
    'existingPath' => null,
    'existingPreviewUrl' => null,
])

@php
    $hasExisting = $isEdit && filled($existingPath) && filled($existingPreviewUrl);
    $existingFilename = $hasExisting ? basename(str_replace('\\', '/', (string) $existingPath)) : null;
    $uploadLabel = $isEdit
        ? ($inputName === 'bukti_masuk' ? __('Ganti Bukti Masuk (Opsional, Foto Maks. 2MB)') : __('Ganti Bukti Barang Keluar (Opsional, Foto Maks. 2MB)'))
        : ($inputName === 'bukti_masuk' ? __('Upload Bukti Masuk (Foto, Maks. 2MB)') : __('Upload Bukti Barang Keluar (Foto, Maks. 2MB)'));
@endphp

<div
    class="md:col-span-2"
    x-data="{
        fileError: '',
        newPreviewUrl: '',
        newFileName: '',
        newFileSize: '',
        thumbError: false,
        formatBytes(bytes) {
            if (!bytes) return '0 KB';
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1048576) return (bytes / 1024).toFixed(1).replace('.', ',') + ' KB';
            return (bytes / 1048576).toFixed(2).replace('.', ',') + ' MB';
        },
        handleFileChange(event) {
            this.revokeNewPreview();
            this.fileError = '';
            const file = event.target.files?.[0];
            if (!file) return;

            const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
            if (!allowed.includes(file.type)) {
                this.fileError = '{{ __('Format file harus JPG, JPEG, PNG, atau WEBP.') }}';
                event.target.value = '';
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                this.fileError = '{{ __('Ukuran file melebihi batas maksimal 2 MB.') }}';
                event.target.value = '';
                return;
            }

            this.newFileName = file.name;
            this.newFileSize = this.formatBytes(file.size);
            this.newPreviewUrl = URL.createObjectURL(file);
        },
        revokeNewPreview() {
            if (this.newPreviewUrl) {
                URL.revokeObjectURL(this.newPreviewUrl);
                this.newPreviewUrl = '';
            }
            this.newFileName = '';
            this.newFileSize = '';
        },
        clearNewFile() {
            if (this.$refs.fileInput) {
                this.$refs.fileInput.value = '';
            }
            this.fileError = '';
            this.revokeNewPreview();
        }
    }"
>
    <label for="{{ $inputId }}" class="mb-1.5 block text-sm font-semibold text-slate-700">
        {{ $uploadLabel }}
        @unless ($isEdit)
            <span class="text-red-600" aria-hidden="true">*</span><span class="sr-only"> (wajib diisi)</span>
        @endunless
    </label>

    <input
        id="{{ $inputId }}"
        x-ref="fileInput"
        x-on:change="handleFileChange($event)"
        type="file"
        name="{{ $inputName }}"@unless($isEdit) required aria-required="true"@endunless
        accept="image/png,image/jpeg,image/jpg,image/webp"
        class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-600 file:me-3 file:rounded-lg file:border-0 file:bg-[#e6ede8] file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-[#284034] hover:file:bg-[#d8e4dc]"
    />

    <p class="mt-1.5 text-xs text-slate-500">
        {{ $isEdit
            ? __('Format: JPG, JPEG, PNG, atau WEBP (maksimal 2 MB). Jika tidak memilih file baru, bukti lama tetap dipertahankan.')
            : __('Format: JPG, JPEG, PNG, WEBP. Maksimal ukuran 2 MB.') }}
    </p>

    <p x-show="fileError" x-cloak class="mt-1.5 text-xs font-medium text-rose-600" role="alert" x-text="fileError"></p>
    @error($inputName)
        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
    @enderror

    {{-- Preview file baru sebelum disimpan --}}
    <div x-show="newPreviewUrl" x-cloak class="mt-3 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-[#d0ddd4] bg-[#e6ede8]/60 p-3.5">
        <div class="flex min-w-0 flex-1 items-center gap-3.5">
            <img :src="newPreviewUrl" alt="{{ __('Preview file baru') }}" class="h-16 w-16 shrink-0 rounded-lg border border-[#d0ddd4] bg-white object-cover" />
            <div class="min-w-0 flex-1">
                <span class="inline-flex items-center rounded bg-[#284034] px-2 py-0.5 text-[11px] font-semibold text-white">{{ __('Preview File Baru') }}</span>
                <p class="mt-1 truncate text-sm font-medium text-slate-900" x-text="newFileName"></p>
                <p class="text-xs text-slate-600"><span x-text="newFileSize"></span> &middot; {{ __('Belum disimpan hingga Anda menekan Simpan Perubahan') }}</p>
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <button
                type="button"
                x-on:click="$dispatch('open-bukti-modal', { url: newPreviewUrl, title: @js($modalTitle . ' (' . __('File Baru') . ')'), code: @js($transactionCode), meta: newFileName + ' (' + newFileSize + ')', isLocal: true })"
                class="inline-flex items-center gap-1.5 rounded-xl border border-[#d0ddd4] bg-white px-3 py-2 text-xs font-semibold text-[#284034] transition hover:bg-slate-50"
            >
                <x-lucide-eye class="h-4 w-4" />
                <span>{{ __('Lihat Preview') }}</span>
            </button>
            <button
                type="button"
                x-on:click="clearNewFile()"
                class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50"
            >
                <x-lucide-x class="h-4 w-4" />
                <span>{{ __('Batalkan File Baru') }}</span>
            </button>
        </div>
    </div>

    {{-- Bukti transaksi existing saat mode Edit --}}
    @if ($isEdit)
        @if ($hasExisting)
            <div class="mt-3 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                <div class="flex min-w-0 flex-1 items-center gap-3.5">
                    <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white">
                        <img
                            x-show="!thumbError"
                            src="{{ $existingPreviewUrl }}"
                            alt="{{ $modalTitle }}"
                            class="h-full w-full object-cover"
                            x-on:error="thumbError = true"
                        />
                        <div x-show="thumbError" x-cloak class="flex h-full w-full items-center justify-center bg-rose-50 text-rose-500">
                            <x-lucide-image class="h-6 w-6" />
                        </div>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Bukti Transaksi Saat Ini') }}</p>
                        <p class="mt-0.5 truncate text-sm font-medium text-slate-900" title="{{ $existingFilename }}">{{ $existingFilename }}</p>
                        <p x-show="!thumbError" class="mt-0.5 text-xs text-slate-500">{{ __('Bukti lama tetap digunakan apabila Anda tidak mengunggah file baru.') }}</p>
                        <p x-show="thumbError" x-cloak class="mt-0.5 text-xs font-medium text-rose-600">{{ __('File bukti transaksi tidak ditemukan.') }}</p>
                    </div>
                </div>
                <button
                    type="button"
                    x-on:click="$dispatch('open-bukti-modal', { url: @js($existingPreviewUrl), title: @js($modalTitle), code: @js($transactionCode), meta: @js($existingFilename) })"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-[#d0ddd4] bg-[#e6ede8] px-3.5 py-2 text-xs font-semibold text-[#284034] transition hover:bg-[#d8e4dc] focus:outline-none focus:ring-2 focus:ring-[#508064]"
                >
                    <x-lucide-eye class="h-4 w-4" />
                    <span>{{ __('Lihat Bukti') }}</span>
                </button>
            </div>
        @else
            <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
                {{ __('Belum ada bukti transaksi.') }}
            </div>
        @endif
    @endif
</div>
