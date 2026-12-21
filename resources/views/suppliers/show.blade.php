<x-app-layout>
    @php
        $authUser = Auth::user();
        $canUpdateSupplier = $authUser?->hasPermission('data_supplier', 'update') ?? false;
    @endphp

    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Detail Supplier') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Lihat informasi lengkap master supplier.') }}</p>
                </div>
            </x-page-header>

            <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('ID Supplier') }}</p>
                        <p class="mt-1 text-sm font-medium text-slate-900">{{ $supplier->id }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Status Supplier') }}</p>
                        <div class="mt-1">
                            <x-transaction-status-badge :status="$supplier->statusLabel()" />
                        </div>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Nama Supplier') }}</p>
                        <p class="mt-1 text-sm text-slate-700">{{ $supplier->name }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Nama Kontak') }}</p>
                        <p class="mt-1 text-sm text-slate-700">{{ $supplier->contact_name }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('Email') }}</p>
                        <p class="mt-1 break-all text-sm text-slate-700">{{ $supplier->email }}</p>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ __('No. Telepon') }}</p>
                        <p class="mt-1 text-sm text-slate-700">{{ $supplier->phone }}</p>
                    </div>

                    <div class="md:col-span-2">
                        <p class="text-sm font-semibold text-slate-700">{{ __('Alamat Lengkap') }}</p>
                        <p class="mt-1 break-words text-sm text-slate-700">{{ $supplier->address }}</p>
                    </div>
                </div>

                @if ($supplier->deactivated_at)
                    <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                        <h2 class="font-semibold text-slate-800">{{ __('Informasi Penonaktifan') }}</h2>
                        <dl class="mt-2.5 grid gap-3 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs text-slate-500">{{ __('Dinonaktifkan Oleh') }}</dt>
                                <dd class="font-medium text-slate-900">{{ $supplier->deactivatedByUser?->name ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">{{ __('Waktu Penonaktifan') }}</dt>
                                <dd class="font-medium text-slate-900">{{ $supplier->deactivated_at->timezone(config('app.timezone'))->format('d-m-Y H:i') }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500">{{ __('Alasan Penonaktifan') }}</dt>
                                <dd class="break-words font-medium text-slate-900">{{ $supplier->deactivation_reason ?: '-' }}</dd>
                            </div>
                        </dl>
                    </div>
                @endif
            </section>

            <div class="flex items-center justify-end gap-2">
                <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    {{ __('Kembali') }}
                </a>
                @if ($canUpdateSupplier)
                    <a href="{{ route('suppliers.edit', $supplier->id) }}" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                        <x-lucide-pencil class="h-4 w-4" />
                        <span>{{ __('Edit Supplier') }}</span>
                    </a>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
