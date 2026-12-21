<div
    x-data="{
        loading: false,
        errorMessage: '',
        lastUrl: '',
        item: null,
        badgeClass(state) {
            if (state === 'empty' || state === 'anomaly') return 'bg-[#FEE2E2] text-[#991B1B]';
            if (state === 'low') return 'bg-[#FEF3C7] text-[#92400E]';
            return 'bg-[#DCFCE7] text-[#166534]';
        },
        async load(detail) {
            const url = detail?.url || this.lastUrl || '';
            if (!url) {
                this.errorMessage = '{{ __('Data persediaan tidak valid untuk dimuat.') }}';
                return;
            }
            this.lastUrl = url;
            this.loading = true;
            this.errorMessage = '';
            this.item = {
                inventory_id: detail?.id || '',
                item_name: detail?.name || '',
            };
            this.$dispatch('open-modal', 'persediaan-detail-viewer');

            try {
                const response = await fetch(url, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                if (!response.ok) {
                    const errBody = await response.json().catch(() => null);
                    throw new Error(errBody?.message || '{{ __('Gagal memuat detail persediaan. Silakan coba lagi.') }}');
                }
                this.item = await response.json();
            } catch (err) {
                this.errorMessage = err?.message || '{{ __('Gagal memuat detail persediaan.') }}';
            } finally {
                this.loading = false;
            }
        }
    }"
    @open-persediaan-detail.window="load($event.detail)"
>
    <x-modal name="persediaan-detail-viewer" maxWidth="4xl" focusable restore-focus>
        <section
            id="persediaan-detail-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="persediaan-detail-modal-title"
            class="p-6"
        >
            <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#e6ede8] text-[#284034]">
                        <x-lucide-package class="h-5 w-5" />
                    </span>
                    <div>
                        <h2 id="persediaan-detail-modal-title" class="text-xl font-semibold text-slate-900">{{ __('Detail Persediaan') }}</h2>
                        <p class="mt-0.5 text-sm text-slate-500">{{ __('Informasi stok dan nilai persediaan barang') }}</p>
                    </div>
                </div>
                <button
                    type="button"
                    x-on:click="$dispatch('close')"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]"
                    aria-label="{{ __('Tutup detail persediaan') }}"
                >
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </header>

            <div x-show="loading" class="flex flex-col items-center justify-center gap-3 py-12 text-sm text-slate-500">
                <span class="inline-block h-7 w-7 animate-spin rounded-full border-2 border-[#284034] border-t-transparent"></span>
                <span>{{ __('Memuat detail persediaan...') }}</span>
            </div>

            <div x-show="!loading && errorMessage" x-cloak class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                <p class="font-semibold">{{ __('Gagal Memuat Data') }}</p>
                <p class="mt-1" x-text="errorMessage"></p>
                <button
                    type="button"
                    @click="load({ url: lastUrl, id: item?.inventory_id, name: item?.item_name })"
                    class="mt-3 inline-flex h-9 items-center rounded-lg border border-rose-300 bg-white px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                >
                    {{ __('Coba Lagi') }}
                </button>
            </div>

            <div x-show="!loading && !errorMessage && item?.item_id" x-cloak class="mt-5 space-y-6">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Identitas Barang') }}</h3>
                    <dl class="mt-2.5 grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-sm sm:grid-cols-2 md:grid-cols-3">
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('ID Persediaan') }}</dt>
                            <dd class="mt-1 font-semibold text-slate-900" x-text="item?.inventory_id"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('ID Barang') }}</dt>
                            <dd class="mt-1 font-medium text-slate-900" x-text="item?.item_id"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('Status Stok') }}</dt>
                            <dd class="mt-1">
                                <span
                                    class="inline-flex items-center whitespace-nowrap rounded-[6px] px-[10px] py-[4px] text-[12px] font-semibold leading-none"
                                    :class="badgeClass(item?.stock_state)"
                                    x-text="item?.stock_status"
                                ></span>
                            </dd>
                        </div>
                        <div class="sm:col-span-2 md:col-span-1">
                            <dt class="text-xs text-slate-500">{{ __('Nama Barang') }}</dt>
                            <dd class="mt-1 break-words font-semibold text-slate-900" x-text="item?.item_name"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('Kategori Barang') }}</dt>
                            <dd class="mt-1 text-slate-800" x-text="item?.category"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('Satuan') }}</dt>
                            <dd class="mt-1 text-slate-800" x-text="item?.unit"></dd>
                        </div>
                    </dl>
                </div>

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Informasi Persediaan') }}</h3>
                    <dl class="mt-2.5 grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('Stok Tersedia') }}</dt>
                            <dd class="mt-1 text-base font-semibold" :class="(item?.stock ?? 0) < 0 ? 'text-rose-700' : 'text-slate-900'" x-text="(item ? Number(item.stock).toLocaleString('id-ID') : '0') + ' ' + (item?.unit || '')"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('Stok Minimum') }}</dt>
                            <dd class="mt-1 text-base font-medium text-slate-800" x-text="(item ? Number(item.minimum_stock).toLocaleString('id-ID') : '0') + ' ' + (item?.unit || '')"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('HPP Rata-rata Saldo') }}</dt>
                            <dd class="mt-1 text-base font-medium text-slate-800" x-text="item?.hpp_formatted"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('Nilai Persediaan') }}</dt>
                            <dd class="mt-1 text-base font-semibold text-[#284034]" x-text="item?.inventory_value_formatted"></dd>
                        </div>
                    </dl>
                </div>

                <div>
                    <h3 class="text-sm font-semibold text-slate-800">{{ __('Rincian Stok Penerimaan') }}</h3>

                    <template x-if="item?.batches && item.batches.length > 0">
                        <div class="mt-2.5 overflow-x-auto rounded-xl border border-slate-200">
                            <table class="min-w-full divide-y divide-slate-200 text-xs sm:text-sm">
                                <thead class="bg-slate-50 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                                    <tr>
                                        <th class="whitespace-nowrap px-3.5 py-3 text-center">{{ __('No') }}</th>
                                        <th class="whitespace-nowrap px-3.5 py-3">{{ __('ID Barang Masuk') }}</th>
                                        <th class="whitespace-nowrap px-3.5 py-3">{{ __('Tanggal Masuk') }}</th>
                                        <th class="whitespace-nowrap px-3.5 py-3 text-center">{{ __('Jumlah Masuk') }}</th>
                                        <th class="whitespace-nowrap px-3.5 py-3 text-center">{{ __('Sisa Stok') }}</th>
                                        <th class="whitespace-nowrap px-3.5 py-3 text-right">{{ __('Harga Perolehan per Unit') }}</th>
                                        <th class="whitespace-nowrap px-3.5 py-3 text-right">{{ __('Nilai Sisa') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
                                    <template x-for="(batch, idx) in item.batches" :key="batch.id || idx">
                                        <tr class="hover:bg-slate-50/70">
                                            <td class="whitespace-nowrap px-3.5 py-2.5 text-center text-slate-500" x-text="idx + 1"></td>
                                            <td class="whitespace-nowrap px-3.5 py-2.5 font-medium text-slate-900" x-text="batch.code"></td>
                                            <td class="whitespace-nowrap px-3.5 py-2.5 text-slate-600" x-text="batch.tanggal_masuk"></td>
                                            <td class="whitespace-nowrap px-3.5 py-2.5 text-center text-slate-600" x-text="Number(batch.jumlah_masuk).toLocaleString('id-ID')"></td>
                                            <td class="whitespace-nowrap px-3.5 py-2.5 text-center font-semibold text-slate-900" x-text="Number(batch.sisa_stok).toLocaleString('id-ID')"></td>
                                            <td class="whitespace-nowrap px-3.5 py-2.5 text-right text-slate-700" x-text="batch.harga_perolehan_formatted"></td>
                                            <td class="whitespace-nowrap px-3.5 py-2.5 text-right font-semibold text-slate-900" x-text="batch.nilai_sisa_formatted"></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold text-slate-900">
                                    <tr>
                                        <td colspan="4" class="px-3.5 py-2.5 text-right text-xs uppercase tracking-wide text-slate-600">{{ __('Total') }}</td>
                                        <td class="whitespace-nowrap px-3.5 py-2.5 text-center" x-text="(item ? Number(item.total_batch_remaining).toLocaleString('id-ID') : '0') + ' ' + (item?.unit || '')"></td>
                                        <td class="px-3.5 py-2.5"></td>
                                        <td class="whitespace-nowrap px-3.5 py-2.5 text-right text-[#284034]" x-text="item?.total_batch_value_formatted"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </template>

                    <template x-if="!item?.batches || item.batches.length === 0">
                        <div class="mt-2.5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
                            {{ __('Tidak ada stok penerimaan yang tersisa.') }}
                        </div>
                    </template>
                </div>
            </div>

            <footer class="mt-6 flex justify-end border-t border-slate-200 pt-4">
                <button
                    type="button"
                    x-on:click="$dispatch('close')"
                    class="inline-flex h-10 items-center justify-center rounded-xl bg-[#284034] px-5 text-sm font-semibold text-white transition hover:bg-[#1f3329] focus:outline-none focus:ring-2 focus:ring-[#508064]"
                >
                    {{ __('Tutup') }}
                </button>
            </footer>
        </section>
    </x-modal>
</div>
