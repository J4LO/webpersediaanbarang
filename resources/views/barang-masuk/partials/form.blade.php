@php
    $isEdit = $entry->exists;
    $barangIdValue = old('barang_id', $entry->barang_id);
    $supplierIdValue = old('supplier_id', $entry->supplier_id);
    $jumlahBarangValue = max((int) old('jumlah_barang', $entry->jumlah_barang ?: 1), 1);
    $tanggalMasukValue = old('tanggal_masuk', optional($entry->tanggal_masuk)->format('d-m-Y') ?: now()->format('d-m-Y'));
    $hppValue = old('hpp', $entry->hpp);
    $keteranganValue = old('keterangan', $entry->keterangan);
    $editReasonValue = old('edit_reason', '');
    $itemStocksMap = $itemStocks ?? [];
@endphp

<div
    class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
    data-barang-masuk-form
    @if ($isEdit)
        data-edit-mode="1"
        data-old-barang-id="{{ $entry->barang_id }}"
        data-old-qty="{{ (int) $entry->jumlah_barang }}"
        data-old-total-cents="{{ \App\Services\InventoryMoney::cents((string) $entry->total_harga) }}"
        data-item-stocks='@json($itemStocksMap)'
    @endif
>
    @if ($isEdit)
        <div class="mb-6 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-xs leading-relaxed text-sky-900">
            <span class="font-semibold">{{ __('Aturan Edit Batch Belum Dialokasikan:') }}</span>
            {{ __('Perubahan akan memperbarui saldo batch, stok tersedia, nilai persediaan, dan HPP rata-rata secara otomatis serta dicatat pada audit trail. Perubahan tanggal masuk yang mendahului transaksi barang keluar aktif tidak diizinkan.') }}
        </div>
    @endif

    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang Masuk') }}</label>
            <input type="text" value="{{ $generatedCode }}" class="block w-full rounded-xl border-slate-300 bg-slate-50 text-sm font-semibold text-slate-700 shadow-sm focus:border-slate-300 focus:ring-0" readonly />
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
                        data-unit="{{ $item['unit'] ?? 'unit' }}"
                        @selected((string) $barangIdValue === (string) $item['id'])
                    >
                        {{ $item['name'] }} ({{ $item['id'] }})@if (! ($item['is_active'] ?? true)) — {{ __('Nonaktif') }}@endif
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
                        {{ $supplier['id'] }} - {{ $supplier['name'] }}@if (! ($supplier['is_active'] ?? true)) — {{ __('Nonaktif') }}@endif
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

        @if ($isEdit)
            <div class="md:col-span-2 rounded-xl border border-[#d0ddd4] bg-[#e6ede8] p-4" data-edit-impact-panel>
                <h2 class="text-sm font-semibold text-[#284034]">{{ __('Simulasi Dampak Perubahan terhadap Stok & Nilai Persediaan') }}</h2>
                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <dt class="text-xs text-slate-600">{{ __('Perubahan Jumlah Batch') }}</dt>
                        <dd class="mt-1 font-semibold text-slate-900" data-impact-qty>0 unit</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">{{ __('Proyeksi Stok Barang Terpilih') }}</dt>
                        <dd class="mt-1 font-semibold text-slate-900" data-impact-stock>-</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">{{ __('Perubahan Nilai Persediaan') }}</dt>
                        <dd class="mt-1 font-semibold text-slate-900" data-impact-value>Rp0</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">{{ __('Proyeksi Nilai Barang Terpilih') }}</dt>
                        <dd class="mt-1 font-semibold text-slate-900" data-impact-projected-value>-</dd>
                    </div>
                </dl>
            </div>
        @endif

        <div class="md:col-span-2">
            <label for="keterangan" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Keterangan (Opsional)') }}</label>
            <textarea id="keterangan" name="keterangan" rows="2" maxlength="1000" placeholder="{{ __('Catatan penerimaan barang dari supplier...') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]">{{ $keteranganValue }}</textarea>
            @error('keterangan')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        @if ($isEdit)
            <div class="md:col-span-2">
                <label for="edit_reason" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Alasan Perubahan') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                <textarea id="edit_reason" name="edit_reason" rows="2" required minlength="3" maxlength="500" placeholder="{{ __('Jelaskan alasan perubahan data transaksi ini (minimal 3 karakter)...') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]">{{ $editReasonValue }}</textarea>
                @error('edit_reason')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <x-transaction-evidence-field
            inputId="bukti_masuk"
            inputName="bukti_masuk"
            :isEdit="$isEdit"
            :modalTitle="__('Bukti Barang Masuk')"
            :transactionCode="$generatedCode"
            :existingPath="$entry->bukti_masuk_path"
            :existingPreviewUrl="($isEdit && filled($entry->bukti_masuk_path)) ? route('barang-masuk.bukti', $entry) : null"
        />
    </div>
</div>

<div class="flex items-center justify-end gap-2">
    <a href="{{ route('barang-masuk.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        {{ __('Kembali') }}
    </a>
    <button type="submit" :disabled="saving" :aria-busy="saving" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329] disabled:opacity-60">
        <x-lucide-save class="h-4 w-4" />
        <span x-text="saving ? 'Menyimpan…' : @js($submitLabel)">{{ $submitLabel }}</span>
    </button>
</div>

<script>
    (() => {
        const formScope = document.querySelector('[data-barang-masuk-form]');
        if (!formScope) {
            return;
        }

        const barangSelect = formScope.querySelector('#barang_id');
        const costInput = formScope.querySelector('#hpp');
        const jumlahInput = formScope.querySelector('#jumlah_barang');
        const hargaBeliInput = formScope.querySelector('#harga_beli');
        const totalHargaInput = formScope.querySelector('#total_harga');

        if (!costInput || !jumlahInput || !hargaBeliInput || !totalHargaInput) {
            return;
        }

        const formatRupiah = (cents) => {
            const neg = cents < 0n;
            const abs = neg ? -cents : cents;
            const whole = (abs / 100n).toLocaleString('id-ID');
            const fraction = abs % 100n;
            return (neg ? '-' : '') + 'Rp' + whole + (fraction ? ',' + fraction.toString().padStart(2, '0') : '');
        };

        const isEdit = formScope.dataset.editMode === '1';
        const oldBarangId = formScope.dataset.oldBarangId || '';
        const oldQty = BigInt(formScope.dataset.oldQty || '0');
        const oldTotalCents = BigInt(formScope.dataset.oldTotalCents || '0');
        let itemStocks = {};
        if (isEdit && formScope.dataset.itemStocks) {
            try { itemStocks = JSON.parse(formScope.dataset.itemStocks); } catch (_) {}
        }

        const recalculate = () => {
            const match = /^(\d{1,13})(?:\.(\d{1,2}))?$/.exec(costInput.value);
            const cents = match ? BigInt(match[1]) * 100n + BigInt((match[2] || '').padEnd(2, '0')) : 0n;
            const quantity = /^\d{1,10}$/.test(jumlahInput.value) ? BigInt(jumlahInput.value) : 0n;
            const newTotalCents = cents * quantity;

            hargaBeliInput.value = formatRupiah(cents);
            totalHargaInput.value = formatRupiah(newTotalCents);

            if (isEdit && barangSelect) {
                const selectedBarangId = barangSelect.value || oldBarangId;
                const snap = itemStocks[selectedBarangId] || { stock: 0, value_cents: 0 };
                const currentStock = BigInt(snap.stock || 0);
                const currentValueCents = BigInt(snap.value_cents || 0);
                const sameItem = selectedBarangId === oldBarangId;

                const qtyDelta = quantity - oldQty;
                const valDeltaCents = newTotalCents - oldTotalCents;
                const projectedStock = sameItem ? (currentStock - oldQty + quantity) : (currentStock + quantity);
                const projectedValCents = sameItem ? (currentValueCents - oldTotalCents + newTotalCents) : (currentValueCents + newTotalCents);

                const impactQtyEl = formScope.querySelector('[data-impact-qty]');
                const impactStockEl = formScope.querySelector('[data-impact-stock]');
                const impactValEl = formScope.querySelector('[data-impact-value]');
                const impactProjValEl = formScope.querySelector('[data-impact-projected-value]');

                if (impactQtyEl) {
                    const sign = qtyDelta > 0n ? '+' : '';
                    impactQtyEl.textContent = sign + qtyDelta.toString() + ' unit' + (sameItem ? '' : ' (pindah barang)');
                }
                if (impactStockEl) {
                    impactStockEl.textContent = currentStock.toString() + ' -> ' + projectedStock.toString() + ' unit';
                }
                if (impactValEl) {
                    const valPrefix = valDeltaCents > 0n ? '+' : '';
                    impactValEl.textContent = valPrefix + formatRupiah(valDeltaCents);
                }
                if (impactProjValEl) {
                    impactProjValEl.textContent = formatRupiah(projectedValCents);
                }
            }
        };

        jumlahInput.addEventListener('input', recalculate);
        costInput.addEventListener('input', recalculate);
        if (barangSelect) {
            barangSelect.addEventListener('change', recalculate);
        }
        recalculate();
    })();
</script>
