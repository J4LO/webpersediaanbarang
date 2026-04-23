<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-500">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <section>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Edit Supplier') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Perbarui informasi supplier yang dipilih.') }}</p>
            </section>

            <form method="POST" action="{{ route('suppliers.update', $supplier['id']) }}" class="space-y-5">
                @csrf
                @method('PATCH')

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
                        <div>
                            <label for="supplier_id_preview" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Supplier') }}</label>
                            <input
                                id="supplier_id_preview"
                                type="text"
                                value="{{ $supplier['id'] }}"
                                class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm shadow-sm"
                                readonly
                                disabled
                            />
                        </div>

                        <div>
                            <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Supplier') }}</label>
                            <input
                                id="name"
                                type="text"
                                name="name"
                                value="{{ old('name', $supplier['name']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                                required
                            />
                            @error('name')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="contact_name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Kontak') }}</label>
                            <input
                                id="contact_name"
                                type="text"
                                name="contact_name"
                                value="{{ old('contact_name', $supplier['contact_name']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                                required
                            />
                            @error('contact_name')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Email') }}</label>
                            <input
                                id="email"
                                type="email"
                                name="email"
                                value="{{ old('email', $supplier['email']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                                required
                            />
                            @error('email')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="phone" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('No Telfon') }}</label>
                            <input
                                id="phone"
                                type="text"
                                name="phone"
                                value="{{ old('phone', $supplier['phone']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                                required
                            />
                            @error('phone')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="md:col-span-2">
                            <label for="address" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Alamat') }}</label>
                            <textarea
                                id="address"
                                name="address"
                                rows="3"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                                required
                            >{{ old('address', $supplier['address']) }}</textarea>
                            @error('address')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                        {{ __('Batal') }}
                    </a>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#5f12f2] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
                        <x-lucide-save class="h-4 w-4" />
                        <span>{{ __('Update Supplier') }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
