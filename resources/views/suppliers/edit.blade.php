<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Edit Supplier') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Perbarui informasi supplier yang dipilih.') }}</p>
                </div>
            </x-page-header>

            <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <x-flash-messages />

            <form
                method="POST"
                action="{{ route('suppliers.update', $supplier->id) }}"
                x-data="{ submitting: false }"
                @submit="if (submitting) { $event.preventDefault() } else { submitting = true }"
                class="space-y-5"
            >
                @csrf
                @method('PATCH')

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
                        <div>
                            <label for="supplier_id_preview" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Supplier') }}</label>
                            <input
                                id="supplier_id_preview"
                                type="text"
                                value="{{ $supplier->id }}"
                                class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm font-semibold text-slate-700 shadow-sm"
                                readonly
                                disabled
                            />
                            <p class="mt-1 text-xs text-slate-500">{{ __('ID Supplier bersifat tetap untuk menjaga konsistensi histori transaksi.') }}</p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Status Supplier') }}</label>
                            <div class="flex min-h-[42px] flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5">
                                <x-transaction-status-badge :status="$supplier->statusLabel()" />
                                <span class="text-xs text-slate-500">{{ __('Ubah status melalui menu titik tiga pada tabel Data Supplier.') }}</span>
                            </div>
                        </div>

                        <div>
                            <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Supplier') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="name"
                                type="text"
                                name="name"
                                value="{{ old('name', $supplier->name) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('name')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="contact_name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Kontak') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="contact_name"
                                type="text"
                                name="contact_name"
                                value="{{ old('contact_name', $supplier->contact_name) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('contact_name')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Email') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="email"
                                type="email"
                                name="email"
                                value="{{ old('email', $supplier->email) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('email')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="phone" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('No. Telepon') }} <span class="text-rose-600">*</span></label>
                            <input
                                id="phone"
                                type="text"
                                name="phone"
                                value="{{ old('phone', $supplier->phone) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('phone')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="address" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Alamat') }} <span class="text-rose-600">*</span></label>
                            <textarea
                                id="address"
                                name="address"
                                rows="2"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            >{{ old('address', $supplier->address) }}</textarea>
                            @error('address')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="edit_reason" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Catatan Perubahan (Opsional)') }}</label>
                            <input
                                id="edit_reason"
                                type="text"
                                name="edit_reason"
                                value="{{ old('edit_reason') }}"
                                placeholder="{{ __('Tuliskan keterangan perubahan untuk catatan audit trail...') }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                            />
                            <p class="mt-1 text-xs text-slate-500">{{ __('Dicatat ke audit trail master supplier apabila diisi.') }}</p>
                            @error('edit_reason')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                        {{ __('Batal') }}
                    </a>
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329] disabled:opacity-60"
                    >
                        <x-lucide-save class="h-4 w-4" />
                        <span x-text="submitting ? '{{ __('Memperbarui...') }}' : '{{ __('Update Supplier') }}'">{{ __('Update Supplier') }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
