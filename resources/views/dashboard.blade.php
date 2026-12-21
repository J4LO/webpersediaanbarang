<x-app-layout>
    @php
        $periodErrors = $errors->hasAny(['period', 'start_date', 'end_date']);
        $selectedPeriod = $periodErrors ? (string) old('period', $periodFilter['period'] ?? 'month') : (string) ($periodFilter['period'] ?? 'month');
        $startValue = $periodErrors ? old('start_date', $periodFilter['start_date'] ?? '') : ($periodFilter['start_date'] ?? '');
        $endValue = $periodErrors ? old('end_date', $periodFilter['end_date'] ?? '') : ($periodFilter['end_date'] ?? '');
        $periodOptions = \App\Services\DashboardAnalyticsService::PERIOD_OPTIONS;
        $canReadPersediaan = Auth::user()?->hasPermission('data_persediaan', 'read') ?? false;
    @endphp

    <div class="app-page flex flex-col" data-dashboard-root>
        <div class="app-page-content flex flex-1 flex-col gap-4">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-800">
                        {{ __('Selamat Datang, :name!', ['name' => Auth::user()->name]) }}
                    </h1>
                    <p class="mt-0.5 text-sm text-slate-500">
                        {{ __('Ringkasan aktivitas dan kondisi persediaan barang.') }}
                    </p>
                </div>

                <x-slot:actions>
                    <form
                        method="GET"
                        action="{{ route('dashboard') }}"
                        x-data="{
                            ...reportFilters(@js($periodErrors)),
                            period: @js($selectedPeriod),
                        }"
                        @invalid.capture="showInvalid($event)"
                        @keydown.escape.window="close()"
                        @resize.window="if (open) position()"
                        @scroll.window="if (open) position()"
                        @click.outside="if (!$event.target.closest('.flatpickr-calendar')) close(false)"
                        class="relative"
                    >
                        <button
                            type="button"
                            x-ref="trigger"
                            @click="toggle()"
                            :aria-expanded="open"
                            aria-controls="dashboard-period-filter"
                            aria-label="{{ __('Filter periode dashboard') }}"
                            :class="open || !@js($periodFilter['is_default'] ?? true) ? 'bg-[#e6ede8] border-[#d0ddd4] text-[#284034]' : 'bg-white border-slate-200 text-[#284034]'"
                            class="inline-flex h-10 items-center justify-center gap-2 rounded-xl border px-3 text-sm font-semibold shadow-sm transition hover:bg-[#e6ede8] focus:outline-none focus:ring-2 focus:ring-[#508064]"
                        >
                            <x-lucide-calendar class="h-4 w-4 shrink-0" />
                            <span class="hidden sm:inline">{{ $periodFilter['label'] ?? 'Bulan Ini' }}</span>
                            @if (! ($periodFilter['is_default'] ?? true))
                                <span class="inline-block h-2 w-2 rounded-full bg-[#d8a858]" aria-hidden="true"></span>
                            @endif
                            <x-lucide-chevron-down class="h-3.5 w-3.5 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
                        </button>

                        <section
                            id="dashboard-period-filter"
                            x-ref="panel"
                            x-cloak
                            x-show="open"
                            :style="panelStyle"
                            role="dialog"
                            aria-modal="false"
                            aria-labelledby="dashboard-period-filter-title"
                            tabindex="-1"
                            class="fixed z-40 flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl focus:outline-none"
                        >
                            <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                                <div>
                                    <h2 id="dashboard-period-filter-title" class="text-base font-semibold text-slate-900">{{ __('Filter Periode') }}</h2>
                                    <p class="mt-0.5 text-xs text-slate-500">{{ $periodFilter['range_text'] ?? '' }}</p>
                                </div>
                                <button type="button" @click="close()" aria-label="{{ __('Tutup filter periode') }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]">
                                    <x-lucide-x class="h-4 w-4" />
                                </button>
                            </header>

                            <div class="min-h-0 space-y-4 overflow-y-auto overscroll-contain px-5 py-4" @scroll="closeCalendars()">
                                <div>
                                    <label for="dashboard_period_select" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Periode Aktivitas') }}</label>
                                    <select id="dashboard_period_select" name="period" x-model="period" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]">
                                        @foreach ($periodOptions as $optKey => $optLabel)
                                            <option value="{{ $optKey }}" @selected($selectedPeriod === $optKey)>{{ __($optLabel) }}</option>
                                        @endforeach
                                    </select>
                                    @error('period')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                </div>

                                <div x-show="period === 'custom'" x-cloak class="space-y-3 border-t border-slate-100 pt-3">
                                    <div>
                                        <label for="start_date" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Tanggal Awal') }}</label>
                                        <x-business-date name="start_date" :value="$startValue" :required="false" />
                                        @error('start_date')<p id="start_date-error" class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="end_date" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Tanggal Akhir') }}</label>
                                        <x-business-date name="end_date" :value="$endValue" :required="false" />
                                        @error('end_date')<p id="end_date-error" class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                </div>
                            </div>

                            <footer class="flex shrink-0 items-center gap-2 border-t border-slate-200 px-5 py-4">
                                <a href="{{ route('dashboard') }}" class="inline-flex h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">{{ __('Reset') }}</a>
                                <button type="submit" class="h-11 flex-1 rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white hover:bg-[#1f3329]">{{ __('Terapkan') }}</button>
                            </footer>
                        </section>
                    </form>
                </x-slot:actions>
            </x-page-header>

            @if ($analyticsError ?? false)
                <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm text-rose-800">
                    <p class="font-semibold">{{ __('Gagal memuat data dashboard persediaan.') }}</p>
                    <p class="mt-1 text-xs text-rose-700">{{ __('Terjadi gangguan saat membaca data transaksi atau stok. Muat ulang halaman atau periksa log aplikasi.') }}</p>
                </div>
            @else
                @if (! $fifoReady)
                    <div role="alert" class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3.5 text-sm text-amber-900">
                        <x-lucide-triangle-alert class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                        <div>
                            <p class="font-semibold">{{ __('FIFO Menunggu Rekonsiliasi') }}</p>
                            <p class="mt-0.5 text-xs text-amber-800">{{ __('Sebagian histori transaksi belum direkonsiliasi sehingga nilai persediaan FIFO belum dapat ditetapkan penuh.') }}</p>
                        </div>
                    </div>
                @endif

                @if (count($anomalies ?? []) > 0)
                    <div role="alert" class="flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-sm text-rose-900">
                        <x-lucide-ban class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                        <div>
                            <p class="font-semibold">{{ __('Anomali Integritas Saldo Terdeteksi') }}</p>
                            <p class="mt-0.5 text-xs text-rose-800">
                                {{ __('Ditemukan :count barang dengan saldo negatif:', ['count' => count($anomalies)]) }}
                                {{ collect($anomalies)->map(fn ($a) => "{$a['item_name']} ({$a['item_id']}: {$a['stock']} unit)")->implode(', ') }}.
                            </p>
                        </div>
                    </div>
                @endif

                <!-- Baris 1 & Baris 2: 6 Card Ringkasan Compact -->
                <section class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3" aria-label="{{ __('Ringkasan Persediaan') }}">
                    @foreach ($summaryCards as $card)
                        <article class="flex h-full items-center gap-3.5 rounded-2xl border border-stone-200/90 bg-white p-4 shadow-sm">
                            <div class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#e6ede8] text-[#284034]">
                                <x-dynamic-component :component="'lucide-' . $card['icon']" class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-medium leading-4 text-slate-600">{{ __($card['title']) }}</p>
                                <p class="mt-0.5 truncate tabular-nums leading-tight {{ ($card['is_warning'] ?? false) && $card['key'] === 'inventory_value' ? 'text-base font-semibold text-amber-700' : 'text-[24px] font-semibold text-slate-900' }}">
                                    {{ $card['value'] }}
                                </p>
                                <p class="mt-0.5 truncate text-[11px] leading-4 text-slate-500">
                                    {{ $card['subtitle'] }}
                                </p>
                            </div>
                        </article>
                    @endforeach
                </section>

                <!-- Baris 3: Grafik Pertama — Tren Barang Masuk dan Keluar (Full Width) -->
                <section class="rounded-2xl border border-stone-200/90 bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="h-3.5 w-1 rounded-full bg-[#284034]"></span>
                                <h2 class="text-sm font-semibold text-slate-900">{{ __('Tren Barang Masuk dan Keluar') }}</h2>
                            </div>
                            <p class="mt-0.5 text-[11px] text-slate-500">
                                {{ __('Periode :label (:range)', [
                                    'label' => $periodFilter['label'],
                                    'range' => $periodFilter['range_text'],
                                ]) }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                            <span class="inline-flex items-center gap-1.5 rounded-lg bg-[#f4f8f5] px-2.5 py-1 text-[#284034]">
                                <span class="h-2 w-2 rounded-full bg-[#284034]"></span>
                                {{ __('Masuk: :qty unit', ['qty' => number_format($trendSummary['total_in'] ?? 0, 0, ',', '.')]) }}
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-lg bg-[#fcf8ef] px-2.5 py-1 text-[#926820]">
                                <span class="h-2 w-2 rounded-full bg-[#d8a858]"></span>
                                {{ __('Keluar: :qty unit', ['qty' => number_format($trendSummary['total_out'] ?? 0, 0, ',', '.')]) }}
                            </span>
                        </div>
                    </div>

                    @if ($trendSummary['has_data'] ?? false)
                        <div class="relative mt-3 h-56 w-full sm:h-64">
                            <canvas id="dashboard-trend-chart"></canvas>
                        </div>
                    @else
                        <div class="flex flex-col items-center justify-center py-8 text-center">
                            <x-lucide-chart-line class="mb-1.5 h-7 w-7 text-slate-300" />
                            <p class="text-sm font-semibold text-slate-700">{{ __('Belum ada transaksi pada periode ini.') }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ __('Transaksi barang masuk dan keluar aktif akan muncul di sini.') }}</p>
                        </div>
                    @endif
                </section>

                <!-- Baris 4: Kondisi Persediaan & Umur Persediaan -->
                <section class="grid gap-4 xl:grid-cols-2">
                    <!-- Grafik Kedua: Kondisi Persediaan -->
                    <article class="flex flex-col rounded-2xl border border-stone-200/90 bg-white p-4 shadow-sm">
                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="h-3.5 w-1 rounded-full bg-[#16A34A]"></span>
                                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Kondisi Persediaan') }}</h2>
                                </div>
                                <p class="mt-0.5 text-[11px] text-slate-500">
                                    {{ __(':count jenis barang aktif saat ini', [
                                        'count' => number_format($conditionSummary['total_active'] ?? 0, 0, ',', '.'),
                                    ]) }}
                                </p>
                            </div>
                            <x-lucide-pie-chart class="h-4 w-4 shrink-0 text-[#284034]" />
                        </div>

                        @if (($conditionSummary['total_active'] ?? 0) > 0)
                            <div class="mt-3 flex flex-1 flex-col items-center gap-4 sm:flex-row sm:items-center">
                                <div class="relative h-48 w-48 shrink-0">
                                    <canvas id="dashboard-condition-chart" aria-label="{{ __('Grafik Kondisi Persediaan') }}"></canvas>
                                </div>

                                <div class="w-full min-w-0 flex-1 space-y-1.5">
                                    @foreach ($conditionSummary['categories'] as $cat)
                                        @if ($canReadPersediaan && $cat['url'])
                                            <a href="{{ $cat['url'] }}" class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 px-3 py-1.5 text-xs transition hover:border-[#d0ddd4] hover:bg-[#f4f8f5]">
                                        @else
                                            <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 px-3 py-1.5 text-xs">
                                        @endif
                                                <span class="flex items-center gap-2 whitespace-nowrap font-medium text-slate-700">
                                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $cat['color'] }};"></span>
                                                    <span>{{ __($cat['label']) }}</span>
                                                </span>
                                                <span class="shrink-0 font-semibold tabular-nums text-slate-900">
                                                    {{ number_format($cat['count'], 0, ',', '.') }} barang
                                                    <span class="ml-0.5 font-normal text-slate-400">({{ number_format($cat['percent'], 1, ',', '.') }}%)</span>
                                                </span>
                                        @if ($canReadPersediaan && $cat['url'])
                                            </a>
                                        @else
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <div class="flex flex-1 flex-col items-center justify-center py-8 text-center">
                                <x-lucide-boxes class="mb-1.5 h-7 w-7 text-slate-300" />
                                <p class="text-sm font-semibold text-slate-700">{{ __('Belum ada master barang aktif.') }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ __('Tambahkan master barang untuk melihat distribusi kondisi persediaan.') }}</p>
                            </div>
                        @endif
                    </article>

                    <!-- Grafik Ketiga: Umur Persediaan -->
                    <article class="flex flex-col rounded-2xl border border-stone-200/90 bg-white p-4 shadow-sm">
                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="h-3.5 w-1 rounded-full bg-[#EA580C]"></span>
                                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Umur Persediaan') }}</h2>
                                </div>
                                <p class="mt-0.5 text-[11px] text-slate-500">
                                    {{ __('Per :date · Total :qty unit', [
                                        'date' => $agingSummary['business_date'] ?? '-',
                                        'qty' => number_format($agingSummary['total_aged_stock'] ?? 0, 0, ',', '.'),
                                    ]) }}
                                </p>
                            </div>
                            <x-lucide-clock class="h-4 w-4 shrink-0 text-[#b88938]" />
                        </div>

                        @if ($agingSummary['has_stock'] ?? false)
                            <div class="relative mt-3 h-52 w-full">
                                <canvas id="dashboard-aging-chart" aria-label="{{ __('Grafik Umur Persediaan') }}"></canvas>
                            </div>

                            @if (($agingSummary['future_stock'] ?? 0) > 0)
                                <div class="mt-2.5 rounded-xl border border-amber-200 bg-amber-50 px-3 py-1.5 text-[11px] text-amber-800">
                                    {{ __('Catatan: Terdapat :qty unit (:batches batch) bertanggal masuk setelah :date. Total saldo seluruh batch: :total unit.', [
                                        'qty' => number_format($agingSummary['future_stock'], 0, ',', '.'),
                                        'batches' => number_format($agingSummary['future_batches'], 0, ',', '.'),
                                        'date' => $agingSummary['business_date'],
                                        'total' => number_format($agingSummary['total_batch_stock'], 0, ',', '.'),
                                    ]) }}
                                </div>
                            @endif
                        @else
                            <div class="flex flex-1 flex-col items-center justify-center py-8 text-center">
                                <x-lucide-clock class="mb-1.5 h-7 w-7 text-slate-300" />
                                <p class="text-sm font-semibold text-slate-700">{{ __('Belum ada persediaan yang dapat dianalisis.') }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ __('Distribusi umur stok batch FIFO akan tampil setelah ada sisa persediaan aktif.') }}</p>
                            </div>
                        @endif
                    </article>
                </section>
            @endif
        </div>
    </div>

    <script type="application/json" id="dashboard-charts-data">{!! json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
</x-app-layout>
