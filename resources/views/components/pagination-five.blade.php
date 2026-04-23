@props([
    'paginator',
])

@php
    $lastPage = max((int) $paginator->lastPage(), 1);
    $currentPage = min(max((int) $paginator->currentPage(), 1), $lastPage);

    if ($lastPage <= 5) {
        $displayPages = collect(range(1, $lastPage));
    } elseif ($currentPage <= 3) {
        $startPage = 1;
        $displayPages = collect(range($startPage, $startPage + 4));
    } elseif ($currentPage >= $lastPage - 2) {
        $startPage = $lastPage - 4;
        $displayPages = collect(range($startPage, $startPage + 4));
    } else {
        $startPage = $currentPage - 2;
        $displayPages = collect(range($startPage, $startPage + 4));
    }
@endphp

<div class="border-t border-slate-200 bg-white px-4 py-3">
    <div class="grid grid-cols-3 items-center gap-2">
        <div class="justify-self-start">
            @if ($paginator->onFirstPage())
            <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                <x-lucide-arrow-left class="h-3.5 w-3.5" />
                <span>{{ __('Sebelumnya') }}</span>
            </button>
            @else
            <a href="{{ $paginator->previousPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                <x-lucide-arrow-left class="h-3.5 w-3.5" />
                <span>{{ __('Sebelumnya') }}</span>
            </a>
            @endif
        </div>

        <div class="flex items-center justify-center gap-1">
            @foreach ($displayPages as $pageNumber)
                @php
                    $isActivePage = $pageNumber === $currentPage;
                @endphp

                @if ($isActivePage)
                <span class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white">
                    {{ $pageNumber }}
                </span>
                @else
                <a href="{{ $paginator->url($pageNumber) }}" class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-500 transition hover:bg-slate-50">
                    {{ $pageNumber }}
                </a>
                @endif
            @endforeach
        </div>

        <div class="justify-self-end">
            @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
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
</div>
