@php
    $barangIdValue = old('barang_id', $entry->barang_id);
    $jumlahKeluarValue = max((int) old('jumlah_keluar', $entry->jumlah_keluar ?: 1), 1);
    $tanggalKeluarValue = old('tanggal_keluar', optional($entry->tanggal_keluar)->format('d-m-Y') ?: now()->format('d-m-Y'));

@endphp

<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-barang-keluar-form>
    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang Keluar') }}</label>
            <input type="text" value="{{ $generatedCode }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="posting-user" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Pengguna') }}</label>
            <input id="posting-user" type="text" value="{{ auth()->user()->name }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm" readonly />
        </div>

        <div>
            <label for="barang_id" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang') }}</label>
            <select id="barang_id" name="barang_id" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" required>
                <option value="">{{ __('Pilih ID Barang') }}</option>
                @foreach ($items as $item)
                    <option
                        value="{{ $item['id'] }}"
                        @selected((string) $barangIdValue === (string) $item['id'])
                    >
                        {{ $item['id'] }} - {{ $item['name'] }}
                    </option>
                @endforeach
            </select>
            @error('barang_id')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="hpp_display" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Harga Pokok Penjualan HPP (Otomatis)') }}</label>
            <input id="hpp_display" type="text" value="{{ __('Dihitung dari alokasi FIFO saat disimpan') }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="total_hpp_display" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Total Harga Pokok Penjualan HPP (Otomatis)') }}</label>
            <input id="total_hpp_display" type="text" value="{{ __('Dihitung dari alokasi FIFO saat disimpan') }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="tanggal_keluar" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Tanggal Keluar') }}</label>
            <x-business-date name="tanggal_keluar" :value="$tanggalKeluarValue" />
            @error('tanggal_keluar')
                <p id="tanggal_keluar-error" class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="jumlah_keluar" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Jumlah Barang Keluar') }}</label>
            <input id="jumlah_keluar" type="number" min="1" name="jumlah_keluar" value="{{ $jumlahKeluarValue }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" required />
            @error('jumlah_keluar')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="md:col-span-2">
            <label for="bukti_keluar" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Upload Bukti Barang Keluar (Foto, Maks. 2MB)') }}</label>
            <input id="bukti_keluar" type="file" name="bukti_keluar" accept="image/png,image/jpeg,image/jpg,image/webp" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-600 file:me-3 file:rounded-lg file:border-0 file:bg-[#e6ede8] file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-[#284034] hover:file:bg-[#d8e4dc]" />
            <p class="mt-1 text-xs text-slate-500">{{ __('Format: JPG, JPEG, PNG, WEBP. Maksimal ukuran 2MB.') }}</p>
            @error('bukti_keluar')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror

            @if ($entry->exists && filled($entry->bukti_keluar_path))
            <div class="mt-3 flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
                <img src="{{ asset('storage/' . $entry->bukti_keluar_path) }}" alt="{{ __('Bukti keluar') }}" class="h-16 w-16 rounded-lg object-cover" />
                <a href="{{ asset('storage/' . $entry->bukti_keluar_path) }}" target="_blank" rel="noopener noreferrer" class="text-sm font-medium text-[#284034] hover:text-[#508064]">
                    {{ __('Lihat bukti saat ini') }}
                </a>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="flex items-center justify-end gap-2">
    <a href="{{ route('barang-keluar.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        {{ __('Batal') }}
    </a>
    <button type="submit" :disabled="saving" :aria-busy="saving" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
        <x-lucide-save class="h-4 w-4" />
        <span x-text="saving ? 'Menyimpan…' : @js($submitLabel)">{{ $submitLabel }}</span>
    </button>
</div>
