@php
    $barangIdValue = old('barang_id', $entry->barang_id);
    $penggunaIdValue = old('pengguna_id', $entry->pengguna_id);
    $supplierIdValue = old('supplier_id', $entry->supplier_id);
    $jumlahBarangValue = max((int) old('jumlah_barang', $entry->jumlah_barang ?: 1), 1);
    $tanggalMasukValue = old('tanggal_masuk', optional($entry->tanggal_masuk)->format('Y-m-d') ?: now()->format('Y-m-d'));
    $hppValue = old('hpp', $entry->hpp);

    $selectedItem = collect($items)->firstWhere('id', $barangIdValue);
    $initialHargaBeli = (float) data_get($selectedItem, 'purchase_price', $entry->harga_beli ?? 0);
    $initialTotalHarga = $initialHargaBeli * $jumlahBarangValue;
@endphp

<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-barang-masuk-form>
    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang Masuk') }}</label>
            <input type="text" value="{{ $generatedCode }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="pengguna_id" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Pengguna') }}</label>
            <select id="pengguna_id" name="pengguna_id" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" required>
                <option value="">{{ __('Pilih Pengguna') }}</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected((string) $penggunaIdValue === (string) $user->id)>
                        {{ 'P' . str_pad((string) $user->id, 2, '0', STR_PAD_LEFT) }} - {{ $user->name }}
                    </option>
                @endforeach
            </select>
            @error('pengguna_id')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="barang_id" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Barang') }}</label>
            <select id="barang_id" name="barang_id" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" required>
                <option value="">{{ __('Pilih Nama Barang') }}</option>
                @foreach ($items as $item)
                    <option
                        value="{{ $item['id'] }}"
                        data-purchase-price="{{ $item['purchase_price'] }}"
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
            <select id="supplier_id" name="supplier_id" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" required>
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
            <input id="tanggal_masuk" type="date" name="tanggal_masuk" value="{{ $tanggalMasukValue }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" required />
            @error('tanggal_masuk')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="jumlah_barang" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Jumlah Barang') }}</label>
            <input id="jumlah_barang" type="number" min="1" name="jumlah_barang" value="{{ $jumlahBarangValue }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" required />
            @error('jumlah_barang')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="harga_beli" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Harga Beli (Otomatis)') }}</label>
            <input id="harga_beli" type="text" value="{{ 'Rp ' . number_format($initialHargaBeli, 0, ',', '.') }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="total_harga" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Total Harga Beli (Otomatis)') }}</label>
            <input id="total_harga" type="text" value="{{ 'Rp ' . number_format($initialTotalHarga, 0, ',', '.') }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-slate-300 focus:ring-0" readonly />
        </div>

        <div>
            <label for="hpp" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('HPP (Harga Pokok Penjualan)') }}</label>
            <input id="hpp" type="number" min="0" step="0.01" name="hpp" value="{{ $hppValue }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" placeholder="{{ __('Contoh: 450000') }}" required />
            @error('hpp')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="md:col-span-2">
            <label for="bukti_masuk" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Upload Bukti Masuk (Foto, Maks. 2MB)') }}</label>
            <input id="bukti_masuk" type="file" name="bukti_masuk" accept="image/png,image/jpeg,image/jpg,image/webp" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-600 file:me-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100" />
            <p class="mt-1 text-xs text-slate-500">{{ __('Format: JPG, JPEG, PNG, WEBP. Maksimal ukuran 2MB.') }}</p>
            @error('bukti_masuk')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror

            @if ($entry->exists && filled($entry->bukti_masuk_path))
            <div class="mt-3 flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
                <img src="{{ asset('storage/' . $entry->bukti_masuk_path) }}" alt="{{ __('Bukti masuk') }}" class="h-16 w-16 rounded-lg object-cover" />
                <a href="{{ asset('storage/' . $entry->bukti_masuk_path) }}" target="_blank" rel="noopener noreferrer" class="text-sm font-medium text-indigo-600 hover:text-indigo-500">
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
    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#5f12f2] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
        <x-lucide-save class="h-4 w-4" />
        <span>{{ $submitLabel }}</span>
    </button>
</div>

<script>
    (() => {
        const formScope = document.querySelector('[data-barang-masuk-form]');
        if (!formScope) {
            return;
        }

        const barangSelect = formScope.querySelector('#barang_id');
        const jumlahInput = formScope.querySelector('#jumlah_barang');
        const hargaBeliInput = formScope.querySelector('#harga_beli');
        const totalHargaInput = formScope.querySelector('#total_harga');

        if (!barangSelect || !jumlahInput || !hargaBeliInput || !totalHargaInput) {
            return;
        }

        const formatRupiah = (value) => {
            const amount = Number.isFinite(value) ? Math.max(value, 0) : 0;
            return `Rp ${new Intl.NumberFormat('id-ID').format(amount)}`;
        };

        const recalculate = () => {
            const selectedBarangOption = barangSelect.options[barangSelect.selectedIndex];
            const hargaBeli = Number(selectedBarangOption?.dataset?.purchasePrice || 0);
            const jumlahBarang = Number(jumlahInput.value || 0);
            const totalHarga = hargaBeli * jumlahBarang;

            hargaBeliInput.value = formatRupiah(hargaBeli);
            totalHargaInput.value = formatRupiah(totalHarga);
        };

        barangSelect.addEventListener('change', recalculate);
        jumlahInput.addEventListener('input', recalculate);

        recalculate();
    })();
</script>
