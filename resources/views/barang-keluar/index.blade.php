<x-app-layout>
    @php
        $authUser = Auth::user();
        $canCreateBarangKeluar = $authUser?->hasPermission('barang_keluar', 'create') ?? false;
        $canUpdateBarangKeluar = $authUser?->hasPermission('barang_keluar', 'update') ?? false;
        $canDeleteBarangKeluar = $authUser?->hasPermission('barang_keluar', 'delete') ?? false;
    @endphp

    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ session('status') }}
            </div>
            @endif

            <section class="flex flex-col gap-2 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Data Barang Keluar') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola transaksi barang keluar dan nilai HPP penjualan.') }}</p>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <form method="GET" action="{{ route('barang-keluar.index') }}" class="w-full md:w-auto">
                            <label class="relative block">
                                <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="text" name="q" value="{{ $search }}" placeholder="{{ __('Cari') }}" class="w-full rounded-xl border-slate-300 pl-9 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400 md:w-56" />
                            </label>
                        </form>

                        <div class="flex items-center gap-2">
                            @if ($canCreateBarangKeluar)
                                <a href="{{ route('barang-keluar.create') }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                                    <x-lucide-plus class="h-4 w-4" />
                                    <span>{{ __('Tambah Barang Keluar') }}</span>
                                </a>
                            @endif

                            <a href="{{ route('barang-keluar.export', ['q' => $search]) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#5f12f2] px-3.5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
                                <x-lucide-download class="h-4 w-4" />
                                <span>{{ __('Export') }}</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="p-6">{{ __('ID Barang Keluar') }}</th>
                                <th class="p-6">{{ __('ID Pengguna') }}</th>
                                <th class="p-6">{{ __('ID Barang') }}</th>
                                <th class="p-6">{{ __('Jumlah Keluar') }}</th>
                                <th class="p-6">{{ __('Tanggal Keluar') }}</th>
                                <th class="p-6">{{ __('HPP') }}</th>
                                <th class="p-6">{{ __('Total HPP') }}</th>
                                <th class="p-6 text-right">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse ($entries as $entry)
                            @php
                            $penggunaCode = 'P' . str_pad((string) $entry->pengguna_id, 2, '0', STR_PAD_LEFT);
                            @endphp
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="p-6 font-semibold text-slate-900">{{ $entry->kode_barang_keluar }}</td>
                                <td class="p-6 text-slate-600">{{ $penggunaCode }}</td>
                                <td class="p-6 text-slate-600">{{ $entry->barang_id }}</td>
                                <td class="p-6 text-slate-600">{{ number_format((int) $entry->jumlah_keluar, 0, ',', '.') }}</td>
                                <td class="p-6 text-slate-600">{{ optional($entry->tanggal_keluar)->format('d M Y') }}</td>
                                <td class="p-6 text-slate-700">{{ __('Rp') }} {{ number_format((float) $entry->hpp, 0, ',', '.') }}</td>
                                <td class="p-6 font-semibold text-slate-700">{{ __('Rp') }} {{ number_format((float) $entry->total_hpp, 0, ',', '.') }}</td>
                                <td class="p-6">
                                    <div class="flex items-center justify-end gap-2">
                                        @if (filled($entry->bukti_keluar_path))
                                        <a href="{{ asset('storage/' . $entry->bukti_keluar_path) }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Lihat Bukti') }}">
                                            <x-lucide-image class="h-4 w-4" />
                                        </a>
                                        @endif
                                        @if ($canUpdateBarangKeluar)
                                            <a href="{{ route('barang-keluar.edit', $entry) }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700" aria-label="{{ __('Edit') }}">
                                                <x-lucide-pencil class="h-4 w-4" />
                                            </a>
                                        @endif

                                        @if ($canDeleteBarangKeluar)
                                            <form method="POST" action="{{ route('barang-keluar.destroy', $entry) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-rose-200 text-rose-500 transition hover:bg-rose-50" aria-label="{{ __('Hapus') }}" onclick="return confirm('{{ __('Hapus data barang keluar ini?') }}')">
                                                    <x-lucide-trash-2 class="h-4 w-4" />
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center text-slate-500">
                                    {{ __('Belum ada data barang keluar. Klik "Tambah Barang Keluar" untuk mulai.') }}
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-slate-200 bg-white px-4 py-3">
                    <div class="flex items-center justify-between gap-2">
                        @if ($entries->onFirstPage())
                        <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </button>
                        @else
                        <a href="{{ $entries->previousPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            <x-lucide-arrow-left class="h-3.5 w-3.5" />
                            <span>{{ __('Sebelumnya') }}</span>
                        </a>
                        @endif

                        <span class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-indigo-50 px-3 text-xs font-semibold text-indigo-700">
                            {{ $entries->currentPage() }}
                        </span>

                        @if ($entries->hasMorePages())
                        <a href="{{ $entries->nextPageUrl() }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            <span>{{ __('Selanjutnya') }}</span>
                            <x-lucide-arrow-right class="h-3.5 w-3.5" />
                        </a>
                        @else
                        <button type="button" disabled class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-300">
                            <span>{{ __('Selanjutnya') }}</span>
                            <x-lucide-arrow-right class="h-3.5 w-3.5" />
                        </button>
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
