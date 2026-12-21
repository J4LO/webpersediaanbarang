<x-modal name="barang-keluar-detail-{{ $entry->id }}" maxWidth="2xl" focusable restore-focus>
    <section id="detail-barang-keluar-{{ $entry->id }}" role="dialog" aria-modal="true" aria-labelledby="detail-title-{{ $entry->id }}" class="max-h-[85vh] overflow-y-auto p-6">
        <header class="flex items-start justify-between gap-4">
            <div>
                <h2 id="detail-title-{{ $entry->id }}" class="text-xl font-semibold text-slate-900">{{ __('Detail Barang Keluar') }}</h2>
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
            <div><dt class="text-slate-500">{{ __('Pengguna') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->pengguna?->name ?? '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Barang') }}</dt><dd class="mt-1 break-words text-slate-900">{{ $entry->barang?->name ?? '-' }} <span class="block text-slate-500">{{ $entry->barang_id }}</span></dd></div>
            <div><dt class="text-slate-500">{{ __('Satuan') }}</dt><dd class="mt-1 text-slate-900">{{ $entry->barang?->unit ?: '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Tujuan / Penerima') }}</dt><dd class="mt-1 break-words text-slate-900">{{ filled($entry->recipient_name) ? $entry->recipient_name : '-' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Tanggal Keluar') }}</dt><dd class="mt-1 text-slate-900">{{ \App\Support\InventoryDisplay::date($entry->tanggal_keluar) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Jumlah Keluar') }}</dt><dd class="mt-1 text-slate-900">{{ number_format((int) $entry->jumlah_keluar, 0, ',', '.') }} {{ $entry->barang?->unit ?: 'unit' }}</dd></div>
            <div><dt class="text-slate-500">{{ __('HPP per Unit') }}</dt><dd class="mt-1 text-slate-900">{{ $formatRupiah($entry->hpp) }}</dd></div>
            <div><dt class="text-slate-500">{{ __('Total Nilai Transaksi (HPP)') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $formatRupiah($entry->total_hpp) }}</dd></div>
            @if ($entry->replaces)
                <div><dt class="text-slate-500">{{ __('Menggantikan Transaksi Asli') }}</dt><dd class="mt-1 font-semibold text-[#284034]">{{ $entry->replaces->displayCode() }}</dd></div>
            @endif
            @if ($entry->replacedBy)
                <div><dt class="text-slate-500">{{ __('Digantikan oleh Transaksi Pengganti') }}</dt><dd class="mt-1 font-semibold text-amber-700">{{ $entry->replacedBy->displayCode() }}</dd></div>
            @endif
            <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('Keterangan') }}</dt><dd class="mt-1 break-words text-slate-900">{{ filled($entry->keterangan) ? $entry->keterangan : '-' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('Kode Referensi') }}</dt><dd class="mt-1 break-all text-slate-900">{{ $entry->kode_barang_keluar }}</dd></div>
            <div class="sm:col-span-2">
                <dt class="text-slate-500">{{ __('Bukti Transaksi') }}</dt>
                <dd class="mt-1">
                    @if (filled($entry->bukti_keluar_path))
                        <button type="button" x-on:click="$dispatch('open-bukti-modal', { url: @js(route('barang-keluar.bukti', $entry)), title: @js(__('Bukti Barang Keluar')), code: @js($entry->displayCode()), meta: @js(basename($entry->bukti_keluar_path)) })" class="inline-flex items-center gap-2 rounded-lg border border-[#d0ddd4] bg-[#e6ede8] px-3 py-1.5 text-xs font-semibold text-[#284034] hover:bg-[#d8e4dc]">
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
            <div class="mt-5 rounded-xl border {{ $entry->isCorrected() ? 'border-amber-200 bg-amber-50' : 'border-rose-200 bg-rose-50' }} p-4 text-sm">
                <h3 class="font-semibold {{ $entry->isCorrected() ? 'text-amber-900' : 'text-rose-800' }}">
                    {{ $entry->isCorrected() ? __('Informasi Koreksi & Penggantian') : __('Informasi Pembatalan') }}
                </h3>
                <dl class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs {{ $entry->isCorrected() ? 'text-amber-800' : 'text-rose-700' }}">{{ $entry->isCorrected() ? __('Dikoreksi Oleh') : __('Dibatalkan Oleh') }}</dt>
                        <dd class="font-medium {{ $entry->isCorrected() ? 'text-amber-950' : 'text-rose-900' }}">{{ $entry->reversedByUser?->name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs {{ $entry->isCorrected() ? 'text-amber-800' : 'text-rose-700' }}">{{ $entry->isCorrected() ? __('Waktu Koreksi') : __('Waktu Pembatalan') }}</dt>
                        <dd class="font-medium {{ $entry->isCorrected() ? 'text-amber-950' : 'text-rose-900' }}">{{ $entry->reversed_at->timezone(config('app.timezone'))->format('d-m-Y H:i') }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs {{ $entry->isCorrected() ? 'text-amber-800' : 'text-rose-700' }}">{{ $entry->isCorrected() ? __('Alasan Koreksi') : __('Alasan Pembatalan') }}</dt>
                        <dd class="font-medium {{ $entry->isCorrected() ? 'text-amber-950' : 'text-rose-900' }}">{{ filled($entry->cancel_reason) ? $entry->cancel_reason : '-' }}</dd>
                    </div>
                    @if ($entry->replacedBy)
                        <div class="sm:col-span-2">
                            <dt class="text-xs text-amber-800">{{ __('Referensi Transaksi Pengganti') }}</dt>
                            <dd class="font-semibold text-amber-950">{{ $entry->replacedBy->displayCode() }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        @endif

        <section class="mt-6" aria-labelledby="allocation-title-{{ $entry->id }}">
            <h3 id="allocation-title-{{ $entry->id }}" class="text-sm font-semibold text-slate-900">{{ __('Detail Alokasi FIFO') }}</h3>
            <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                <table class="app-table">
                    <caption class="sr-only">{{ __('Alokasi batch untuk transaksi :code', ['code' => $entry->displayCode()]) }}</caption>
                    <thead><tr>
                        <th scope="col">{{ __('Batch Penerimaan') }}</th>
                        <th scope="col">{{ __('Tanggal Masuk') }}</th>
                        <th scope="col" class="text-right">{{ __('Jumlah') }}</th>
                        <th scope="col" class="text-right">{{ __('Harga Perolehan per Unit') }}</th>
                        <th scope="col" class="text-right">{{ __('Subtotal HPP') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse ($entry->alokasis as $allocation)
                            <tr>
                                <td class="break-all">
                                    {{ $allocation->barangMasuk?->displayCode() ?? '-' }}
                                    @if ($allocation->barangMasuk?->kode_barang_masuk)
                                        <span class="block text-[11px] text-slate-400">{{ $allocation->barangMasuk->kode_barang_masuk }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ \App\Support\InventoryDisplay::date($allocation->barangMasuk?->tanggal_masuk) }}</td>
                                <td class="text-right">{{ number_format((int) $allocation->quantity, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap text-right">{{ $formatRupiah($allocation->unit_cost) }}</td>
                                <td class="whitespace-nowrap text-right">{{ $formatRupiah($allocation->total_cost) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">{{ __('Detail alokasi belum tersedia.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="border-t border-slate-200 bg-slate-50 text-slate-900">
                        <tr><th scope="row" colspan="4" class="px-4 py-3 text-right">{{ __('Total HPP') }}</th><td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ $formatRupiah($entry->total_hpp) }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </section>

        @if ($entry->auditTrails->isNotEmpty())
            <section class="mt-6" aria-labelledby="outgoing-audit-title-{{ $entry->id }}">
                <h3 id="outgoing-audit-title-{{ $entry->id }}" class="text-sm font-semibold text-slate-900">{{ __('Riwayat Koreksi & Audit Trail') }}</h3>
                <div class="mt-2 space-y-2">
                    @foreach ($entry->auditTrails as $trail)
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-slate-900">{{ $trail->actionLabel() }}</span>
                                <span class="text-slate-500">{{ $trail->created_at?->timezone(config('app.timezone'))->format('d-m-Y H:i') }} &middot; {{ $trail->user?->name ?? '-' }}</span>
                            </div>
                            <p class="mt-1 text-slate-700"><span class="font-medium">{{ __('Alasan:') }}</span> {{ $trail->reason }}</p>
                            @if ($trail->replacement_transaction_code)
                                <p class="mt-1 text-slate-700"><span class="font-medium">{{ __('Referensi Terkait:') }}</span> {{ $trail->replacement_transaction_code }}</p>
                            @endif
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

        <footer class="mt-6 flex justify-end">
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Tutup') }}</x-secondary-button>
        </footer>
    </section>
</x-modal>
