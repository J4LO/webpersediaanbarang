<x-app-layout>
    @php
        $formatRupiah = [\App\Support\InventoryDisplay::class, 'rupiah'];
        $authUser = Auth::user();
        $canCreateBarangMasuk = $authUser?->hasPermission('barang_masuk', 'create') ?? false;
        $canUpdateBarangMasuk = $authUser?->hasPermission('barang_masuk', 'update') ?? false;
        $canDeleteBarangMasuk = $authUser?->hasPermission('barang_masuk', 'delete') ?? false;
    @endphp

    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Barang Masuk') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola histori transaksi barang masuk dari supplier.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <x-report-filters
                        kind="transaksi-masuk"
                        :filters="$filters ?? ['q' => $search]"
                        :options="['suppliers' => $suppliers ?? []]"
                        :indexRoute="route('barang-masuk.index')"
                        :exportRoute="route('barang-masuk.export')"
                        :createRoute="route('barang-masuk.create')"
                        createLabel="Tambah Barang Masuk"
                        :canCreate="$canCreateBarangMasuk"
                    />
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table inventory-table">
                        <thead>
                            <tr>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('No') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('ID Barang Masuk') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('ID Barang') }}</th>
                                <th scope="col" class="whitespace-nowrap text-left">{{ __('Nama Barang') }}</th>
                                <th scope="col" class="whitespace-nowrap text-left">{{ __('Pengguna') }}</th>
                                <th scope="col" class="whitespace-nowrap text-left">{{ __('Supplier') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Jumlah Masuk') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('Tanggal Masuk') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-right">{{ __('Total Harga') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Status') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($entries as $entry)
                            @php
                                $hasAllocations = (bool) $entry->alokasis_exists;
                                $canFullEdit = ! $entry->reversed_at && ! $hasAllocations && (int) $entry->remaining_quantity === (int) $entry->jumlah_barang;
                                $canCancelEntry = ! $entry->reversed_at && ! $hasAllocations && (int) $entry->remaining_quantity === (int) $entry->jumlah_barang;
                                $editDisabledTooltip = 'Transaksi tidak dapat diedit karena batch barang masuk sudah pernah digunakan dalam transaksi barang keluar.';
                                $cancelDisabledTooltip = 'Batch barang masuk sudah pernah digunakan dalam transaksi barang keluar dan tidak dapat dibatalkan.';
                            @endphp
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ $entries->firstItem() + $loop->index }}</td>
                                <td class="whitespace-nowrap font-semibold text-slate-900">{{ $entry->displayCode() }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ $entry->barang_id }}</td>
                                <td class="break-words font-medium text-slate-900">{{ $entry->barang?->name ?? '-' }}</td>
                                <td class="break-words text-slate-600">{{ $entry->pengguna?->name ?? '-' }}</td>
                                <td class="break-words text-slate-600">{{ $entry->supplier?->name ?? $entry->supplier_name ?? '-' }}</td>
                                <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ number_format((int) $entry->jumlah_barang, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap text-slate-600">
                                    {{ \App\Support\InventoryDisplay::date($entry->tanggal_masuk) }}
                                    @if ($entry->edited_at)
                                        <span class="block text-[11px] text-slate-400">{{ __('Diedit') }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-right tabular-nums font-semibold text-slate-700">{{ $formatRupiah($entry->total_harga) }}</td>
                                <td class="whitespace-nowrap text-center">
                                    <x-transaction-status-badge :status="$entry->statusLabel()" />
                                </td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="app-table-actions">
                                        <button type="button" x-on:click="$dispatch('open-modal', 'barang-masuk-detail-{{ $entry->id }}')" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" title="{{ __('Lihat Detail Transaksi') }}" aria-label="{{ __('Detail Transaksi') }}" aria-haspopup="dialog" aria-controls="detail-barang-masuk-{{ $entry->id }}">
                                            <x-lucide-eye class="h-4 w-4" />
                                        </button>

                                        @if ($canUpdateBarangMasuk && ! $entry->reversed_at)
                                            @if ($canFullEdit)
                                                <a href="{{ route('barang-masuk.edit', $entry) }}" class="app-table-action-btn border-[#d0ddd4] text-[#284034] hover:bg-[#e6ede8]" title="{{ __('Edit Transaksi') }}" aria-label="{{ __('Edit Transaksi') }}">
                                                    <x-lucide-pencil class="h-4 w-4" />
                                                </a>
                                            @else
                                                <span class="inline-flex" title="{{ __($editDisabledTooltip) }}">
                                                    <button type="button" disabled class="app-table-action-btn border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed" title="{{ __($editDisabledTooltip) }}" aria-label="{{ __('Edit Transaksi Tidak Tersedia') }}">
                                                        <x-lucide-pencil class="h-4 w-4" />
                                                    </button>
                                                </span>
                                            @endif
                                        @endif

                                        @if ($canDeleteBarangMasuk && ! $entry->reversed_at)
                                            @if ($canCancelEntry)
                                                <button type="button" x-on:click="$dispatch('open-modal', 'barang-masuk-cancel-{{ $entry->id }}')" class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50" title="{{ __('Batalkan Transaksi') }}" aria-label="{{ __('Batalkan Transaksi') }}" aria-haspopup="dialog" aria-controls="cancel-barang-masuk-{{ $entry->id }}">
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
                                        {{ __('Tidak ada transaksi barang masuk yang sesuai dengan pencarian atau filter yang dipilih.') }}
                                    @else
                                        {{ __('Belum ada data barang masuk. Klik "Tambah Barang Masuk" untuk mulai.') }}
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
        @include('barang-masuk.partials.detail-modal', ['entry' => $entry, 'canUpdateBarangMasuk' => $canUpdateBarangMasuk])
        @if ($canDeleteBarangMasuk && ! $entry->reversed_at && ! $entry->alokasis_exists)
            @include('barang-masuk.partials.cancel-modal', ['entry' => $entry, 'itemStocks' => $itemStocks])
        @endif
    @endforeach

    <x-evidence-preview-modal />
</x-app-layout>
