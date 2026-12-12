<x-app-layout>
    @php
        $formatRupiah = [\App\Support\InventoryDisplay::class, 'rupiah'];
        $authUser = Auth::user();
        $canCreateBarangMasuk = $authUser?->hasPermission('barang_masuk', 'create') ?? false;
        $canDeleteBarangMasuk = $authUser?->hasPermission('barang_masuk', 'delete') ?? false;
    @endphp

    <div class="table-page-shell">
        <div class="mx-auto max-w-7xl space-y-5">
            @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ session('status') }}
            </div>
            @endif

            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Barang Masuk') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola histori transaksi barang masuk dari supplier.') }}</p>
                </div>
            </x-page-header>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('barang-masuk.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" aria-label="{{ __('Cari transaksi') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] md:w-56" />
                            </label>
                        </form>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($canCreateBarangMasuk)
                                <a href="{{ route('barang-masuk.create') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                                    <x-lucide-plus class="h-4 w-4" />
                                    <span>{{ __('Tambah Barang Masuk') }}</span>
                                </a>
                            @endif

                            <a href="{{ route('barang-masuk.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                                <x-lucide-download class="h-4 w-4" />
                                <span>{{ __('Export') }}</span>
                            </a>
                        </div>
                    </div>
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
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Jumlah Barang') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-left">{{ __('Tanggal Masuk') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-right">{{ __('Total Harga') }}</th>
                                <th scope="col" class="whitespace-nowrap w-px text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($entries as $entry)
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ $entries->firstItem() + $loop->index }}</td>
                                <td class="whitespace-nowrap font-semibold text-slate-900">{{ $entry->displayCode() }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ $entry->barang_id }}</td>
                                <td class="break-words font-medium text-slate-900">{{ $entry->barang?->name ?? '-' }}</td>
                                <td class="break-words text-slate-600">{{ $entry->pengguna?->name ?? '-' }}</td>
                                <td class="break-words text-slate-600">{{ $entry->supplier?->name ?? $entry->supplier_name ?? '-' }}</td>
                                <td class="whitespace-nowrap text-center tabular-nums text-slate-600">{{ number_format((int) $entry->jumlah_barang, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ \App\Support\InventoryDisplay::date($entry->tanggal_masuk) }} @if($entry->reversed_at)<span class="text-red-600">(Dibatalkan)</span>@endif</td>
                                <td class="whitespace-nowrap text-right tabular-nums font-semibold text-slate-700">{{ $formatRupiah($entry->total_harga) }}</td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="app-table-actions">
                                        <button type="button" x-on:click="$dispatch('open-modal', 'barang-masuk-detail-{{ $entry->id }}')" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" title="{{ __('Detail Transaksi') }}" aria-label="{{ __('Detail Transaksi') }}" aria-haspopup="dialog" aria-controls="detail-barang-masuk-{{ $entry->id }}">
                                            <x-lucide-eye class="h-4 w-4" />
                                        </button>
                                        @if (filled($entry->bukti_masuk_path))
                                        <button type="button" x-on:click="$dispatch('open-bukti-modal', { url: '{{ asset('storage/' . $entry->bukti_masuk_path) }}' })" class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Lihat Bukti') }}">
                                            <x-lucide-image class="h-4 w-4" />
                                        </button>
                                        @endif
                                        @if ($canDeleteBarangMasuk && ! $entry->reversed_at)
                                            <span class="inline-flex" title="{{ $entry->alokasis_exists ? __('Batch yang pernah digunakan tidak dapat dibatalkan.') : __('Batalkan Transaksi') }}">
                                                <button type="button" @disabled($entry->alokasis_exists) x-on:click="$dispatch('open-modal', 'barang-masuk-cancel-{{ $entry->id }}')" class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50" title="{{ __('Batalkan Transaksi') }}" aria-label="{{ __('Batalkan Transaksi') }}" aria-haspopup="dialog" aria-controls="cancel-barang-masuk-{{ $entry->id }}">
                                                    <x-lucide-trash-2 class="h-4 w-4" />
                                                </button>
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="10" class="px-6 py-12 text-center text-slate-500">
                                    {{ __('Belum ada data barang masuk. Klik "Tambah Barang Masuk" untuk mulai.') }}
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
        @include('barang-masuk.partials.detail-modal', ['entry' => $entry])
        @if ($canDeleteBarangMasuk && ! $entry->reversed_at && ! $entry->alokasis_exists)
            @include('barang-masuk.partials.cancel-modal', ['entry' => $entry])
        @endif
    @endforeach

    {{-- Modal Lihat Bukti --}}
    <div
        x-data="{ show: false, imageUrl: '' }"
        x-on:open-bukti-modal.window="imageUrl = $event.detail.url; show = true"
        x-on:keydown.escape.window="show = false"
        x-show="show"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center px-4 py-6"
        style="display: none;"
    >
        <div x-show="show" x-on:click="show = false" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="fixed inset-0 bg-black/60"></div>

        <div x-show="show" x-on:click.away="show = false" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" class="relative max-h-[80vh] max-w-3xl w-full rounded-2xl bg-white p-4 shadow-xl">
            <button type="button" x-on:click="show = false" class="absolute right-3 top-3 inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200 hover:text-slate-700" aria-label="{{ __('Tutup') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
            <img :src="imageUrl" alt="{{ __('Bukti Transaksi') }}" class="mx-auto max-h-[70vh] rounded-lg object-contain" />
        </div>
    </div>
</x-app-layout>
