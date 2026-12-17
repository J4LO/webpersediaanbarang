@php
    $barangIdValue = old('barang_id', $entry->barang_id);
    $supplierIdValue = old('supplier_id', $entry->supplier_id);
    $jumlahBarangValue = max((int) old('jumlah_barang', $entry->jumlah_barang ?: 1), 1);
    $tanggalMasukValue = old('tanggal_masuk', optional($entry->tanggal_masuk)->format('d-m-Y') ?: now()->format('d-m-Y'));
    $hppValue = old('hpp', $entry->hpp);

@endphp

<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-barang-masuk-form>
    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang Masuk') }}</label>
            <input type="text" value="{{ $generatedCode }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="posting-user" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Pengguna') }}</label>
            <input id="posting-user" type="text" value="{{ auth()->user()->name }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm" readonly />
        </div>

        <div>
            <label for="barang_id" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Barang') }}</label>
            <select id="barang_id" name="barang_id" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" required>
                <option value="">{{ __('Pilih Nama Barang') }}</option>
                @foreach ($items as $item)
                    <option
                        value="{{ $item['id'] }}"
                        @selected((string) $barangIdValue === (string) $item['id'])
                    >
                        {{ $item['name'] }} ({{ $item['id'] }})
                    </option>
                @endforeach
            </select>
            @error('barang_id')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="supplier_id" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Supplier') }}</label>
            <select id="supplier_id" name="supplier_id" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" required>
                <option value="">{{ __('Pilih ID Supplier') }}</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier['id'] }}" @selected((string) $supplierIdValue === (string) $supplier['id'])>
                        {{ $supplier['id'] }} - {{ $supplier['name'] }}
                    </option>
                @endforeach
            </select>
            @error('supplier_id')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="tanggal_masuk" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Tanggal Masuk') }}</label>
            <x-business-date name="tanggal_masuk" :value="$tanggalMasukValue" />
            @error('tanggal_masuk')
                <p id="tanggal_masuk-error" class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="jumlah_barang" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Jumlah Barang') }}</label>
            <input id="jumlah_barang" type="number" min="1" name="jumlah_barang" value="{{ $jumlahBarangValue }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" required />
            @error('jumlah_barang')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="harga_beli" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Harga Beli (Otomatis)') }}</label>
            <input id="harga_beli" type="text" value="Rp0" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="total_harga" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Total Harga Beli (Otomatis)') }}</label>
            <input id="total_harga" type="text" value="Rp0" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="hpp" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Harga Perolehan per Unit (FIFO)') }}</label>
            <input id="hpp" type="number" min="0" step="0.01" name="hpp" value="{{ $hppValue }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" placeholder="{{ __('Contoh: 450000') }}" required />
            @error('hpp')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="md:col-span-2">
            <label for="bukti_masuk" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Upload Bukti Masuk (Foto, Maks. 2MB)') }} <span class="text-red-600" aria-hidden="true">*</span><span class="sr-only"> (wajib diisi)</span></label>
            <input id="bukti_masuk" type="file" name="bukti_masuk" required aria-required="true" accept="image/png,image/jpeg,image/jpg,image/webp" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-600 file:me-3 file:rounded-lg file:border-0 file:bg-[#e6ede8] file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-[#284034] hover:file:bg-[#d8e4dc]" />
            <p class="mt-1 text-xs text-slate-500">{{ __('Format: JPG, JPEG, PNG, WEBP. Maksimal ukuran 2MB.') }}</p>
            @error('bukti_masuk')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror

            @if ($entry->exists && filled($entry->bukti_masuk_path))
            <div class="mt-3 flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
                <img src="{{ asset('storage/' . $entry->bukti_masuk_path) }}" alt="{{ __('Bukti masuk') }}" class="h-16 w-16 rounded-lg object-cover" />
                <a href="{{ asset('storage/' . $entry->bukti_masuk_path) }}" target="_blank" rel="noopener noreferrer" class="text-sm font-medium text-[#284034] hover:text-[#508064]">
                    {{ __('Lihat bukti saat ini') }}
                </a>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="flex items-center justify-end gap-2">
    <a href="{{ route('barang-masuk.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        {{ __('Batal') }}
    </a>
    <button type="submit" :disabled="saving" :aria-busy="saving" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
        <x-lucide-save class="h-4 w-4" />
        <span x-text="saving ? 'Menyimpanâ€¦' : @js($submitLabel)">{{ $submitLabel }}</span>
    </button>
</div>

<script>
    (() => {
        const formScope = document.querySelector('[data-barang-masuk-form]');
        if (!formScope) {
            return;
        }

        const costInput = formScope.querySelector('#hpp');
        const jumlahInput = formScope.querySelector('#jumlah_barang');
        const hargaBeliInput = formScope.querySelector('#harga_beli');
        const totalHargaInput = formScope.querySelector('#total_harga');

        if (!costInput || !jumlahInput || !hargaBeliInput || !totalHargaInput) {
            return;
        }

        const formatRupiah = (cents) => {
            const whole = (cents / 100n).toLocaleString('id-ID');
            const fraction = cents % 100n;
            return 'Rp' + whole + (fraction ? ',' + fraction.toString().padStart(2, '0') : '');
        };

        const recalculate = () => {
            const match = /^(\d{1,13})(?:\.(\d{1,2}))?$/.exec(costInput.value);
            const cents = match ? BigInt(match[1]) * 100n + BigInt((match[2] || '').padEnd(2, '0')) : 0n;
            const quantity = /^\d{1,10}$/.test(jumlahInput.value) ? BigInt(jumlahInput.value) : 0n;
            hargaBeliInput.value = formatRupiah(cents);
            totalHargaInput.value = formatRupiah(cents * quantity);
        };

        jumlahInput.addEventListener('input', recalculate);
        costInput.addEventListener('input', recalculate);
        recalculate();
    })();
</script>
