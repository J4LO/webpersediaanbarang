<div
    x-data="{
        loading: false,
        errorMessage: '',
        lastUrl: '',
        supplier: null,
        async load(detail) {
            const url = detail?.url || this.lastUrl || '';
            if (!url) {
                this.errorMessage = '{{ __('Data supplier tidak valid untuk dimuat.') }}';
                return;
            }
            this.lastUrl = url;
            this.loading = true;
            this.errorMessage = '';
            this.supplier = {
                id: detail?.id || '',
                name: detail?.name || '',
            };
            this.$dispatch('open-modal', 'supplier-detail-viewer');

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
                    throw new Error(errBody?.message || '{{ __('Gagal memuat detail supplier. Silakan coba lagi.') }}');
                }
                this.supplier = await response.json();
            } catch (err) {
                this.errorMessage = err?.message || '{{ __('Gagal memuat detail supplier.') }}';
            } finally {
                this.loading = false;
            }
        }
    }"
    @open-supplier-detail.window="load($event.detail)"
>
    <x-modal name="supplier-detail-viewer" maxWidth="2xl" focusable restore-focus>
        <section
            id="supplier-detail-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="supplier-detail-modal-title"
            class="p-6"
        >
            <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                <div>
                    <h2 id="supplier-detail-modal-title" class="text-xl font-semibold text-slate-900">{{ __('Detail Supplier') }}</h2>
                    <p class="mt-1 text-sm text-slate-500" x-text="supplier ? (supplier.id + ' \u2014 ' + supplier.name) : ''"></p>
                </div>
                <button
                    type="button"
                    x-on:click="$dispatch('close')"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]"
                    aria-label="{{ __('Tutup detail supplier') }}"
                >
                    <x-lucide-x class="h-4 w-4" />
                </button>
            </header>

            <div x-show="loading" class="flex flex-col items-center justify-center gap-3 py-10 text-sm text-slate-500">
                <span class="inline-block h-7 w-7 animate-spin rounded-full border-2 border-[#284034] border-t-transparent"></span>
                <span>{{ __('Memuat detail supplier...') }}</span>
            </div>

            <div x-show="!loading && errorMessage" x-cloak class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                <p class="font-semibold">{{ __('Gagal Memuat Data') }}</p>
                <p class="mt-1" x-text="errorMessage"></p>
                <button
                    type="button"
                    @click="load({ url: lastUrl, id: supplier?.id, name: supplier?.name })"
                    class="mt-3 inline-flex h-9 items-center rounded-lg border border-rose-300 bg-white px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                >
                    {{ __('Coba Lagi') }}
                </button>
            </div>

            <div x-show="!loading && !errorMessage && supplier?.email" x-cloak class="mt-5 space-y-5">
                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('ID Supplier') }}</dt>
                        <dd class="mt-1 font-semibold text-slate-900" x-text="supplier?.id"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('Status Supplier') }}</dt>
                        <dd class="mt-1">
                            <span
                                class="inline-flex items-center whitespace-nowrap rounded-[6px] px-[10px] py-[4px] text-[12px] font-semibold leading-none"
                                :class="supplier?.is_active ? 'bg-[#DCFCE7] text-[#166534]' : 'bg-[#F1F5F9] text-[#64748B]'"
                                x-text="supplier?.status_label"
                            ></span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('Nama Supplier') }}</dt>
                        <dd class="mt-1 break-words font-medium text-slate-900" x-text="supplier?.name"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('Nama Kontak') }}</dt>
                        <dd class="mt-1 break-words text-slate-900" x-text="supplier?.contact_name"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('Email') }}</dt>
                        <dd class="mt-1 break-all text-slate-900" x-text="supplier?.email"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ __('No. Telepon') }}</dt>
                        <dd class="mt-1 text-slate-900" x-text="supplier?.phone"></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500">{{ __('Alamat Lengkap') }}</dt>
                        <dd class="mt-1 break-words text-slate-900" x-text="supplier?.address"></dd>
                    </div>
                </dl>

                <template x-if="supplier?.deactivated_at">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                        <h3 class="font-semibold text-slate-800">{{ __('Informasi Penonaktifan Terakhir') }}</h3>
                        <dl class="mt-2.5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs text-slate-500">{{ __('Dinonaktifkan Oleh') }}</dt>
                                <dd class="font-medium text-slate-900" x-text="supplier?.deactivated_by_name || '-'"></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">{{ __('Waktu Penonaktifan') }}</dt>
                                <dd class="font-medium text-slate-900" x-text="supplier?.deactivated_at || '-'"></dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500">{{ __('Alasan Penonaktifan') }}</dt>
                                <dd class="break-words font-medium text-slate-900" x-text="supplier?.deactivation_reason || '-'"></dd>
                            </div>
                        </dl>
                    </div>
                </template>

                <template x-if="supplier?.reactivated_at">
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-sm">
                        <h3 class="font-semibold text-emerald-900">{{ __('Informasi Pengaktifan Kembali Terakhir') }}</h3>
                        <dl class="mt-2.5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs text-emerald-700">{{ __('Diaktifkan Oleh') }}</dt>
                                <dd class="font-medium text-emerald-950" x-text="supplier?.reactivated_by_name || '-'"></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-emerald-700">{{ __('Waktu Pengaktifan') }}</dt>
                                <dd class="font-medium text-emerald-950" x-text="supplier?.reactivated_at || '-'"></dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-emerald-700">{{ __('Alasan Pengaktifan') }}</dt>
                                <dd class="break-words font-medium text-emerald-950" x-text="supplier?.reactivation_reason || '-'"></dd>
                            </div>
                        </dl>
                    </div>
                </template>

                <template x-if="supplier?.audit_trails && supplier.audit_trails.length > 0">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-800">{{ __('Riwayat Perubahan & Status Master Supplier') }}</h3>
                        <div class="mt-2.5 space-y-2">
                            <template x-for="(trail, idx) in supplier.audit_trails" :key="idx">
                                <div class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-semibold text-[#284034]" x-text="trail.action"></span>
                                        <span class="text-slate-500" x-text="(trail.created_at || '') + ' \u2022 ' + (trail.user_name || 'Sistem')"></span>
                                    </div>
                                    <p x-show="trail.reason" class="mt-1 break-words text-slate-600" x-text="trail.reason"></p>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <div class="mt-6 flex justify-end border-t border-slate-200 pt-4">
                <button
                    type="button"
                    x-on:click="$dispatch('close')"
                    class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                    {{ __('Tutup') }}
                </button>
            </div>
        </section>
    </x-modal>
</div>
