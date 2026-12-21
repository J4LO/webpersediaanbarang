@props([
    'filters' => [],
    'categories' => null,
    'action' => route('barang.index'),
    'exportRoute' => route('barang.export'),
    'createRoute' => route('barang.create'),
    'createLabel' => 'Tambah Barang',
    'canCreate' => null,
    'searchPlaceholder' => 'Cari nama atau ID barang...',
    'searchSrLabel' => 'Cari data berdasarkan nama atau ID',
    'filterPanelId' => 'barang-filters-panel',
    'filterTitle' => 'Filter Data Barang',
    'filterAriaLabel' => 'Filter data',
    'statusParam' => 'status',
    'statusLabel' => 'Status Barang',
    'statusPlaceholder' => 'Semua Status',
    'statusOptions' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'],
    'showCategory' => true,
])

@php
    $expanded = $errors->hasAny(['q', $statusParam, 'category']);
    $searchValue = $expanded ? old('q', $filters['q'] ?? '') : ($filters['q'] ?? '');
    $selectedStatus = (string) ($expanded ? old($statusParam, $filters[$statusParam] ?? '') : ($filters[$statusParam] ?? ''));
    $selectedCategory = (string) ($expanded ? old('category', $filters['category'] ?? '') : ($filters['category'] ?? ''));
    $activeFilterCount = (int) ($selectedStatus !== '' && $selectedStatus !== 'all')
        + (int) ($showCategory && $selectedCategory !== '');
    $hasActiveFilters = $activeFilterCount > 0;
    $selectClass = 'block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]';
    $exportParams = array_filter([
        'q' => $filters['q'] ?? null,
        $statusParam => $filters[$statusParam] ?? null,
        'category' => $showCategory ? ($filters['category'] ?? null) : null,
    ], fn ($value) => $value !== null && $value !== '');
    $resetQuery = array_filter(['q' => $filters['q'] ?? null], fn ($value) => $value !== null && $value !== '');
    $resetUrl = $action . ($resetQuery !== [] ? '?' . http_build_query($resetQuery) : '');
    $resolvedCanCreate = $canCreate ?? (auth()->user()?->hasPermission('data_barang', 'create') ?? false);
@endphp

<div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
    <form
        method="GET"
        action="{{ $action }}"
        x-data="reportFilters(@js($expanded))"
        @invalid.capture="showInvalid($event)"
        @keydown.escape.window="close()"
        @resize.window="if (open) position()"
        @scroll.window="if (open) position()"
        @click.outside="close(false)"
        class="w-full md:w-auto"
    >
        <div class="flex min-w-0 items-center gap-2">
            <label class="relative block min-w-0 flex-1 md:w-72 md:flex-none">
                <span class="sr-only">{{ __($searchSrLabel) }}</span>
                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    type="text"
                    name="q"
                    value="{{ $searchValue }}"
                    placeholder="{{ __($searchPlaceholder) }}"
                    class="h-11 w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                />
            </label>

            <button
                type="button"
                x-ref="trigger"
                @click="toggle()"
                :aria-expanded="open"
                aria-controls="{{ $filterPanelId }}"
                aria-label="{{ __($filterAriaLabel) }}"
                :class="open || @js($hasActiveFilters) ? 'bg-[#e6ede8] border-[#d0ddd4] text-[#284034]' : 'bg-white border-slate-300 text-slate-600'"
                class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center gap-2 rounded-xl border text-sm font-semibold hover:bg-[#e6ede8] focus:outline-none focus:ring-2 focus:ring-[#508064] md:w-auto md:px-3.5"
            >
                <x-lucide-filter class="h-4 w-4" />
                <span class="hidden md:inline">{{ __('Filter') }}</span>
                @if ($hasActiveFilters)
                    <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-[#d8a858] px-1.5 text-[11px] font-bold text-[#1f3329]">{{ $activeFilterCount }}</span>
                @endif
                <x-lucide-chevron-down class="hidden h-3.5 w-3.5 transition-transform md:block" x-bind:class="open ? 'rotate-180' : ''" />
            </button>
        </div>

        <section
            id="{{ $filterPanelId }}"
            x-ref="panel"
            x-cloak
            x-show="open"
            :style="panelStyle"
            role="dialog"
            aria-modal="false"
            aria-labelledby="{{ $filterPanelId }}-title"
            tabindex="-1"
            class="fixed z-40 flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl focus:outline-none"
        >
            <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <h2 id="{{ $filterPanelId }}-title" class="text-base font-semibold text-slate-900">{{ __($filterTitle) }}</h2>
                <button type="button" @click="close()" aria-label="{{ __('Tutup filter') }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </header>

            <div class="min-h-0 space-y-4 overflow-y-auto overscroll-contain px-5 py-4">
                <div>
                    <label for="{{ $filterPanelId }}_{{ $statusParam }}" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __($statusLabel) }}</label>
                    <select id="{{ $filterPanelId }}_{{ $statusParam }}" name="{{ $statusParam }}" class="{{ $selectClass }}">
                        <option value="">{{ __($statusPlaceholder) }}</option>
                        @foreach ($statusOptions as $optValue => $optLabel)
                            <option value="{{ $optValue }}" @selected($selectedStatus === (string) $optValue)>{{ __($optLabel) }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($showCategory && $categories !== null)
                    <div>
                        <label for="filter_category" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Kategori Barang') }}</label>
                        <select id="filter_category" name="category" class="{{ $selectClass }}">
                            <option value="">{{ __('Semua Kategori') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category }}" @selected($selectedCategory === (string) $category)>{{ $category }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>

            <footer class="flex shrink-0 items-center gap-2 border-t border-slate-200 px-5 py-4">
                <a href="{{ $resetUrl }}" class="inline-flex h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">{{ __('Reset') }}</a>
                <button type="submit" class="h-11 flex-1 rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white hover:bg-[#1f3329]">{{ __('Terapkan') }}</button>
            </footer>
        </section>
    </form>

    <div class="flex flex-wrap items-center gap-2">
        @if ($resolvedCanCreate)
            <a href="{{ $createRoute }}" class="inline-flex h-11 items-center gap-1.5 rounded-xl border border-[#284034] bg-white px-3.5 text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8]">
                <x-lucide-plus class="h-4 w-4" />
                <span>{{ __($createLabel) }}</span>
            </a>
        @endif

        <a href="{{ $exportRoute . ($exportParams !== [] ? '?' . http_build_query($exportParams) : '') }}" class="inline-flex h-11 items-center gap-1.5 rounded-xl bg-[#284034] px-3.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
            <x-lucide-download class="h-4 w-4" />
            <span>{{ __('Export') }}</span>
        </a>
    </div>
</div>
