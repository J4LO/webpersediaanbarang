<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <a href="{{ route('roles.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-500">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start gap-3">
                    <div class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                        <x-lucide-shield-check class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-3xl font-semibold tracking-tight text-slate-900">{{ __('Edit Peran') }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Perbarui informasi peran dan permission yang dimiliki.') }}</p>
                    </div>
                </div>
            </section>

            <form method="POST" action="{{ route('roles.update', $role) }}" class="space-y-5">
                @csrf
                @method('PUT')

                @include('roles.partials.form', ['submitLabel' => __('Update')])
            </form>
        </div>
    </div>
</x-app-layout>
