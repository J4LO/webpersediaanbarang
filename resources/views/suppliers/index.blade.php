@php
    $authUser = Auth::user();
    $canCreateSupplier = $authUser?->hasPermission('data_supplier', 'create') ?? false;
    $canReadSupplier = $authUser?->hasPermission('data_supplier', 'read') ?? false;
    $canUpdateSupplier = $authUser?->hasPermission('data_supplier', 'update') ?? false;
    $canDeleteSupplier = $authUser?->hasPermission('data_supplier', 'delete') ?? false;
@endphp

<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Supplier') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola daftar supplier, informasi kontak, alamat, dan status aktif supplier.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <x-barang-filters
                        :filters="$filters"
                        :categories="null"
                        :showCategory="false"
                        :action="route('suppliers.index')"
                        :exportRoute="route('suppliers.export')"
                        :createRoute="route('suppliers.create')"
                        createLabel="Tambah Supplier"
                        :canCreate="$canCreateSupplier"
                        searchPlaceholder="Cari nama atau ID supplier..."
                        searchSrLabel="Cari supplier berdasarkan nama, ID, atau nama kontak"
                        filterPanelId="supplier-filters-panel"
                        filterTitle="Filter Data Supplier"
                        filterAriaLabel="Filter data supplier"
                        statusLabel="Status Supplier"
                    />
                </div>

                <div class="overflow-x-auto">
                    <table class="app-table">
                        <thead>
                            <tr>
                                <th class="whitespace-nowrap text-center">{{ __('No') }}</th>
                                <th>{{ __('Nama Supplier') }}</th>
                                <th class="whitespace-nowrap">{{ __('ID Supplier') }}</th>
                                <th>{{ __('Nama Kontak') }}</th>
                                <th>{{ __('Email') }}</th>
                                <th>{{ __('Alamat') }}</th>
                                <th class="whitespace-nowrap">{{ __('No. Telepon') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Status') }}</th>
                                <th class="whitespace-nowrap text-center">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($suppliers as $supplier)
                                @php
                                    $hasHistory = (bool) $supplier->barang_masuks_exists;
                                    $canHardDelete = $canDeleteSupplier && ! $hasHistory;
                                    $deleteTooltip = __('Supplier tidak dapat dihapus karena memiliki riwayat transaksi.');
                                @endphp
                                <tr class="transition hover:bg-slate-50/80">
                                    <td class="whitespace-nowrap text-center text-slate-600">{{ $suppliers->firstItem() + $loop->index }}</td>
                                    <td class="break-words font-medium text-slate-900">{{ $supplier->name }}</td>
                                    <td class="whitespace-nowrap font-medium text-slate-700">{{ $supplier->id }}</td>
                                    <td class="break-words text-slate-600">{{ $supplier->contact_name }}</td>
                                    <td class="break-all text-slate-600">{{ $supplier->email }}</td>
                                    <td class="text-slate-600">
                                        <div class="max-w-[200px] truncate" title="{{ $supplier->address }}">
                                            {{ $supplier->address }}
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap text-slate-600">{{ $supplier->phone }}</td>
                                    <td class="whitespace-nowrap text-center">
                                        <x-transaction-status-badge :status="$supplier->statusLabel()" />
                                    </td>
                                    <td class="whitespace-nowrap text-center">
                                        <div class="app-table-actions">
                                            @if ($canUpdateSupplier)
                                                <a
                                                    href="{{ route('suppliers.edit', $supplier->id) }}"
                                                    class="app-table-action-btn border-[#d0ddd4] text-[#284034] hover:bg-[#e6ede8]"
                                                    title="{{ __('Edit Supplier') }}"
                                                    aria-label="{{ __('Edit Supplier :name', ['name' => $supplier->name]) }}"
                                                >
                                                    <x-lucide-pencil class="h-4 w-4" />
                                                </a>
                                            @endif

                                            @if ($canDeleteSupplier)
                                                @if ($canHardDelete)
                                                    <button
                                                        type="button"
                                                        x-on:click="$dispatch('open-modal', 'supplier-delete-{{ $supplier->id }}')"
                                                        class="app-table-action-btn border-rose-200 text-rose-500 hover:bg-rose-50"
                                                        title="{{ __('Hapus Supplier') }}"
                                                        aria-label="{{ __('Hapus Supplier :name', ['name' => $supplier->name]) }}"
                                                        aria-haspopup="dialog"
                                                        aria-controls="delete-supplier-{{ $supplier->id }}"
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
                                                            aria-label="{{ __('Hapus Supplier Tidak Tersedia') }}"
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
                                                    aria-controls="supplier-action-menu-{{ $supplier->id }}"
                                                    class="app-table-action-btn border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                                                    title="{{ __('Tindakan Tambahan') }}"
                                                    aria-label="{{ __('Tindakan Tambahan :name', ['name' => $supplier->name]) }}"
                                                >
                                                    <x-lucide-ellipsis-vertical class="h-4 w-4" />
                                                </button>

                                                <div
                                                    id="supplier-action-menu-{{ $supplier->id }}"
                                                    x-cloak
                                                    x-show="open"
                                                    :style="menuStyle"
                                                    role="menu"
                                                    class="fixed z-40 rounded-xl border border-slate-200 bg-white p-1.5 text-left shadow-lg"
                                                >
                                                    @if ($canReadSupplier)
                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="open = false; $dispatch('open-supplier-detail', { url: @js(route('suppliers.show', $supplier->id)), id: @js($supplier->id), name: @js($supplier->name) })"
                                                            class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                                        >
                                                            <x-lucide-eye class="h-3.5 w-3.5 text-slate-500" />
                                                            <span>{{ __('Lihat Detail') }}</span>
                                                        </button>
                                                    @endif

                                                    @if ($canUpdateSupplier)
                                                        @if ($supplier->is_active)
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                @click="open = false; $dispatch('open-modal', 'supplier-deactivate-{{ $supplier->id }}')"
                                                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-amber-800 hover:bg-amber-50"
                                                            >
                                                                <x-lucide-power class="h-3.5 w-3.5 text-amber-600" />
                                                                <span>{{ __('Nonaktifkan Supplier') }}</span>
                                                            </button>
                                                        @else
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                @click="open = false; $dispatch('open-modal', 'supplier-activate-{{ $supplier->id }}')"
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
                                        @if (($search ?? '') !== '' || filled($filters['status'] ?? null))
                                            {{ __('Tidak ada data supplier yang sesuai dengan filter atau pencarian.') }}
                                        @else
                                            {{ __('Data supplier belum tersedia. Klik "Tambah Supplier" untuk mulai.') }}
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-pagination-five :paginator="$suppliers" />
            </section>
        </div>
    </div>

    @if ($canReadSupplier)
        @include('suppliers.partials.detail-modal')
    @endif

    @foreach ($suppliers as $supplier)
        @php
            $hasHistory = (bool) $supplier->barang_masuks_exists;
        @endphp

        @if ($canDeleteSupplier && ! $hasHistory)
            @include('suppliers.partials.delete-modal', ['supplier' => $supplier])
        @endif

        @if ($canUpdateSupplier)
            @if ($supplier->is_active)
                @include('suppliers.partials.deactivate-modal', ['supplier' => $supplier])
            @else
                @include('suppliers.partials.activate-modal', ['supplier' => $supplier])
            @endif
        @endif
    @endforeach
</x-app-layout>
