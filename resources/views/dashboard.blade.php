<x-app-layout>
    @php
        $cardThemes = [
            ['icon' => 'layout-grid', 'bg' => 'bg-[#dce4df]', 'text' => 'text-[#284034]', 'spark' => '#284034'],
            ['icon' => 'users', 'bg' => 'bg-[#dcece4]', 'text' => 'text-[#508064]', 'spark' => '#508064'],
            ['icon' => 'truck', 'bg' => 'bg-[#f4ece0]', 'text' => 'text-[#b88938]', 'spark' => '#d8a858'],
            ['icon' => 'box', 'bg' => 'bg-[#dce4df]', 'text' => 'text-[#284034]', 'spark' => '#284034'],
            ['icon' => 'log-out', 'bg' => 'bg-[#dcece4]', 'text' => 'text-[#508064]', 'spark' => '#508064'],
            ['icon' => 'box', 'bg' => 'bg-[#f4ece0]', 'text' => 'text-[#b88938]', 'spark' => '#d8a858'],
        ];
    @endphp
    <div class="bg-[#f0f0ec] px-4 py-3.5 sm:px-6 lg:pl-0.5 lg:pr-3.5 lg:min-h-screen flex flex-col" data-dashboard-root>
        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-4">
            
            <!-- Header -->
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-800">
                        {{ __('Selamat Datang') }}, {{ Auth::user()->name }}!
                    </h1>
                    <p class="mt-0.5 text-sm text-slate-500">
                        {{ __('Ringkasan performa persediaan barang bulan ini.') }}
                    </p>
                </div>
                <x-slot:actions>
                <div class="hidden sm:flex items-center gap-2 rounded-xl border border-[#d0ddd4] bg-[#e6ede8] px-3.5 py-2 text-xs font-semibold text-[#284034]">
                    <span class="h-2 w-2 rounded-full bg-[#508064] animate-pulse"></span>
                    {{ __($fifoReady ? 'Metode FIFO Aktif' : 'FIFO Menunggu Rekonsiliasi') }}
                </div>
                </x-slot:actions>
            </x-page-header>

            <!-- Baris 1: 6 Kartu Ringkasan (Lebih Lega dalam 3 Kolom x 2 Baris) -->
            <section class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($summaryCards as $card)
                @php
                    $theme = $cardThemes[$loop->index % count($cardThemes)];
                @endphp
                <article class="group relative overflow-hidden rounded-2xl border border-stone-200/90 bg-white px-4 py-3.5 shadow-sm transition-all hover:border-[#508064]/60 hover:shadow-md">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <div class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $theme['bg'] }} {{ $theme['text'] }}">
                                <x-dynamic-component :component="'lucide-' . $theme['icon']" class="h-[18px] w-[18px]" />
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-[13px] font-semibold text-slate-600">
                                    {{ $card['title'] }}
                                </p>
                                <p class="mt-0.5 text-2xl font-bold leading-none text-slate-800 transition-colors group-hover:text-[#284034]">
                                    {{ number_format($card['value']) }}
                                </p>
                                <p class="mt-1 truncate text-[11px] font-medium text-slate-400">
                                    {{ $card['subtitle'] ?? __('Data aktual') }}
                                </p>
                            </div>
                        </div>

                        @if (count($card['sparkline'] ?? []) > 1)
                            <div class="h-8 w-20 shrink-0 self-end">
                                <canvas class="dashboard-sparkline h-8 w-20" data-sparkline-values="{{ implode(',', $card['sparkline']) }}" data-sparkline-color="{{ $theme['spark'] }}"></canvas>
                            </div>
                        @endif
                    </div>
                </article>
                @endforeach
            </section>

            <!-- Baris 2: 2 Grafik Utama Sejajar (Tampil Besar & Jelas dalam 1 Layar) -->
            <section class="grid flex-1 gap-4 xl:grid-cols-2">
                <article class="flex flex-col rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <span class="h-4 w-1.5 rounded-full bg-[#284034]"></span>
                            <h2 class="text-sm font-semibold text-slate-800">{{ __('Top 5 Kategori Barang') }}</h2>
                        </div>
                        <x-lucide-pie-chart class="h-4 w-4 text-[#284034]" />
                    </div>
                    @if (count(data_get($chartData, 'category.labels', [])) > 0)
                        <div class="relative mt-4 min-h-[16rem] flex-1">
                            <canvas id="dashboard-category-chart"></canvas>
                        </div>
                    @else
                        <p class="mt-4 text-sm text-slate-500">{{ __('Belum ada data kategori untuk ditampilkan.') }}</p>
                    @endif
                </article>

                <article class="flex flex-col rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <span class="h-4 w-1.5 rounded-full bg-[#d8a858]"></span>
                            <h2 class="text-sm font-semibold text-slate-800">{{ __('Barang yang Paling Banyak Keluar') }}</h2>
                        </div>
                        <x-lucide-chart-column-big class="h-4 w-4 text-[#b88938]" />
                    </div>
                    @if (count(data_get($chartData, 'outgoing.labels', [])) > 0)
                        <div class="relative mt-4 min-h-[16rem] flex-1">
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
