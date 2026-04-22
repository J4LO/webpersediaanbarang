<x-app-layout>
    @php
    $summaryCards = [
    [
    'title' => __('Kategori Barang'),
    'value' => 30,
    'trend' => 12,
    'direction' => 'up',
    'sparkline' => [8, 12, 11, 15, 13, 18, 20],
    ],
    [
    'title' => __('Pengguna'),
    'value' => 3,
    'trend' => 5,
    'direction' => 'up',
    'sparkline' => [2, 2, 3, 2, 3, 3, 3],
    ],
    [
    'title' => __('Supplier'),
    'value' => 20,
    'trend' => 2,
    'direction' => 'up',
    'sparkline' => [10, 13, 12, 11, 15, 14, 18],
    ],
    [
    'title' => __('Total Barang Masuk'),
    'value' => 100,
    'trend' => 12,
    'direction' => 'up',
    'sparkline' => [56, 60, 58, 65, 63, 69, 72],
    ],
    [
    'title' => __('Total Barang Keluar'),
    'value' => 50,
    'trend' => -2,
    'direction' => 'down',
    'sparkline' => [42, 40, 38, 36, 34, 31, 29],
    ],
    [
    'title' => __('Total Persediaan Barang'),
    'value' => 350,
    'trend' => 2,
    'direction' => 'up',
    'sparkline' => [310, 315, 318, 322, 330, 340, 350],
    ],
    ];
    @endphp

    <div class="px-4 py-6 sm:px-6 lg:px-8" data-dashboard-root>
        <div class="mx-auto max-w-7xl space-y-5">
            <section class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                        {{ __('Selamat Datang') }}, {{ Auth::user()->name }}!
                    </h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ __('Ringkasan performa persediaan barang bulan ini.') }}
                    </p>
                </div>
            </section>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($summaryCards as $card)
                @php
                $isUp = $card['direction'] === 'up';
                @endphp
                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-sm font-medium text-slate-600">{{ $card['title'] }}</p>
                        <button type="button" class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600" aria-label="{{ __('Card action') }}">
                            <x-lucide-ellipsis-vertical class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="mt-3 flex items-end justify-between gap-4">
                        <div>
                            <p class="text-3xl font-semibold leading-none text-slate-900">{{ number_format($card['value']) }}</p>
                            <p @class([ 'mt-2 inline-flex items-center gap-1 text-xs font-semibold' , 'text-emerald-600'=> $isUp,
                                'text-rose-600' => ! $isUp,
                                ])>
                                @if ($isUp)
                                <x-lucide-trending-up class="h-3.5 w-3.5" />
                                @else
                                <x-lucide-trending-down class="h-3.5 w-3.5" />
                                @endif
                                <span>{{ abs($card['trend']) }}%</span>
                                <span class="font-medium text-slate-400">{{ __('vs last month') }}</span>
                            </p>
                        </div>

                        <div class="h-14 w-24">
                            <canvas class="dashboard-sparkline h-14 w-24" data-sparkline-values="{{ implode(',', $card['sparkline']) }}" data-sparkline-color="{{ $isUp ? '#10b981' : '#ef4444' }}"></canvas>
                        </div>
                    </div>
                </article>
                @endforeach
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-800">{{ __('Grafik Top 7 Merek') }}</h2>
                    <x-lucide-bar-chart-3 class="h-4 w-4 text-slate-400" />
                </div>
                <div class="mt-4 h-80">
                    <canvas id="dashboard-brand-chart"></canvas>
                </div>
            </section>

            <section class="grid gap-6 xl:grid-cols-2">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('Top 5 Kategori') }}</h2>
                        <x-lucide-pie-chart class="h-4 w-4 text-slate-400" />
                    </div>
                    <div class="mt-4 h-72">
                        <canvas id="dashboard-category-chart"></canvas>
                    </div>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('Barang yang Paling Banyak Keluar') }}</h2>
                        <x-lucide-chart-column-big class="h-4 w-4 text-slate-400" />
                    </div>
                    <div class="mt-4 h-72">
                        <canvas id="dashboard-outgoing-chart"></canvas>
                    </div>
                </article>
            </section>
        </div>
    </div>
</x-app-layout>