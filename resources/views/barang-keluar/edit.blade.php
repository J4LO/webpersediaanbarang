<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Edit Barang Keluar') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Perbarui data barang keluar dan bukti transaksi.') }}</p>
            </x-page-header>
            <a href="{{ route('barang-keluar.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <form method="POST" action="{{ route('barang-keluar.update', $entry) }}" enctype="multipart/form-data" class="space-y-5">
                @csrf
                @method('PUT')
                @include('barang-keluar.partials.form', ['submitLabel' => __('Update')])
            </form>
        </div>
    </div>
</x-app-layout>
