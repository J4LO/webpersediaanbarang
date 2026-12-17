@props(['kind', 'filters', 'options'])
@php
    $route = match ($kind) {
        'masuk' => 'laporan.barang-masuk',
        'keluar' => 'laporan.barang-keluar',
        default => 'laporan.stock',
    };
    $expanded = $errors->any();
    $selectClass = 'block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]';
    $fields = [
        'barang_id' => ['Barang', 'Semua Barang', collect($options['items'])->mapWithKeys(fn ($item) => [$item->id => $item->id.' - '.$item->name])],
    ];
    if ($kind === 'stock') {
        $fields['category'] = ['Kategori', 'Semua Kategori', collect($options['categories'])->mapWithKeys(fn ($category) => [$category => $category])];
        $fields['stock_state'] = ['Kondisi Stok', 'Semua Kondisi', ['available' => 'Tersedia', 'low' => 'Menipis', 'empty' => 'Habis']];
    } else {
        if ($kind === 'masuk') {
            $fields['supplier_id'] = ['Supplier', 'Semua Supplier', collect($options['suppliers'])->pluck('name', 'id')];
        }
        $fields['pengguna_id'] = ['Pengguna', 'Semua Pengguna', collect($options['users'])->pluck('name', 'id')];
        $fields['status'] = ['Status Transaksi', 'Semua Status', ['active' => 'Aktif', 'cancelled' => 'Dibatalkan']];
    }
@endphp
<form method="GET" action="{{ route($route.'.index') }}" x-data="reportFilters(@js($expanded))"
    @invalid.capture="showInvalid($event)" @keydown.escape.window="close()" @resize.window="if (open) position()" @scroll.window="if (open) position()"
    @click.outside="if (!$event.target.closest('.flatpickr-calendar')) close(false)">
    <div class="flex min-w-0 items-center gap-2">
        <label class="relative block min-w-0 flex-1 md:w-56 md:flex-none">
            <span class="sr-only">Cari laporan</span>
            <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input type="text" name="q" value="{{ old('q', $filters['q'] ?? '') }}" placeholder="Cari barang..." class="h-11 w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" />
        </label>
        <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-controls="report-filters-{{ $kind }}" aria-label="Filter laporan"
            :class="open ? 'bg-[#e6ede8] border-[#d0ddd4] text-[#284034]' : 'bg-white border-slate-300 text-slate-600'"
            class="inline-flex h-11 w-11 shrink-0 items-center justify-center gap-2 rounded-xl border text-sm font-semibold hover:bg-[#e6ede8] focus:outline-none focus:ring-2 focus:ring-[#508064] md:w-auto md:px-3.5">
            <x-lucide-filter class="h-4 w-4" /><span class="hidden md:inline">Filter</span>
            <x-lucide-chevron-down class="hidden h-3.5 w-3.5 transition-transform md:block" x-bind:class="open ? 'rotate-180' : ''" />
        </button>
        <a href="{{ route($route.'.export', array_filter($filters, fn ($value) => $value !== null && $value !== '')) }}" aria-label="Export laporan PDF"
            class="ml-auto inline-flex h-11 w-11 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-[#284034] text-sm font-semibold text-white transition hover:bg-[#1f3329] md:w-auto md:px-3.5">
            <x-lucide-download class="h-4 w-4" /><span class="hidden md:inline">Export</span>
        </a>
    </div>
    @error('q')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
    <section id="report-filters-{{ $kind }}" x-ref="panel" x-cloak x-show="open" :style="panelStyle"
        role="dialog" aria-modal="false" aria-labelledby="report-filters-title-{{ $kind }}" tabindex="-1"
        class="fixed z-40 flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl focus:outline-none">
        <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <h2 id="report-filters-title-{{ $kind }}" class="text-base font-semibold text-slate-900">Filter Laporan</h2>
            <button type="button" @click="close()" aria-label="Tutup filter" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </header>
        <div class="min-h-0 space-y-4 overflow-y-auto overscroll-contain px-5 py-4" @scroll="closeCalendars()">
            @if($kind !== 'stock')
                @foreach(['start_date' => 'Tanggal Awal', 'end_date' => 'Tanggal Akhir'] as $name => $label)
                    <div>
                        <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ $label }}</label>
                        <x-business-date :name="$name" :value="old($name, $filters[$name] ?? '')" :required="false" />
                        @error($name)<p id="{{ $name }}-error" class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            @endif
            @foreach($fields as $name => [$label, $placeholder, $choices])
                <div>
                    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ $label }}</label>
                    <select id="{{ $name }}" name="{{ $name }}" class="{{ $selectClass }}">
                        <option value="">{{ $placeholder }}</option>
                        @foreach($choices as $value => $text)
                            <option value="{{ $value }}" @selected((string) old($name, $filters[$name] ?? '') === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                    @error($name)<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
        <footer class="flex shrink-0 items-center gap-2 border-t border-slate-200 px-5 py-4">
            <a href="{{ route($route.'.index') }}" class="inline-flex h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
            <button type="submit" class="h-11 flex-1 rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white hover:bg-[#1f3329]">Terapkan</button>
        </footer>
    </section>
</form>
