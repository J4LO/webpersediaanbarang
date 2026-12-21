<x-modal name="barang-masuk-detail-{{ $entry->id }}" maxWidth="2xl" focusable restore-focus>
    <section id="detail-barang-masuk-{{ $entry->id }}" role="dialog" aria-modal="true" aria-labelledby="incoming-title-{{ $entry->id }}" class="max-h-[85vh] overflow-y-auto p-6">
        <header class="flex items-start justify-between gap-4">
            <div>
                <h2 id="incoming-title-{{ $entry->id }}" class="text-xl font-semibold text-slate-900">{{ __('Detail Barang Masuk') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $entry->displayCode() }}</p>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]" aria-label="{{ __('Tutup detail transaksi') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </header>

        <dl class="mt-6 grid grid-cols-1 gap-5 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">{{ __('ID Transaksi') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $entry->displayCode() }}</dd></div>
            <div>
                <dt class="text-slate-500">{{ __('Status Transaksi') }}</dt>
                <dd class="mt-1">
                    <x-transaction-status-badge :status="$entry->statusLabel()" />
                </dd>
            </div>
            <div><dt class="text-slate-500">{{ __('ID Barang') }}</dt><dd class="mt-1 text-slate-900">{{ $entry->barang_id }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Nama Barang') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->barang?->name ?? '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Satuan') }}</dt><dd class="mt-1 text-slate-900">{{ $entry->barang?->unit ?: '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Pengguna') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->pengguna?->name ?? '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Supplier') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->supplier?->name ?? $entry->supplier_name ?? '-' }} <span class="text-xs text-slate-500">({{ $entry->supplier_id }})</span></dd></div>
            <div><dt class="text-slate-500">{{ __('Tanggal Masuk') }}</dt><dd class="mt-1 text-slate-900">{{ \App\Support\InventoryDisplay::date($entry->tanggal_masuk) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Jumlah Barang Masuk') }}</dt><dd class="mt-1 text-slate-900">{{ number_format((int) $entry->jumlah_barang, 0, ',', '.') }} {{ $entry->barang?->unit ?: 'unit' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Harga Perolehan per Unit') }}</dt><dd class="mt-1 text-slate-900">{{ $formatRupiah($entry->harga_beli) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Total Nilai Transaksi') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $formatRupiah($entry->total_harga) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Stok Batch Terpakai') }}</dt><dd class="mt-1 text-slate-900">{{ $entry->remaining_quantity === null ? __('Belum direkonsiliasi') : number_format((int) $entry->used_quantity, 0, ',', '.') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Sisa Stok Batch FIFO') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $entry->remaining_quantity === null ? __('Belum direkonsiliasi') : number_format($entry->remaining_quantity, 0, ',', '.') }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('Keterangan') }}</dt><dd class="mt-1 break-words text-slate-900">{{ filled($entry->keterangan) ? $entry->keterangan : '-' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('Kode Referensi') }}</dt><dd class="mt-1 break-all text-slate-900">{{ $entry->kode_barang_masuk }}</dd></div>
            <div class="sm:col-span-2">
                <dt class="text-slate-500">{{ __('Bukti Transaksi') }}</dt>
                <dd class="mt-1">
                    @if (filled($entry->bukti_masuk_path))
                        <button type="button" x-on:click="$dispatch('open-bukti-modal', { url: @js(route('barang-masuk.bukti', $entry)), title: @js(__('Bukti Barang Masuk')), code: @js($entry->displayCode()), meta: @js(basename($entry->bukti_masuk_path)) })" class="inline-flex items-center gap-2 rounded-lg border border-[#d0ddd4] bg-[#e6ede8] px-3 py-1.5 text-xs font-semibold text-[#284034] hover:bg-[#d8e4dc]">
                            <x-lucide-eye class="h-4 w-4" />
                            <span>{{ __('Lihat Bukti') }}</span>
                        </button>
                    @else
                        <span class="text-slate-500">{{ __('Belum ada bukti transaksi.') }}</span>
                    @endif
                </dd>
            </div>
        </dl>

        @if ($entry->reversed_at)
            <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm">
                <h3 class="font-semibold text-rose-800">{{ __('Informasi Pembatalan') }}</h3>
                <dl class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div><dt class="text-xs text-rose-700">{{ __('Dibatalkan Oleh') }}</dt><dd class="font-medium text-rose-900">{{ $entry->reversedByUser?->name ?? '-' }}</dd></div>
                    <div><dt class="text-xs text-rose-700">{{ __('Waktu Pembatalan') }}</dt><dd class="font-medium text-rose-900">{{ $entry->reversed_at->timezone(config('app.timezone'))->format('d-m-Y H:i') }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-rose-700">{{ __('Alasan Pembatalan') }}</dt><dd class="font-medium text-rose-900">{{ filled($entry->cancel_reason) ? $entry->cancel_reason : '-' }}</dd></div>
                </dl>
            </div>
        @endif

        @if ($canUpdateBarangMasuk && ! $entry->reversed_at && $entry->alokasis_exists)
            <div x-data="{ openNoteForm: false }" class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-xs text-slate-600">{{ __('Batch ini pernah dialokasikan FIFO sehingga data stok/biaya terkunci. Hanya keterangan nonfinansial yang dapat diperbarui.') }}</p>
                    <button type="button" @click="openNoteForm = !openNoteForm" class="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-[#284034] hover:bg-slate-100">
                        {{ __('Ubah Keterangan') }}
                    </button>
                </div>
                <form x-show="openNoteForm" x-cloak method="POST" action="{{ route('barang-masuk.note', $entry) }}" class="mt-3 space-y-3 border-t border-slate-200 pt-3">
                    @csrf
                    @method('PATCH')
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">{{ __('Keterangan Nonfinansial') }}</label>
                        <textarea name="keterangan" rows="2" maxlength="1000" class="block w-full rounded-lg border-slate-300 text-xs">{{ $entry->keterangan }}</textarea>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">{{ __('Alasan Perubahan Keterangan') }} <span class="text-rose-600">*</span></label>
                        <input type="text" name="edit_reason" required minlength="3" maxlength="500" placeholder="{{ __('Alasan pembaruan keterangan...') }}" class="block w-full rounded-lg border-slate-300 text-xs" />
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="rounded-lg bg-[#284034] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#1f3329]">{{ __('Simpan Keterangan') }}</button>
                    </div>
                </form>
            </div>
        @endif

        @if ($entry->auditTrails->isNotEmpty())
            <section class="mt-5" aria-labelledby="incoming-audit-title-{{ $entry->id }}">
                <h3 id="incoming-audit-title-{{ $entry->id }}" class="text-sm font-semibold text-slate-900">{{ __('Riwayat Edit & Audit Trail') }}</h3>
                <div class="mt-2 space-y-2">
                    @foreach ($entry->auditTrails as $trail)
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-slate-900">{{ $trail->actionLabel() }}</span>
                                <span class="text-slate-500">{{ $trail->created_at?->timezone(config('app.timezone'))->format('d-m-Y H:i') }} &middot; {{ $trail->user?->name ?? '-' }}</span>
                            </div>
                            <p class="mt-1 text-slate-700"><span class="font-medium">{{ __('Alasan:') }}</span> {{ $trail->reason }}</p>
                            <p class="mt-1 text-slate-500">
                                {{ __('Dampak Stok:') }} {{ $trail->stock_delta > 0 ? '+'.$trail->stock_delta : $trail->stock_delta }} unit
                                &middot;
                                {{ __('Dampak Nilai:') }} {{ \App\Support\InventoryDisplay::signedRupiah((string) $trail->value_delta) }}
                            </p>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <p class="mt-5 text-xs leading-relaxed text-slate-500">{{ __('Stok terpakai mengikuti alokasi pengeluaran aktif. Stok yang dikembalikan melalui reversal kembali tersedia pada batch asal.') }}</p>
        @if ($entry->alokasis_exists && ! $entry->reversed_at)
            <p class="mt-1 text-xs text-slate-500">{{ __('Batch ini pernah dialokasikan dan tidak dapat diedit maupun dibatalkan, termasuk setelah reversal pengeluaran.') }}</p>
        @endif
        <footer class="mt-6 flex justify-end">
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Tutup') }}</x-secondary-button>
        </footer>
    </section>
</x-modal>
