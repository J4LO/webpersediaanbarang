<div
    x-data="notificationDetailModal()"
    @open-notification-detail.window="openModal($event.detail)"
>
    <x-modal name="notification-detail-modal" maxWidth="notif" focusable restore-focus>
        <section
            id="notification-detail-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="notification-detail-title"
            class="flex max-h-[85vh] flex-col overflow-hidden"
        >
            <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl" :class="headerIconTone(item)">
                        <x-lucide-package-x x-show="item?.type === 'out_of_stock'" class="h-5 w-5" />
                        <x-lucide-triangle-alert x-show="item?.type === 'low_stock'" class="h-5 w-5" />
                        <x-lucide-clock x-show="item?.type === 'aging_stock'" class="h-5 w-5" />
                        <x-lucide-undo-2 x-show="item?.type === 'transaction_cancelled'" class="h-5 w-5" />
                        <x-lucide-package-plus x-show="item?.type === 'stock_in'" class="h-5 w-5" />
                        <x-lucide-package-minus x-show="item?.type === 'stock_out'" class="h-5 w-5" />
                        <x-lucide-bell x-show="!['out_of_stock','low_stock','aging_stock','transaction_cancelled','stock_in','stock_out'].includes(item?.type)" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <h2 id="notification-detail-title" class="truncate text-[18px] font-semibold leading-snug text-slate-900" x-text="item?.title || '{{ __('Detail Notifikasi') }}'"></h2>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="item?.created_datetime || ''"></p>
                    </div>
                </div>
                <button
                    type="button"
                    x-on:click="$dispatch('close-modal', 'notification-detail-modal')"
                    aria-label="{{ __('Tutup detail notifikasi') }}"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 focus:outline-none focus:ring-2 focus:ring-[#508064]"
                >
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </header>

            <div class="min-h-0 flex-1 overflow-y-auto p-5 text-[13.5px]">
                <template x-if="loading">
                    <div class="flex items-center justify-center gap-2 py-8 text-sm text-slate-500">
                        <span class="h-4 w-4 animate-spin rounded-full border-2 border-[#284034] border-t-transparent"></span>
                        <span>{{ __('Memuat detail notifikasi...') }}</span>
                    </div>
                </template>

                <template x-if="!loading && error">
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" x-text="error"></div>
                </template>

                <template x-if="!loading && !error && item">
                    <div class="space-y-3.5">
                        {{-- Persediaan Habis & Persediaan Menipis --}}
                        <template x-if="['low_stock', 'out_of_stock'].includes(item.type) && item.detail">
                            <div class="space-y-3.5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="break-words text-sm font-semibold leading-snug text-slate-900" x-text="item.detail.barang_name"></p>
                                        <p class="mt-0.5 text-xs font-medium text-slate-500" x-text="item.detail.barang_id"></p>
                                    </div>
                                    <span
                                        class="inline-flex shrink-0 items-center whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold"
                                        :class="conditionBadgeClass(item.detail.stock_condition)"
                                        x-text="item.detail.stock_condition_label"
                                    ></span>
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div class="rounded-xl border p-3.5" :class="stockCardClass(item.detail.stock_condition)">
                                        <p class="text-xs font-medium text-slate-600">{{ __('Stok Saat Ini') }}</p>
                                        <p class="mt-1 text-2xl font-bold leading-tight tabular-nums" :class="stockNumberClass(item.detail.stock_condition)" x-text="item.detail.stock_label"></p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200/80 bg-slate-50 p-3.5">
                                        <p class="text-xs font-medium text-slate-500">{{ __('Stok Minimum') }}</p>
                                        <p class="mt-1 text-2xl font-bold leading-tight tabular-nums text-[#284034]" x-text="item.detail.minimum_stock_label"></p>
                                    </div>
                                </div>

                                <div class="rounded-xl border px-3.5 py-2.5 text-[13px] font-medium leading-relaxed" :class="adviceBoxClass(item.detail.advice_tone)" x-text="item.detail.advice_text"></div>

                                <template x-if="item.detail.show_alert_history && item.detail.stock_at_alert_label">
                                    <p class="text-xs text-slate-500">
                                        {{ __('Stok saat notifikasi dibuat:') }}
                                        <span class="font-medium text-slate-700" x-text="item.detail.stock_at_alert_label"></span>
                                    </p>
                                </template>
                            </div>
                        </template>

                        {{-- Persediaan Lama (FIFO Aging Batch) --}}
                        <template x-if="item.type === 'aging_stock' && item.detail">
                            <div class="space-y-3.5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="break-words text-sm font-semibold leading-snug text-slate-900" x-text="item.detail.barang_name"></p>
                                        <p class="mt-0.5 text-xs font-medium text-slate-500" x-text="item.detail.barang_id"></p>
                                    </div>
                                    <span
                                        class="inline-flex shrink-0 items-center whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold"
                                        :class="conditionBadgeClass(item.detail.stock_condition)"
                                        x-text="item.detail.stock_condition_label"
                                    ></span>
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div class="rounded-xl border p-3.5" :class="stockCardClass(item.detail.stock_condition)">
                                        <p class="text-xs font-medium text-slate-600">{{ __('Sisa Stok Batch') }}</p>
                                        <p class="mt-1 text-2xl font-bold leading-tight tabular-nums" :class="stockNumberClass(item.detail.stock_condition)" x-text="item.detail.current_remaining_label"></p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200/80 bg-slate-50 p-3.5">
                                        <p class="text-xs font-medium text-slate-500">{{ __('Umur Batch') }}</p>
                                        <p class="mt-1 text-2xl font-bold leading-tight tabular-nums text-[#284034]" x-text="item.detail.age_days_label"></p>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5 text-[13px]">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-slate-500">{{ __('Batch:') }}</span>
                                        <template x-if="item.detail.transaction_url">
                                            <a :href="item.detail.transaction_url" class="font-semibold text-[#284034] hover:underline" x-text="item.detail.kode_barang_masuk"></a>
                                        </template>
                                        <template x-if="!item.detail.transaction_url">
                                            <span class="font-semibold text-slate-900" x-text="item.detail.kode_barang_masuk"></span>
                                        </template>
                                    </div>
                                    <div class="text-slate-600">
                                        <span class="text-slate-500">{{ __('Tgl Masuk:') }}</span>
                                        <span class="font-medium text-slate-900" x-text="item.detail.tanggal_masuk"></span>
                                    </div>
                                </div>

                                <div class="rounded-xl border px-3.5 py-2.5 text-[13px] font-medium leading-relaxed" :class="adviceBoxClass(item.detail.advice_tone)" x-text="item.detail.advice_text"></div>

                                <template x-if="item.detail.show_alert_history && item.detail.remaining_at_alert_label">
                                    <p class="text-xs text-slate-500">
                                        {{ __('Sisa batch saat notifikasi dibuat:') }}
                                        <span class="font-medium text-slate-700" x-text="item.detail.remaining_at_alert_label"></span>
                                    </p>
                                </template>
                            </div>
                        </template>

                        {{-- Transaksi Dibatalkan & Arsip Barang Masuk / Keluar --}}
                        <template x-if="['transaction_cancelled', 'stock_in', 'stock_out'].includes(item.type) && item.detail">
                            <div class="space-y-3.5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="break-words text-sm font-semibold leading-snug text-slate-900" x-text="item.detail.barang_name"></p>
                                        <p class="mt-0.5 text-xs font-medium text-slate-500" x-text="item.detail.barang_id"></p>
                                    </div>
                                    <span
                                        class="inline-flex shrink-0 items-center whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold"
                                        :class="txBadgeClass(item.detail.tx_status_tone)"
                                        x-text="item.detail.tx_status_label"
                                    ></span>
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div class="rounded-xl border p-3.5" :class="txDirectionCardClass(item.detail.tx_tone)">
                                        <p class="text-xs font-medium text-slate-600">{{ __('ID Transaksi') }}</p>
                                        <p class="mt-1 break-all text-lg font-bold leading-snug text-slate-900" x-text="item.detail.transaction_code"></p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200/80 bg-slate-50 p-3.5">
                                        <p class="text-xs font-medium text-slate-500" x-text="item.detail.quantity_label_title || '{{ __('Jumlah') }}'"></p>
                                        <p class="mt-1 text-2xl font-bold leading-tight tabular-nums text-[#284034]" x-text="item.detail.quantity_display"></p>
                                    </div>
                                </div>

                                <template x-if="item.detail.cancel_reason || item.detail.cancelled_by">
                                    <div class="rounded-xl border border-rose-200/70 bg-rose-50/70 px-3.5 py-2.5 text-[13px] leading-relaxed text-rose-900">
                                        <template x-if="item.detail.cancelled_by">
                                            <p><span class="font-semibold">{{ __('Dibatalkan oleh:') }}</span> <span x-text="item.detail.cancelled_by"></span></p>
                                        </template>
                                        <template x-if="item.detail.cancel_reason">
                                            <p class="mt-0.5"><span class="font-semibold">{{ __('Alasan:') }}</span> <span x-text="item.detail.cancel_reason"></span></p>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>

                        {{-- Fallback jika tipe informasi umum --}}
                        <template x-if="!['low_stock', 'out_of_stock', 'aging_stock', 'transaction_cancelled', 'stock_in', 'stock_out'].includes(item.type)">
                            <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-[13px] leading-relaxed text-slate-700" x-text="item.message"></div>
                        </template>
                    </div>
                </template>
            </div>

            <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 px-5 py-3.5">
                <button
                    type="button"
                    x-on:click="$dispatch('close-modal', 'notification-detail-modal')"
                    class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-[#508064]"
                >
                    {{ __('Tutup') }}
                </button>
                <template x-if="item?.action_url">
                    <a
                        :href="item.action_url"
                        x-on:click="handleActionClick($event, item.action_url)"
                        class="inline-flex h-10 items-center justify-center rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white transition hover:bg-[#1f3329] focus:outline-none focus:ring-2 focus:ring-[#508064] focus:ring-offset-1"
                        x-text="item.action_label || '{{ __('Buka Halaman') }}'"
                    ></a>
                </template>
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
            window.dispatchEvent(new CustomEvent('close-modal', { detail: 'persediaan-detail-modal' }));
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
        handleActionClick(event, url) {
            if (!url) return;
            try {
                const target = new URL(url, window.location.origin);
                const current = new URL(window.location.href);
                if (target.pathname === current.pathname && (target.searchParams.get('q') || '') === (current.searchParams.get('q') || '')) {
                    event.preventDefault();
                    window.dispatchEvent(new CustomEvent('close-modal', { detail: 'notification-detail-modal' }));
                }
            } catch (e) {}
        },
        headerIconTone(item) {
            const type = item?.type;
            if (type === 'out_of_stock') return 'bg-rose-50 text-rose-600';
            if (type === 'low_stock') return 'bg-amber-50 text-amber-600';
            if (type === 'aging_stock') return 'bg-orange-50 text-orange-600';
            if (type === 'stock_in') return 'bg-emerald-50 text-emerald-700';
            if (type === 'stock_out') return 'bg-amber-50 text-amber-700';
            if (type === 'transaction_cancelled') {
                return item?.detail?.tx_tone === 'out' ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-600';
            }
            return 'bg-slate-100 text-slate-600';
        },
        conditionBadgeClass(condition) {
            return {
                empty: 'bg-rose-100 text-rose-700',
                low: 'bg-amber-100 text-amber-800',
                aging: 'bg-orange-100 text-orange-700',
                safe: 'bg-emerald-100 text-emerald-800',
                neutral: 'bg-slate-100 text-slate-600',
            }[condition] || 'bg-slate-100 text-slate-700';
        },
        stockCardClass(condition) {
            return {
                empty: 'border-rose-200/80 bg-rose-50/90',
                low: 'border-amber-200/80 bg-amber-50/90',
                aging: 'border-orange-200/80 bg-orange-50/80',
                safe: 'border-emerald-200/80 bg-emerald-50/80',
                neutral: 'border-slate-200/80 bg-slate-50',
            }[condition] || 'border-slate-200/80 bg-slate-50';
        },
        stockNumberClass(condition) {
            return {
                empty: 'text-[#DC2626]',
                low: 'text-[#B45309]',
                aging: 'text-[#C2410C]',
                safe: 'text-[#166534]',
                neutral: 'text-slate-700',
            }[condition] || 'text-slate-900';
        },
        adviceBoxClass(tone) {
            return {
                danger: 'border-rose-200/70 bg-rose-50/70 text-rose-800',
                warning: 'border-amber-200/70 bg-amber-50/80 text-amber-900',
                safe: 'border-emerald-200/70 bg-emerald-50/70 text-emerald-800',
                neutral: 'border-slate-200 bg-slate-50 text-slate-700',
            }[tone] || 'border-slate-200 bg-slate-50 text-slate-700';
        },
        txBadgeClass(tone) {
            return {
                danger: 'bg-rose-100 text-rose-700',
                warning: 'bg-amber-100 text-amber-800',
                safe: 'bg-emerald-100 text-emerald-800',
                neutral: 'bg-slate-100 text-slate-600',
            }[tone] || 'bg-slate-100 text-slate-700';
        },
        txDirectionCardClass(txTone) {
            if (txTone === 'in') return 'border-emerald-200/80 bg-emerald-50/70';
            if (txTone === 'out') return 'border-amber-200/80 bg-amber-50/70';
            return 'border-slate-200/80 bg-slate-50';
        },
    };
}
</script>
