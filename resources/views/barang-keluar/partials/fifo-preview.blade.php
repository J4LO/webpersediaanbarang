<section class="min-w-0 max-w-full md:col-span-2 rounded-xl border border-[#d0ddd4] bg-[#e6ede8] p-4" aria-labelledby="fifo-preview-title" data-fifo-preview aria-busy="false">
    <h2 id="fifo-preview-title" class="text-sm font-semibold text-[#284034]">Estimasi HPP FIFO</h2>
    <p class="mt-1 text-xs text-slate-600">Hasil akhir dihitung otomatis dan divalidasi ulang saat transaksi disimpan sesuai stok yang tersedia. HPP tidak dapat diubah secara manual.</p>
    <p class="mt-3 text-sm text-slate-600" data-preview-status role="status" aria-live="polite">Pilih barang, tanggal, dan jumlah keluar untuk melihat estimasi.</p>
    <button type="button" data-preview-retry hidden class="mt-2 text-sm font-semibold text-[#284034] underline">Coba lagi</button>
    <div class="min-w-0 max-w-full" data-preview-result hidden>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div><dt class="text-slate-500">Stok tersedia pada tanggal keluar</dt><dd class="mt-1 font-semibold text-slate-900" data-preview-available></dd></div>
            <div><dt class="text-slate-500">Jumlah keluar</dt><dd class="mt-1 font-semibold text-slate-900" data-preview-quantity></dd></div>
            <div><dt class="text-slate-500">Estimasi HPP rata-rata per unit</dt><dd class="mt-1 font-semibold text-slate-900" data-preview-unit></dd></div>
            <div><dt class="text-slate-500">Estimasi total HPP</dt><dd class="mt-1 font-semibold text-slate-900" data-preview-total></dd></div>
        </dl>
        @if ($entry->exists)
            <dl class="mt-3 grid gap-3 border-t border-[#d0ddd4] pt-3 text-sm sm:grid-cols-3" data-preview-correction-impact hidden>
                <div><dt class="text-slate-600">Dampak Bersih Stok Barang Terpilih</dt><dd class="mt-1 font-semibold text-slate-900" data-preview-stock-delta>-</dd></div>
                <div><dt class="text-slate-600">Proyeksi Stok Setelah Koreksi</dt><dd class="mt-1 font-semibold text-slate-900" data-preview-projected-stock>-</dd></div>
                <div><dt class="text-slate-600">Dampak Nilai Persediaan</dt><dd class="mt-1 font-semibold text-slate-900" data-preview-value-delta>-</dd></div>
            </dl>
        @endif
        <div class="mt-4 max-w-full overflow-x-auto rounded-lg border border-[#d0ddd4] bg-white">
            <table class="w-full text-sm">
                <caption class="sr-only">Rencana alokasi batch FIFO</caption>
                <thead class="bg-slate-50 text-left text-xs text-slate-500">
                    <tr>
                        <th class="whitespace-nowrap px-3 py-2">Batch Penerimaan</th>
                        <th class="whitespace-nowrap px-3 py-2">Tanggal Masuk</th>
                        <th class="whitespace-nowrap px-3 py-2 text-center">Jumlah</th>
                        <th class="whitespace-nowrap px-3 py-2 text-right">Harga per Unit</th>
                        <th class="whitespace-nowrap px-3 py-2 text-right">Subtotal HPP</th>
                    </tr>
                </thead>
                <tbody data-preview-allocations></tbody>
            </table>
        </div>
    </div>
</section>
