<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <a href="{{ route('roles.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-500">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <section class="rounded-2xl py-5 sm:py-5">
                <div class="flex items-start gap-3">
                    <div>
                        <h1 class="text-3xl font-semibold tracking-tight text-slate-900">{{ __('Tambah Peran') }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Isi nama, deskripsi, lalu atur permission untuk setiap fitur.') }}</p>
                    </div>
                </div>
            </section>

            <form method="POST" action="{{ route('roles.store') }}" class="space-y-5">
                @csrf

                @include('roles.partials.form', ['submitLabel' => __('Simpan')])
            </form>
        </div>
    </div>
</x-app-layout>