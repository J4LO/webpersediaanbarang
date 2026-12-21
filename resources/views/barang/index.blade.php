@php
    $canUpdateBarang = auth()->user()?->hasPermission('data_barang', 'update') ?? false;
    $canDeleteBarang = auth()->user()?->hasPermission('data_barang', 'delete') ?? false;
@endphp

<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Barang') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola daftar master barang, stok minimum, status aktif, dan informasi harga referensi.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <x-barang-filters :filters="$filters" :categories="$categories" />
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table">
                        <thead>
                            <tr>
                                <th class="whitespace-nowrap text-center">{{ __('No') }}</th>
                                <th>{{ __('Nama Barang') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Barang') }}</th>
                                <th>{{ __('Kategori Barang') }}</th>
                                <th class="whitespace-nowrap">{{ __('Satuan') }}</th>
                                <th class="whitespace-nowrap text-right">{{ __('Harga Referensi') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Stok Minimum') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Status') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($items as $item)
                                @php
                                    $stock = (int) ($stocksByItem[$item->id] ?? 0);
                                    $hasEpisode = isset($episodesByItem[$item->id]);
                                    $hasBlockingHistory = (bool) ($item->barang_masuks_exists || $item->barang_keluars_exists || $hasEpisode);
                                    $canHardDelete = $canDeleteBarang && ! $hasBlockingHistory && $stock === 0;
                                    $deleteTooltip = $hasBlockingHistory
                                        ? __('Barang tidak dapat dihapus karena sudah memiliki riwayat transaksi.')
                                        : __('Barang tidak dapat dihapus karena masih memiliki stok.');
                                    $deactivateDisabled = $stock > 0;
                                    $deactivateTooltip = __('Barang tidak dapat dinonaktifkan karena masih memiliki stok sebanyak :stock :unit.', [
                                        'stock' => number_format($stock, 0, ',', '.'),
                                        'unit' => $item->unit ?: 'unit',
                                    ]);
                                @endphp
                                <tr class="transition hover:bg-slate-50/80">
                                    <td class="whitespace-nowrap text-center text-slate-600">{{ $items->firstItem() + $loop->index }}</td>
                                    <td class="break-words font-medium text-slate-900">{{ $item->name }}</td>
                                    <td class="whitespace-nowrap font-medium text-slate-700">{{ $item->id }}</td>
                                    <td class="break-words text-slate-600">{{ $item->category }}</td>
                                    <td class="whitespace-nowrap text-slate-600">{{ $item->unit }}</td>
                                    <td class="whitespace-nowrap text-right font-medium text-slate-700">{{ 'Rp'.number_format((float) $item->price, 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap text-center text-slate-600">{{ number_format((int) $item->minimum_stock, 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap text-center">
                                        <x-transaction-status-badge :status="$item->statusLabel()" />
                                    </td>
                                    <td class="whitespace-nowrap text-center">
                                        <div class="app-table-actions">
                                            @if ($canUpdateBarang)
                                                <a
                                                    href="{{ route('barang.edit', $item->id) }}"
                                                    class="app-table-action-btn border-[#d0ddd4] text-[#284034] hover:bg-[#e6ede8]"
                                                    title="{{ __('Edit Barang') }}"
                                                    aria-label="{{ __('Edit Barang :name', ['name' => $item->name]) }}"
                                                >
                                                    <x-lucide-pencil class="h-4 w-4" />
                                                </a>
                                            @endif

                                            @if ($canDeleteBarang)
                                                @if ($canHardDelete)
                                                    <button
                                                        type="button"
                                                        x-on:click="$dispatch('open-modal', 'barang-delete-{{ $item->id }}')"
                                                        class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50"
                                                        title="{{ __('Hapus Barang') }}"
                                                        aria-label="{{ __('Hapus Barang :name', ['name' => $item->name]) }}"
                                                        aria-haspopup="dialog"
                                                        aria-controls="delete-barang-{{ $item->id }}"
                                                    >
                                                        <x-lucide-trash-2 class="h-4 w-4" />
                                                    </button>
                                                @else
                                                    <span class="inline-flex" title="{{ $deleteTooltip }}">
                                                        <button
                                                            type="button"
                                                            disabled
                                                            class="app-table-action-btn cursor-not-allowed border-slate-200 bg-slate-100 text-slate-400"
                                                            title="{{ $deleteTooltip }}"
                                                            aria-label="{{ __('Hapus Barang Tidak Tersedia') }}"
                                                        >
                                                            <x-lucide-trash-2 class="h-4 w-4" />
                                                        </button>
                                                    </span>
                                                @endif
                                            @endif

                                            <div
                                                x-data="{
                                                    open: false,
                                                    menuStyle: {},
                                                    toggle() {
                                                        if (this.open) { this.open = false; return; }
                                                        this.open = true;
                                                        this.$nextTick(() => this.position());
                                                    },
                                                    position() {
                                                        const rect = this.$refs.trigger.getBoundingClientRect();
                                                        const width = 208;
                                                        const left = Math.max(12, Math.min(rect.right - width, window.innerWidth - width - 12));
                                                        const estHeight = 112;
                                                        const top = (rect.bottom + 6 + estHeight > window.innerHeight)
                                                            ? Math.max(12, rect.top - estHeight - 6)
                                                            : rect.bottom + 6;
                                                        this.menuStyle = { top: top + 'px', left: left + 'px', width: width + 'px' };
                                                    }
                                                }"
                                                @keydown.escape.window="open = false"
                                                @scroll.window="if (open) open = false"
                                                @resize.window="if (open) position()"
                                                @click.outside="open = false"
                                                class="inline-flex"
                                            >
                                                <button
                                                    type="button"
                                                    x-ref="trigger"
                                                    @click="toggle()"
                                                    :aria-expanded="open"
                                                    aria-haspopup="menu"
                                                    aria-controls="barang-action-menu-{{ $item->id }}"
                                                    class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                                                    title="{{ __('Tindakan Tambahan') }}"
                                                    aria-label="{{ __('Tindakan Tambahan :name', ['name' => $item->name]) }}"
                                                >
                                                    <x-lucide-ellipsis-vertical class="h-4 w-4" />
                                                </button>

                                                <div
                                                    id="barang-action-menu-{{ $item->id }}"
                                                    x-cloak
                                                    x-show="open"
                                                    :style="menuStyle"
                                                    role="menu"
                                                    class="fixed z-40 rounded-xl border border-slate-200 bg-white p-1.5 text-left shadow-lg"
                                                >
                                                    <button
                                                        type="button"
                                                        role="menuitem"
                                                        @click="open = false; $dispatch('open-modal', 'barang-detail-{{ $item->id }}')"
                                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                                    >
                                                        <x-lucide-eye class="h-3.5 w-3.5 text-slate-500" />
                                                        <span>{{ __('Lihat Detail') }}</span>
                                                    </button>

                                                    @if ($canUpdateBarang)
                                                        @if ($item->is_active)
                                                            @if ($deactivateDisabled)
                                                                <span class="block" title="{{ $deactivateTooltip }}">
                                                                    <button
                                                                        type="button"
                                                                        role="menuitem"
                                                                        disabled
                                                                        title="{{ $deactivateTooltip }}"
                                                                        class="flex w-full cursor-not-allowed items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-slate-400"
                                                                    >
                                                                        <x-lucide-power class="h-3.5 w-3.5" />
                                                                        <span>{{ __('Nonaktifkan Barang') }}</span>
                                                                    </button>
                                                                </span>
                                                            @else
                                                                <button
                                                                    type="button"
                                                                    role="menuitem"
                                                                    @click="open = false; $dispatch('open-modal', 'barang-deactivate-{{ $item->id }}')"
                                                                    class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-amber-800 hover:bg-amber-50"
                                                                >
                                                                    <x-lucide-power class="h-3.5 w-3.5 text-amber-600" />
                                                                    <span>{{ __('Nonaktifkan Barang') }}</span>
                                                                </button>
                                                            @endif
                                                        @else
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                @click="open = false; $dispatch('open-modal', 'barang-activate-{{ $item->id }}')"
                                                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-[#284034] hover:bg-[#e6ede8]"
                                                            >
                                                                <x-lucide-circle-check class="h-3.5 w-3.5 text-emerald-600" />
                                                                <span>{{ __('Aktifkan Kembali') }}</span>
                                                            </button>
                                                        @endif
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="px-6 py-12 text-center text-slate-500">
                                        @if (($search ?? '') !== '' || filled($filters['status'] ?? null) || filled($filters['category'] ?? null))
                                            {{ __('Tidak ada data barang yang sesuai dengan filter atau pencarian.') }}
                                        @else
                                            {{ __('Belum ada data barang. Klik "Tambah Barang" untuk mulai.') }}
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$items" />
            </section>
        </div>
    </div>

    @foreach ($items as $item)
        @php
            $stock = (int) ($stocksByItem[$item->id] ?? 0);
            $hasEpisode = isset($episodesByItem[$item->id]);
            $hasBlockingHistory = (bool) ($item->barang_masuks_exists || $item->barang_keluars_exists || $hasEpisode);
        @endphp

        @include('barang.partials.detail-modal', ['item' => $item])

        @if ($canDeleteBarang && ! $hasBlockingHistory && $stock === 0)
            @include('barang.partials.delete-modal', ['item' => $item])
        @endif

        @if ($canUpdateBarang)
            @if ($item->is_active && $stock === 0)
                @include('barang.partials.deactivate-modal', ['item' => $item, 'stock' => $stock])
            @elseif (! $item->is_active)
                @include('barang.partials.activate-modal', ['item' => $item])
            @endif
        @endif
    @endforeach
</x-app-layout>
