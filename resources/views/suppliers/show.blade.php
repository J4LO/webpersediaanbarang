<x-app-layout>
    @php
        $authUser = Auth::user();
        $canUpdateSupplier = $authUser?->hasPermission('data_supplier', 'update') ?? false;
    @endphp

    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <x-page-header>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Detail Supplier') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Lihat informasi lengkap supplier.') }}</p>
            </x-page-header>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('ID Supplier') }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $supplier['id'] }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Nama Supplier') }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $supplier['name'] }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Nama Kontak') }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $supplier['contact_name'] }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Email') }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $supplier['email'] }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('No Telfon') }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $supplier['phone'] }}</p>
                    </div>

                    <div class="md:col-span-2">
                        <p class="text-sm font-semibold text-slate-700">{{ __('Alamat') }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $supplier['address'] }}</p>
                    </div>
                </div>
            </section>

            <div class="flex items-center justify-end gap-2">
                <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    {{ __('Kembali') }}
                </a>
                @if ($canUpdateSupplier)
                <a href="{{ route('suppliers.edit', $supplier['id']) }}" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                    <x-lucide-pencil class="h-4 w-4" />
                    <span>{{ __('Edit Supplier') }}</span>
                </a>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
