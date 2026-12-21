<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Edit Data Barang') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Perbarui informasi master barang yang dipilih.') }}</p>
                </div>
            </x-page-header>

            <a href="{{ route('barang.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <x-flash-messages />

            <form
                method="POST"
                action="{{ route('barang.update', $item->id) }}"
                x-data="{ submitting: false }"
                @submit="if (submitting) { $event.preventDefault() } else { submitting = true }"
                class="space-y-5"
            >
                @csrf
                @method('PATCH')

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    @if ($hasTransactions)
                        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-900">
                            <span class="font-semibold">{{ __('Proteksi Integritas Riwayat Transaksi:') }}</span>
                            {{ __('Barang ini sudah memiliki histori transaksi FIFO sehingga ID Barang dan Satuan terkunci untuk menjaga konsistensi histori kuantitas dan HPP.') }}
                        </div>
                    @endif

                    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
                        <div>
                            <label for="barang_id_preview" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang') }}</label>
                            <input
                                id="barang_id_preview"
                                type="text"
                                value="{{ $item->id }}"
                                class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm font-semibold text-slate-700 shadow-sm"
                                readonly
                                disabled
                            />
                            <p class="mt-1 text-xs text-slate-500">{{ __('ID Barang bersifat tetap untuk menjaga konsistensi referensi transaksi.') }}</p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Status Barang') }}</label>
                            <div class="flex min-h-[42px] flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5">
                                <x-transaction-status-badge :status="$item->statusLabel()" />
                                <span class="text-xs text-slate-500">{{ __('Ubah status melalui menu titik tiga pada tabel Data Barang.') }}</span>
                            </div>
                        </div>

                        <div>
                            <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Barang') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="name"
                                type="text"
                                name="name"
                                value="{{ old('name', $item->name) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('name')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="category" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Kategori Barang') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="category"
                                type="text"
                                name="category"
                                value="{{ old('category', $item->category) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('category')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="unit" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Satuan') }} <span class="text-rose-600">*</span></label>
                            @if ($hasTransactions)
                                <input type="hidden" name="unit" value="{{ $item->unit }}" />
                                <input
                                    id="unit"
                                    type="text"
                                    value="{{ $item->unit }}"
                                    class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm text-slate-600 shadow-sm"
                                    readonly
                                    disabled
                                />
                                <p class="mt-1 text-xs text-amber-700">{{ __('Satuan terkunci karena barang sudah memiliki riwayat transaksi FIFO.') }}</p>
                            @else
                                <input
                                    id="unit"
                                    type="text"
                                    name="unit"
                                    value="{{ old('unit', $item->unit) }}"
                                    class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                    required
                                />
                            @endif
                            @error('unit')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="minimum_stock" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Stok Minimum') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="minimum_stock"
                                name="minimum_stock"
                                type="number"
                                min="0"
                                max="4294967295"
                                step="1"
                                value="{{ old('minimum_stock', $item->minimum_stock) }}"
                                aria-describedby="minimum-stock-help"
                                required
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                            />
                            <p id="minimum-stock-help" class="mt-1 text-xs text-slate-500">{{ __('Perubahan stok minimum langsung mengevaluasi ulang status peringatan stok barang aktif.') }}</p>
                            @error('minimum_stock')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="price" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Harga Referensi') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="price"
                                type="number"
                                min="0"
                                step="0.01"
                                name="price"
                                value="{{ old('price', $item->price) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            <p class="mt-1 text-xs text-slate-500">{{ __('Perubahan harga referensi tidak mengubah harga perolehan batch sebelumnya, HPP transaksi keluar, atau nilai persediaan historis.') }}</p>
                            @error('price')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="edit_reason" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Catatan Perubahan (Opsional)') }}</label>
                            <input
                                id="edit_reason"
                                type="text"
                                name="edit_reason"
                                value="{{ old('edit_reason') }}"
                                placeholder="{{ __('Tuliskan keterangan perubahan untuk catatan audit trail...') }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                            />
                            <p class="mt-1 text-xs text-slate-500">{{ __('Dicatat ke audit trail master barang apabila diisi.') }}</p>
                            @error('edit_reason')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <a href="{{ route('barang.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                        {{ __('Batal') }}
                    </a>
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329] disabled:opacity-60"
                    >
                        <x-lucide-save class="h-4 w-4" />
                        <span x-text="submitting ? '{{ __('Menyimpan...') }}' : '{{ __('Update Barang') }}'">{{ __('Update Barang') }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
