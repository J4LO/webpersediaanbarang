<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <a href="{{ route('roles.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <x-page-header>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Edit Peran') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Perbarui informasi peran dan permission yang dimiliki.') }}</p>
            </x-page-header>

            <form method="POST" action="{{ route('roles.update', $role) }}" class="space-y-5">
                @csrf
                @method('PUT')

                @include('roles.partials.form', ['submitLabel' => __('Update')])
            </form>
        </div>
    </div>
</x-app-layout>