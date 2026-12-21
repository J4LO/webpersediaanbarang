<div
    x-data="notificationDetailModal()"
    @open-notification-detail.window="openModal($event.detail)"
>
    <x-modal name="notification-detail-modal" maxWidth="lg" focusable restore-focus>
        <section
            id="notification-detail-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="notification-detail-title"
            class="flex max-h-[85vh] flex-col overflow-hidden"
        >
            <header class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-6 py-5">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" :class="badgeTone(item?.type)">
                        <x-lucide-package-x x-show="item?.type === 'out_of_stock'" class="h-5 w-5" />
                        <x-lucide-triangle-alert x-show="item?.type === 'low_stock'" class="h-5 w-5" />
                        <x-lucide-clock x-show="item?.type === 'aging_stock'" class="h-5 w-5" />
                        <x-lucide-undo-2 x-show="item?.type === 'transaction_cancelled'" class="h-5 w-5" />
                        <x-lucide-bell x-show="!['out_of_stock','low_stock','aging_stock','transaction_cancelled'].includes(item?.type)" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <h2 id="notification-detail-title" class="text-lg font-semibold text-slate-900" x-text="item?.title || '{{ __('Detail Notifikasi') }}'"></h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            <span x-text="item?.category_label || 'Notifikasi'"></span>
                            <template x-if="item?.created_datetime">
                                <span> &middot; <span x-text="item.created_datetime"></span></span>
                            </template>
                        </p>
                    </div>
                </div>
                <button type="button" x-on:click="$dispatch('close-modal', 'notification-detail-modal')" aria-label="{{ __('Tutup detail notifikasi') }}"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]">
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </header>

            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5 text-sm">
                <template x-if="loading">
                    <div class="flex items-center justify-center gap-2 py-8 text-slate-500">
                        <span class="h-4 w-4 animate-spin rounded-full border-2 border-[#284034] border-t-transparent"></span>
                        <span>{{ __('Memuat detail notifikasi...') }}</span>
                    </div>
                </template>

                <template x-if="!loading && error">
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-700" x-text="error"></div>
                </template>

                <template x-if="!loading && !error && item">
                    <div class="space-y-5">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-slate-700 leading-relaxed" x-text="item.message"></div>

                        <template x-if="item.type === 'aging_stock' && item.detail">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('ID Barang') }}</p>
                                    <p class="mt-1 font-semibold text-slate-900" x-text="item.detail.barang_id"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Nama Barang') }}</p>
                                    <p class="mt-1 font-medium text-slate-900" x-text="item.detail.barang_name"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('ID Barang Masuk') }}</p>
                                    <p class="mt-1 font-semibold text-slate-900" x-text="item.detail.kode_barang_masuk"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Tanggal Masuk') }}</p>
                                    <p class="mt-1 text-slate-900" x-text="item.detail.tanggal_masuk"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Sisa Stok Saat Notifikasi Dibuat') }}</p>
                                    <p class="mt-1 font-semibold text-slate-900" x-text="formatQty(item.detail.remaining_at_alert, item.detail.unit)"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Sisa Stok Batch Saat Ini') }}</p>
                                    <p class="mt-1 font-semibold text-[#284034]" x-text="formatQty(item.detail.current_remaining_stock, item.detail.unit)"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Umur Persediaan') }}</p>
                                    <p class="mt-1 text-slate-900" x-text="(item.detail.age_days ?? '-') + ' hari'"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Batas Umur Persediaan') }}</p>
                                    <p class="mt-1 text-slate-900" x-text="(item.detail.threshold_days ?? '-') + ' hari'"></p>
                                </div>
                                <div class="sm:col-span-2">
                                    <p class="text-xs font-medium text-slate-500">{{ __('Kondisi Peringatan Saat Ini') }}</p>
                                    <div class="mt-1">
                                        <span
                                            class="inline-flex items-center rounded-[6px] px-2.5 py-1 text-xs font-semibold"
                                            :class="item.detail.is_episode_active ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                                            x-text="item.detail.episode_status"
                                        ></span>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <template x-if="['low_stock', 'out_of_stock'].includes(item.type) && item.detail">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('ID Barang') }}</p>
                                    <p class="mt-1 font-semibold text-slate-900" x-text="item.detail.barang_id"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Nama Barang') }}</p>
                                    <p class="mt-1 font-medium text-slate-900" x-text="item.detail.barang_name"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Stok Saat Notifikasi Dibuat') }}</p>
                                    <p class="mt-1 text-slate-900" x-text="formatQty(item.detail.stock_at_alert, item.detail.unit)"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Stok Aktual Saat Ini') }}</p>
                                    <p class="mt-1 font-semibold text-[#284034]" x-text="formatQty(item.detail.current_item_stock, item.detail.unit)"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Stok Minimum') }}</p>
                                    <p class="mt-1 text-slate-900" x-text="formatQty(item.detail.minimum_stock, item.detail.unit)"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Kondisi Peringatan Saat Ini') }}</p>
                                    <div class="mt-1">
                                        <span
                                            class="inline-flex items-center rounded-[6px] px-2.5 py-1 text-xs font-semibold"
                                            :class="item.detail.is_episode_active ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-800'"
                                            x-text="item.detail.episode_status"
                                        ></span>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <template x-if="item.type === 'transaction_cancelled' && item.detail">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Jenis Transaksi') }}</p>
                                    <p class="mt-1 text-slate-900" x-text="item.detail.direction_label"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('ID Transaksi') }}</p>
                                    <p class="mt-1 font-semibold text-slate-900" x-text="item.detail.transaction_code"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Barang') }}</p>
                                    <p class="mt-1 text-slate-900" x-text="item.detail.barang_name + ' (' + item.detail.barang_id + ')'"></p>
                                </div>
                                <div>
                                    <p class="text-xs font-medium text-slate-500">{{ __('Jumlah Perubahan Stok') }}</p>
                                    <p class="mt-1 font-semibold text-slate-900" x-text="formatQty(item.detail.quantity, item.detail.unit)"></p>
                                </div>
                                <template x-if="item.detail.cancelled_by">
                                    <div>
                                        <p class="text-xs font-medium text-slate-500">{{ __('Dibatalkan Oleh') }}</p>
                                        <p class="mt-1 text-slate-900" x-text="item.detail.cancelled_by"></p>
                                    </div>
                                </template>
                                <template x-if="item.detail.cancel_reason">
                                    <div class="sm:col-span-2">
                                        <p class="text-xs font-medium text-slate-500">{{ __('Alasan Pembatalan') }}</p>
                                        <p class="mt-1 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-slate-700" x-text="item.detail.cancel_reason"></p>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-6 py-4">
                <template x-if="item?.detail?.transaction_url">
                    <a :href="item.detail.transaction_url"
                        class="inline-flex h-10 items-center justify-center rounded-xl border border-[#d0ddd4] bg-white px-4 text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8]">
                        {{ __('Lihat Transaksi') }}
                    </a>
                </template>
                <template x-if="item?.action_url">
                    <a :href="item.action_url"
                        class="inline-flex h-10 items-center justify-center rounded-xl border border-[#284034] bg-white px-4 text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8]"
                        x-text="item.action_label || '{{ __('Buka Halaman') }}'">
                    </a>
                </template>
                <button type="button" x-on:click="$dispatch('close-modal', 'notification-detail-modal')"
                    class="inline-flex h-10 items-center justify-center rounded-xl bg-[#284034] px-5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                    {{ __('Tutup') }}
                </button>
            </footer>
        </section>
    </x-modal>
</div>

<script>
function notificationDetailModal() {
    return {
        loading: false,
        error: null,
        item: null,
        async openModal(payload) {
            this.error = null;
            this.item = payload?.prefill || null;
            this.loading = true;
            window.dispatchEvent(new CustomEvent('open-modal', { detail: 'notification-detail-modal' }));
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.content;
                const response = await fetch(`/notifications/${payload.id}/read`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf || '',
                        'Accept': 'application/json',
                    },
                });
                if (!response.ok) {
                    throw new Error('Gagal memuat detail notifikasi.');
                }
                const data = await response.json();
                this.item = data.notification;
                window.dispatchEvent(new CustomEvent('notifications-synced', {
                    detail: { readId: payload.id, unread: data.unread },
                }));
            } catch (e) {
                this.error = e.message || 'Terjadi kesalahan saat membuka detail notifikasi.';
            } finally {
                this.loading = false;
            }
        },
        formatQty(val, unit) {
            if (val === null || val === undefined) return '-';
            return Number(val).toLocaleString('id-ID') + (unit ? ' ' + unit : ' unit');
        },
        badgeTone(type) {
            return {
                out_of_stock: 'bg-rose-100 text-rose-700',
                low_stock: 'bg-amber-100 text-amber-800',
                aging_stock: 'bg-orange-100 text-orange-700',
                transaction_cancelled: 'bg-blue-100 text-blue-700',
            }[type] || 'bg-slate-100 text-slate-600';
        },
    };
}
</script>
