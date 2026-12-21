@if (session('success') || session('status'))
    <div x-data="{ show: true }" x-show="show" x-transition role="status" class="flex items-start justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
        <div class="flex items-start gap-3">
            <x-lucide-circle-check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
            <div>{{ session('success') ?? session('status') }}</div>
        </div>
        <button type="button" @click="show = false" aria-label="{{ __('Tutup pesan') }}" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-emerald-600 transition hover:bg-emerald-100 hover:text-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-500">
            <x-lucide-x class="h-4 w-4" />
        </button>
    </div>
@endif

@if (session('warning'))
    <div x-data="{ show: true }" x-show="show" x-transition role="alert" class="flex items-start justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
        <div class="flex items-start gap-3">
            <x-lucide-triangle-alert class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
            <div>{{ session('warning') }}</div>
        </div>
        <button type="button" @click="show = false" aria-label="{{ __('Tutup pesan') }}" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-amber-600 transition hover:bg-amber-100 hover:text-amber-800 focus:outline-none focus:ring-2 focus:ring-amber-500">
            <x-lucide-x class="h-4 w-4" />
        </button>
    </div>
@endif

@if (session('info'))
    <div x-data="{ show: true }" x-show="show" x-transition role="status" class="flex items-start justify-between gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm font-medium text-sky-800">
        <div class="flex items-start gap-3">
            <x-lucide-info class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" />
            <div>{{ session('info') }}</div>
        </div>
        <button type="button" @click="show = false" aria-label="{{ __('Tutup pesan') }}" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-sky-600 transition hover:bg-sky-100 hover:text-sky-800 focus:outline-none focus:ring-2 focus:ring-sky-500">
            <x-lucide-x class="h-4 w-4" />
        </button>
    </div>
@endif

@if (session('error') || $errors->any())
    <div x-data="{ show: true }" x-show="show" x-transition role="alert" class="flex items-start justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
        <div class="flex items-start gap-3">
            <x-lucide-ban class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
            <div class="space-y-1">
                @if (session('error'))
                    <p>{{ session('error') }}</p>
                @endif
                @if ($errors->any())
                    @if ($errors->count() === 1)
                        <p>{{ $errors->first() }}</p>
                    @else
                        <ul class="list-disc space-y-0.5 pl-4">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </div>
        </div>
        <button type="button" @click="show = false" aria-label="{{ __('Tutup pesan') }}" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-rose-500 transition hover:bg-rose-100 hover:text-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-500">
            <x-lucide-x class="h-4 w-4" />
        </button>
    </div>
@endif
