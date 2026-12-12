<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <a href="{{ route('barang.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#284034] hover:text-[#508064]">
                <x-lucide-arrow-left class="h-4 w-4" />
                <span>{{ __('Kembali') }}</span>
            </a>

            <x-page-header>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Edit Data Barang') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Perbarui data barang yang dipilih.') }}</p>
            </x-page-header>

            <form method="POST" action="{{ route('barang.update', $item['id']) }}" class="space-y-5">
                @csrf
                @method('PATCH')

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
                        <div>
                            <label for="barang_id_preview" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('ID Barang') }}</label>
                            <input
                                id="barang_id_preview"
                                type="text"
                                value="{{ $item['id'] }}"
                                class="block w-full rounded-xl border-slate-300 bg-slate-100 text-sm shadow-sm"
                                readonly
                                disabled
                            />
                        </div>

                        <div>
                            <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Barang') }}</label>
                            <input
                                id="name"
                                type="text"
                                name="name"
                                value="{{ old('name', $item['name']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('name')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="category" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Kategori Barang') }}</label>
                            <input
                                id="category"
                                type="text"
                                name="category"
                                value="{{ old('category', $item['category']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('category')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="unit" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Satuan Barang') }}</label>
                            <input
                                id="unit"
                                type="text"
                                name="unit"
                                value="{{ old('unit', $item['unit']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('unit')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="minimum_stock" class="mb-1.5 block text-sm font-semibold text-slate-700">Minimum Stok</label>
                            <input id="minimum_stock" name="minimum_stock" type="number" min="0" max="4294967295" step="1" value="{{ old('minimum_stock', $item->minimum_stock) }}" aria-describedby="minimum-stock-help" required class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" />
                            <p id="minimum-stock-help" class="mt-1 text-xs text-slate-500">Batas peringatan stok menipis</p>
                            @error('minimum_stock')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="md:col-span-2">
                            <label for="price" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Harga Barang') }}</label>
                            <input
                                id="price"
                                type="number"
                                min="0"
                                step="0.01"
                                name="price"
                                value="{{ old('price', $item['price']) }}"
                                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                                required
                            />
                            @error('price')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <a href="{{ route('barang.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                        {{ __('Batal') }}
                    </a>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                        <x-lucide-save class="h-4 w-4" />
                        <span>{{ __('Update Barang') }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
