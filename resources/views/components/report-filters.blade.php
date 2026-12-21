@props([
    'kind',
    'filters' => [],
    'options' => [],
    'indexRoute' => null,
    'exportRoute' => null,
    'createRoute' => null,
    'createLabel' => null,
    'canCreate' => false,
    'searchPlaceholder' => null,
    'filterTitle' => null,
])
@php
    $route = match ($kind) {
        'masuk' => 'laporan.barang-masuk',
        'keluar' => 'laporan.barang-keluar',
        'transaksi-masuk' => 'barang-masuk',
        'transaksi-keluar' => 'barang-keluar',
        default => 'laporan.stock',
    };
    $isTransactionMode = str_starts_with($kind, 'transaksi-');
    $baseKind = str_replace('transaksi-', '', $kind);
    $indexUrl = $indexRoute ?? route($route.'.index');
    $exportUrl = $exportRoute ?? route($route.'.export');
    $selectClass = 'block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]';

    $resolvedPlaceholder = $searchPlaceholder ?? match ($baseKind) {
        'masuk' => 'Cari ID transaksi, barang, atau supplier...',
        'keluar' => 'Cari ID transaksi atau nama barang...',
        default => 'Cari nama atau ID barang...',
    };
    $searchWidthClass = $baseKind === 'stock' ? 'md:w-72' : 'md:w-80';
    $resolvedTitle = $filterTitle ?? match ($kind) {
        'transaksi-masuk' => 'Filter Data Barang Masuk',
        'transaksi-keluar' => 'Filter Data Barang Keluar',
        default => 'Filter Laporan',
    };

    $fields = [];
    if ($baseKind === 'stock') {
        $fields['barang_id'] = ['Barang', 'Semua Barang', collect($options['items'] ?? [])->mapWithKeys(fn ($item) => [$item->id => $item->id.' - '.$item->name])];
        $fields['category'] = ['Kategori', 'Semua Kategori', collect($options['categories'] ?? [])->mapWithKeys(fn ($category) => [$category => $category])];
        $fields['stock_state'] = ['Kondisi Stok', 'Semua Kondisi', ['available' => 'Tersedia', 'low' => 'Menipis', 'empty' => 'Habis']];
    } else {
        if (! $isTransactionMode) {
            $fields['barang_id'] = ['Barang', 'Semua Barang', collect($options['items'] ?? [])->mapWithKeys(fn ($item) => [$item->id => $item->id.' - '.$item->name])];
        }
        if ($baseKind === 'masuk') {
            $fields['supplier_id'] = [
                'Supplier',
                'Semua Supplier',
                collect($options['suppliers'] ?? [])->mapWithKeys(function ($supplier) {
                    $id = is_array($supplier) ? $supplier['id'] : $supplier->id;
                    $name = is_array($supplier) ? $supplier['name'] : $supplier->name;
                    $isActive = is_array($supplier) ? ($supplier['is_active'] ?? true) : ($supplier->is_active ?? true);

                    return [$id => $isActive ? $name : "{$name} (Nonaktif)"];
                }),
            ];
        }
        if (! $isTransactionMode) {
            $fields['pengguna_id'] = ['Pengguna', 'Semua Pengguna', collect($options['users'] ?? [])->pluck('name', 'id')];
        }
        $fields['status'] = ['Status Transaksi', 'Semua Status', $baseKind === 'keluar'
            ? ['active' => 'Aktif', 'corrected' => 'Dikoreksi', 'cancelled' => 'Dibatalkan']
            : ['active' => 'Aktif', 'cancelled' => 'Dibatalkan']];
    }

    $filterKeys = array_merge(
        $baseKind === 'stock' ? [] : ['start_date', 'end_date'],
        array_keys($fields)
    );
    $filterErrorKeys = array_values(array_unique(array_merge(['q'], $filterKeys)));
    $expanded = $errors->hasAny($filterErrorKeys);
    $searchValue = $expanded ? old('q', $filters['q'] ?? '') : ($filters['q'] ?? '');
    $activeFilterCount = collect($filterKeys)
        ->filter(fn (string $key): bool => filled($filters[$key] ?? null) && ($filters[$key] ?? '') !== 'all')
        ->count();

    $exportParams = array_filter($filters, fn ($value) => $value !== null && $value !== '');
    $resetQuery = array_filter(['q' => $filters['q'] ?? null], fn ($value) => $value !== null && $value !== '');
    $resetUrl = $indexUrl . ($resetQuery !== [] ? '?' . http_build_query($resetQuery) : '');
    $panelId = 'filters-panel-' . $kind;
@endphp
<div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
    <form method="GET" action="{{ $indexUrl }}" x-data="reportFilters(@js($expanded))"
        @invalid.capture="showInvalid($event)" @keydown.escape.window="close()" @resize.window="if (open) position()" @scroll.window="if (open) position()"
        @click.outside="if (!$event.target.closest('.flatpickr-calendar')) close(false)"
        class="w-full md:w-auto">
        <div class="flex min-w-0 items-center gap-2">
            <label class="relative block min-w-0 flex-1 {{ $searchWidthClass }} md:flex-none">
                <span class="sr-only">{{ __($resolvedPlaceholder) }}</span>
                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input type="text" name="q" value="{{ $searchValue }}" placeholder="{{ __($resolvedPlaceholder) }}" class="h-11 w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" />
            </label>
            <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-controls="{{ $panelId }}" aria-label="{{ __($resolvedTitle) }}"
                :class="open || @js($activeFilterCount > 0) ? 'bg-[#e6ede8] border-[#d0ddd4] text-[#284034]' : 'bg-white border-slate-300 text-slate-600'"
                class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center gap-2 rounded-xl border text-sm font-semibold hover:bg-[#e6ede8] focus:outline-none focus:ring-2 focus:ring-[#508064] md:w-auto md:px-3.5">
                <x-lucide-filter class="h-4 w-4" /><span class="hidden md:inline">{{ __('Filter') }}</span>
                @if ($activeFilterCount > 0)
                    <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-[#d8a858] px-1.5 text-[11px] font-bold text-[#1f3329]">{{ $activeFilterCount }}</span>
                @endif
                <x-lucide-chevron-down class="hidden h-3.5 w-3.5 transition-transform md:block" x-bind:class="open ? 'rotate-180' : ''" />
            </button>
        </div>
        @error('q')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        <section id="{{ $panelId }}" x-ref="panel" x-cloak x-show="open" :style="panelStyle"
            role="dialog" aria-modal="false" aria-labelledby="{{ $panelId }}-title" tabindex="-1"
            class="fixed z-40 flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl focus:outline-none">
            <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <h2 id="{{ $panelId }}-title" class="text-base font-semibold text-slate-900">{{ __($resolvedTitle) }}</h2>
                <button type="button" @click="close()" aria-label="{{ __('Tutup filter') }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </header>
            <div class="min-h-0 space-y-4 overflow-y-auto overscroll-contain px-5 py-4" @scroll="closeCalendars()">
                @if($baseKind !== 'stock')
                    @foreach(['start_date' => 'Tanggal Awal', 'end_date' => 'Tanggal Akhir'] as $name => $label)
                        @php $dateValue = $expanded ? old($name, $filters[$name] ?? '') : ($filters[$name] ?? ''); @endphp
                        <div>
                            <label for="{{ $panelId }}_{{ $name }}" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __($label) }}</label>
                            <x-business-date :name="$name" :value="$dateValue" :required="false" />
                            @error($name)<p id="{{ $name }}-error" class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                @endif
                @foreach($fields as $name => [$label, $placeholder, $choices])
                    @php $selectedValue = $expanded ? old($name, $filters[$name] ?? '') : ($filters[$name] ?? ''); @endphp
                    <div>
                        <label for="{{ $panelId }}_{{ $name }}" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __($label) }}</label>
                        <select id="{{ $panelId }}_{{ $name }}" name="{{ $name }}" class="{{ $selectClass }}">
                            <option value="">{{ __($placeholder) }}</option>
                            @foreach($choices as $value => $text)
                                <option value="{{ $value }}" @selected((string) $selectedValue === (string) $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                        @error($name)<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            <footer class="flex shrink-0 items-center gap-2 border-t border-slate-200 px-5 py-4">
                <a href="{{ $resetUrl }}" class="inline-flex h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">{{ __('Reset') }}</a>
                <button type="submit" class="h-11 flex-1 rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white hover:bg-[#1f3329]">{{ __('Terapkan') }}</button>
            </footer>
        </section>
    </form>

    <div class="flex flex-wrap items-center gap-2">
        @if ($canCreate && $createRoute && $createLabel)
            <a href="{{ $createRoute }}" class="inline-flex h-11 items-center justify-center gap-1.5 rounded-xl border border-[#284034] bg-white px-3.5 text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8]">
                <x-lucide-plus class="h-4 w-4" />
                <span>{{ __($createLabel) }}</span>
            </a>
        @endif

        <a href="{{ $exportUrl . ($exportParams !== [] ? '?' . http_build_query($exportParams) : '') }}" aria-label="{{ __('Export') }}"
            class="inline-flex h-11 items-center justify-center gap-1.5 rounded-xl bg-[#284034] px-3.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
            <x-lucide-download class="h-4 w-4" />
            <span>{{ __('Export') }}</span>
        </a>
    </div>
</div>
