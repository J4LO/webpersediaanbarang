<x-app-layout>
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
                            <p class="mt-2 text-xs font-medium text-slate-500">
                                {{ $card['subtitle'] ?? __('Data aktual') }}
                            </p>
                        </div>

                        @if (count($card['sparkline'] ?? []) > 1)
                            <div class="h-14 w-24">
                                <canvas class="dashboard-sparkline h-14 w-24" data-sparkline-values="{{ implode(',', $card['sparkline']) }}" data-sparkline-color="#10b981"></canvas>
                            </div>
                        @endif
                    </div>
                </article>
                @endforeach
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-800">{{ __('Top 7 Barang Masuk') }}</h2>
                    <x-lucide-bar-chart-3 class="h-4 w-4 text-slate-400" />
                </div>
                @if (count(data_get($chartData, 'brand.labels', [])) > 0)
                    <div class="mt-4 h-80">
                        <canvas id="dashboard-brand-chart"></canvas>
                    </div>
                @else
                    <p class="mt-4 text-sm text-slate-500">{{ __('Belum ada data barang masuk untuk ditampilkan.') }}</p>
                @endif
            </section>

            <section class="grid gap-6 xl:grid-cols-2">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('Top 5 Kategori Barang') }}</h2>
                        <x-lucide-pie-chart class="h-4 w-4 text-slate-400" />
                    </div>
                    @if (count(data_get($chartData, 'category.labels', [])) > 0)
                        <div class="mt-4 h-72">
                            <canvas id="dashboard-category-chart"></canvas>
                        </div>
                    @else
                        <p class="mt-4 text-sm text-slate-500">{{ __('Belum ada data kategori untuk ditampilkan.') }}</p>
                    @endif
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-800">{{ __('Barang yang Paling Banyak Keluar') }}</h2>
                        <x-lucide-chart-column-big class="h-4 w-4 text-slate-400" />
                    </div>
                    @if (count(data_get($chartData, 'outgoing.labels', [])) > 0)
                        <div class="mt-4 h-72">
                            <canvas id="dashboard-outgoing-chart"></canvas>
                        </div>
                    @else
                        <p class="mt-4 text-sm text-slate-500">{{ __('Belum ada data barang keluar untuk ditampilkan.') }}</p>
                    @endif
                </article>
            </section>
        </div>
    </div>

    <script type="application/json" id="dashboard-charts-data">{!! json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
</x-app-layout>
