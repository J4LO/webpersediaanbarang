<x-app-layout>
    @php
        $formatRupiah = [\App\Support\InventoryDisplay::class, 'rupiah'];
        $authUser = Auth::user();
        $canCreateBarangKeluar = $authUser?->hasPermission('barang_keluar', 'create') ?? false;
        $canUpdateBarangKeluar = $authUser?->hasPermission('barang_keluar', 'update') ?? false;
        $canDeleteBarangKeluar = $authUser?->hasPermission('barang_keluar', 'delete') ?? false;
    @endphp

    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Barang Keluar') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola transaksi barang keluar dan nilai HPP penjualan.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <x-report-filters
                        kind="transaksi-keluar"
                        :filters="$filters ?? ['q' => $search]"
                        :options="[]"
                        :indexRoute="route('barang-keluar.index')"
                        :exportRoute="route('barang-keluar.export')"
                        :createRoute="route('barang-keluar.create')"
                        createLabel="Tambah Barang Keluar"
                        :canCreate="$canCreateBarangKeluar"
                    />
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table inventory-table">
                        <thead>
                            <tr>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('No') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('ID Barang Keluar') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('ID Barang') }}</th>
                                <th scope="col" class="whitespace-nowrap text-left">{{ __('Nama Barang') }}</th>
                                <th scope="col" class="whitespace-nowrap text-left">{{ __('Pengguna') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Jumlah Keluar') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('Tanggal Keluar') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-right">{{ __('HPP per Unit') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-right">{{ __('Total HPP') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Status') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($entries as $entry)
                            @php
                                $isLatestActive = ! $entry->reversed_at && (($latestActiveOutgoingByItem[$entry->barang_id] ?? null) === $entry->id);
                                $cancelDisabledTooltip = 'Batalkan transaksi barang keluar yang lebih baru pada barang ini terlebih dahulu agar urutan FIFO tetap konsisten.';
                            @endphp
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ $entries->firstItem() + $loop->index }}</td>
                                <td class="whitespace-nowrap font-semibold text-slate-900">
                                    {{ $entry->displayCode() }}
                                    @if ($entry->replaces)
                                        <span class="block text-[11px] font-normal text-slate-400">{{ __('Pengganti :code', ['code' => $entry->replaces->displayCode()]) }}</span>
                                    @elseif ($entry->replacedBy)
                                        <span class="block text-[11px] font-normal text-amber-600">{{ __('-> :code', ['code' => $entry->replacedBy->displayCode()]) }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-slate-600">{{ $entry->barang_id }}</td>
                                <td class="break-words font-medium text-slate-900">{{ $entry->barang?->name ?? '-' }}</td>
                                <td class="break-words text-slate-600">{{ $entry->pengguna?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ number_format((int) $entry->jumlah_keluar, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap text-slate-600">
                                    {{ \App\Support\InventoryDisplay::date($entry->tanggal_keluar) }}
                                    @if ($entry->edited_at && ! $entry->reversed_at)
                                        <span class="block text-[11px] text-slate-400">{{ __('Diedit') }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-right tabular-nums text-slate-700">{{ $formatRupiah($entry->hpp) }}</td>
                                <td class="whitespace-nowrap text-right tabular-nums font-semibold text-slate-700">{{ $formatRupiah($entry->total_hpp) }}</td>
                                <td class="whitespace-nowrap text-center">
                                    <x-transaction-status-badge :status="$entry->statusLabel()" />
                                </td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="app-table-actions">
                                        <button type="button" id="detail-trigger-{{ $entry->id }}" x-on:click="$dispatch('open-modal', 'barang-keluar-detail-{{ $entry->id }}')" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" title="{{ __('Lihat Detail Transaksi') }}" aria-label="{{ __('Detail Transaksi') }}" aria-haspopup="dialog" aria-controls="detail-barang-keluar-{{ $entry->id }}">
                                            <x-lucide-eye class="h-4 w-4" />
                                        </button>

                                        @if ($canUpdateBarangKeluar && ! $entry->reversed_at)
                                            <a href="{{ route('barang-keluar.edit', $entry) }}" class="app-table-action-btn border-[#d0ddd4] text-[#284034] hover:bg-[#e6ede8]" title="{{ $isLatestActive ? __('Edit / Koreksi Transaksi') : __('Edit Keterangan Transaksi') }}" aria-label="{{ __('Edit Transaksi') }}">
                                                <x-lucide-pencil class="h-4 w-4" />
                                            </a>
                                        @endif

                                        @if ($canDeleteBarangKeluar && ! $entry->reversed_at)
                                            @if ($isLatestActive)
                                                <button type="button" x-on:click="$dispatch('open-modal', 'barang-keluar-cancel-{{ $entry->id }}')" class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50" title="{{ __('Batalkan Transaksi') }}" aria-label="{{ __('Batalkan Transaksi') }}" aria-haspopup="dialog" aria-controls="cancel-barang-keluar-{{ $entry->id }}">
                                                    <x-lucide-ban class="h-4 w-4" />
                                                </button>
                                            @else
                                                <span class="inline-flex" title="{{ __($cancelDisabledTooltip) }}">
                                                    <button type="button" disabled class="app-table-action-btn border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed" title="{{ __($cancelDisabledTooltip) }}" aria-label="{{ __('Batalkan Transaksi Tidak Tersedia') }}">
                                                        <x-lucide-ban class="h-4 w-4" />
                                                    </button>
                                                </span>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="11" class="px-6 py-12 text-center text-slate-500">
                                    @if (filled($search) || collect($filters ?? [])->except('q')->filter(fn ($v) => filled($v) && $v !== 'all')->isNotEmpty())
                                        {{ __('Tidak ada transaksi barang keluar yang sesuai dengan pencarian atau filter yang dipilih.') }}
                                    @else
                                        {{ __('Belum ada data barang keluar. Klik "Tambah Barang Keluar" untuk mulai.') }}
                                    @endif
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$entries" />
            </section>
        </div>
    </div>
    @foreach ($entries as $entry)
        @include('barang-keluar.partials.detail-modal', ['entry' => $entry])
        @if ($canDeleteBarangKeluar && ! $entry->reversed_at && (($latestActiveOutgoingByItem[$entry->barang_id] ?? null) === $entry->id))
            @include('barang-keluar.partials.cancel-modal', ['entry' => $entry, 'itemStocks' => $itemStocks])
        @endif
    @endforeach

    <x-evidence-preview-modal />
</x-app-layout>
