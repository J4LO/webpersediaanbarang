<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <section class="flex flex-col gap-2 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Persediaan') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Monitoring stok barang dan nilai HPP setiap item.') }}</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('persediaan.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400 md:w-56" />
                            </label>
                        </form>

                        <a href="{{ route('persediaan.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#5f12f2] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
                            <x-lucide-download class="h-4 w-4" />
                            <span>{{ __('Export') }}</span>
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="p-6">{{ __('ID Persediaan') }}</th>
                                <th class="p-6">{{ __('ID Barang') }}</th>
                                <th class="p-6">{{ __('Nama Barang') }}</th>
                                <th class="p-6">{{ __('Persediaan') }}</th>
                                <th class="p-6">{{ __('HPP') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($stocks as $stock)
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="p-6 font-medium text-slate-700">{{ $stock['inventory_id'] }}</td>
                                <td class="p-6 text-slate-600">{{ $stock['item_id'] }}</td>
                                <td class="p-6 font-semibold text-slate-900">{{ $stock['item_name'] }}</td>
                                <td class="p-6 text-slate-600">{{ number_format($stock['stock'], 0, ',', '.') }}</td>
                                <td class="p-6 text-slate-700">{{ __('Rp') }} {{ number_format($stock['hpp'], 0, ',', '.') }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-slate-500">
                                    {{ __('Data persediaan belum tersedia.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center justify-between gap-2">
                        @if ($stocks->onFirstPage())
                        <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </button>
                        @else
                        <a href="{{ $stocks->previousPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </a>
                        @endif

                        <span class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-indigo-50 px-3 text-xs font-semibold text-indigo-700">
                            {{ $stocks->currentPage() }}
                        </span>

                        @if ($stocks->hasMorePages())
                        <a href="{{ $stocks->nextPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            <span>{{ __('Selanjutnya') }}</span>
                            <x-lucide-arrow-right class="h-3.5 w-3.5" />
                        </a>
                        @else
                        <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                            <span>{{ __('Selanjutnya') }}</span>
                            <x-lucide-arrow-right class="h-3.5 w-3.5" />
                        </button>
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
