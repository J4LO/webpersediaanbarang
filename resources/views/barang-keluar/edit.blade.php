<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Koreksi Transaksi Barang Keluar') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Koreksi data transaksi :code dengan tetap menjaga integritas alokasi FIFO.', ['code' => $generatedCode]) }}</p>
                </div>
            </x-page-header>

            <a href="{{ route('barang-keluar.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <x-flash-messages />

            <form x-data="{ saving: false }" @submit="if (saving) { $event.preventDefault() } else { saving = true }" @pageshow.window="saving = false" method="POST" action="{{ route('barang-keluar.update', $entry) }}" enctype="multipart/form-data" class="space-y-5">
                @csrf
                @method('PUT')
                @if ($keyedPosting)
                    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    @error('idempotency_key') <p role="alert" class="text-sm text-rose-600">{{ $message }}</p> @enderror
                @endif
                @include('barang-keluar.partials.form', ['submitLabel' => __('Simpan Perubahan')])
            </form>
        </div>
    </div>
    <x-evidence-preview-modal />
</x-app-layout>
