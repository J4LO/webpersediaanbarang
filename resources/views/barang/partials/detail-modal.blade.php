<x-modal name="barang-detail-{{ $item->id }}" maxWidth="2xl" focusable restore-focus>
    <section id="detail-barang-{{ $item->id }}" role="dialog" aria-modal="true" aria-labelledby="barang-detail-title-{{ $item->id }}" class="max-h-[85vh] overflow-y-auto p-6">
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
            <div>
                <h2 id="barang-detail-title-{{ $item->id }}" class="text-xl font-semibold text-slate-900">{{ __('Detail Master Barang') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $item->id }} &mdash; {{ $item->name }}</p>
            </div>
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]" aria-label="{{ __('Tutup detail barang') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </header>

        <dl class="mt-5 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs text-slate-500">{{ __('ID Barang') }}</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $item->id }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Status Barang') }}</dt>
                <dd class="mt-1">
                    <x-transaction-status-badge :status="$item->statusLabel()" />
                </dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Nama Barang') }}</dt>
                <dd class="mt-1 break-words font-medium text-slate-900">{{ $item->name }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Kategori Barang') }}</dt>
                <dd class="mt-1 text-slate-900">{{ $item->category }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Satuan') }}</dt>
                <dd class="mt-1 text-slate-900">{{ $item->unit }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('Stok Minimum') }}</dt>
                <dd class="mt-1 text-slate-900">{{ number_format((int) $item->minimum_stock, 0, ',', '.') }} {{ $item->unit }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-slate-500">{{ __('Harga Referensi') }}</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ 'Rp'.number_format((float) $item->price, 0, ',', '.') }}</dd>
                <p class="mt-0.5 text-xs text-slate-400">{{ __('Harga referensi master data; HPP aktual dihitung terpisah oleh metode FIFO pada transaksi.') }}</p>
            </div>
        </dl>

        @if ($item->deactivated_at)
            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                <h3 class="font-semibold text-slate-800">{{ __('Informasi Penonaktifan Terakhir') }}</h3>
                <dl class="mt-2.5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('Dinonaktifkan Oleh') }}</dt>
                        <dd class="font-medium text-slate-900">{{ $item->deactivatedByUser?->name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('Waktu Penonaktifan') }}</dt>
                        <dd class="font-medium text-slate-900">{{ $item->deactivated_at->timezone(config('app.timezone'))->format('d-m-Y H:i') }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500">{{ __('Alasan Penonaktifan') }}</dt>
                        <dd class="break-words font-medium text-slate-900">{{ $item->deactivation_reason ?: '-' }}</dd>
                    </div>
                </dl>
            </div>
        @endif

        @if ($item->reactivated_at)
            <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-sm">
                <h3 class="font-semibold text-emerald-900">{{ __('Informasi Pengaktifan Kembali Terakhir') }}</h3>
                <dl class="mt-2.5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-emerald-700">{{ __('Diaktifkan Oleh') }}</dt>
                        <dd class="font-medium text-emerald-950">{{ $item->reactivatedByUser?->name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-emerald-700">{{ __('Waktu Pengaktifan') }}</dt>
                        <dd class="font-medium text-emerald-950">{{ $item->reactivated_at->timezone(config('app.timezone'))->format('d-m-Y H:i') }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-emerald-700">{{ __('Alasan Pengaktifan') }}</dt>
                        <dd class="break-words font-medium text-emerald-950">{{ $item->reactivation_reason ?: '-' }}</dd>
                    </div>
                </dl>
            </div>
        @endif

        @if ($item->auditTrails->isNotEmpty())
            <div class="mt-5">
                <h3 class="text-sm font-semibold text-slate-800">{{ __('Riwayat Perubahan & Status Master Barang') }}</h3>
                <div class="mt-2.5 space-y-2">
                    @foreach ($item->auditTrails->take(8) as $trail)
                        <div class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-[#284034]">{{ $trail->actionLabel() }}</span>
                                <span class="text-slate-500">
                                    {{ $trail->created_at?->timezone(config('app.timezone'))->format('d-m-Y H:i') }}
                                    &bull; {{ $trail->user?->name ?? 'Sistem' }}
                                </span>
                            </div>
                            @if (filled($trail->reason))
                                <p class="mt-1 break-words text-slate-600">{{ $trail->reason }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mt-6 flex justify-end border-t border-slate-200 pt-4">
            <button type="button" x-on:click="$dispatch('close')" class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                {{ __('Tutup') }}
            </button>
        </div>
    </section>
</x-modal>
