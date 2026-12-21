<div
    x-data="{
        show: false,
        loading: false,
        errorMessage: '',
        title: '',
        code: '',
        meta: '',
        imageSrc: '',
        blobUrl: null,
        revokeBlob() {
            if (this.blobUrl) {
                URL.revokeObjectURL(this.blobUrl);
                this.blobUrl = null;
            }
        },
        close() {
            this.show = false;
            this.loading = false;
            this.errorMessage = '';
            this.imageSrc = '';
            this.revokeBlob();
            document.body.classList.remove('overflow-y-hidden');
            setTimeout(() => { delete document.body.dataset.evidencePreviewOpen; }, 0);
        },
        async open(detail) {
            this.revokeBlob();
            this.title = detail?.title || '{{ __('Bukti Transaksi') }}';
            this.code = detail?.code || '';
            this.meta = detail?.meta || '';
            this.errorMessage = '';
            this.imageSrc = '';
            this.loading = true;
            document.body.dataset.evidencePreviewOpen = '1';
            this.show = true;
            document.body.classList.add('overflow-y-hidden');

            const targetUrl = detail?.url || '';
            if (!targetUrl) {
                this.loading = false;
                this.errorMessage = '{{ __('Belum ada bukti transaksi.') }}';
                return;
            }

            if (detail?.isLocal) {
                this.imageSrc = targetUrl;
                return;
            }

            try {
                const response = await fetch(targetUrl, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });

                if (!response.ok) {
                    let message = '';
                    try {
                        const data = await response.json();
                        message = data?.message || '';
                    } catch (_) {}

                    if (response.status === 404) {
                        this.errorMessage = message || '{{ __('File bukti transaksi tidak ditemukan.') }}';
                    } else if (response.status === 403 || response.status === 401) {
                        this.errorMessage = message || '{{ __('Anda tidak memiliki hak akses untuk melihat bukti transaksi ini.') }}';
                    } else {
                        this.errorMessage = '{{ __('Gambar bukti transaksi gagal dimuat.') }}';
                    }
                    this.loading = false;
                    return;
                }

                const blob = await response.blob();
                if (!blob || blob.size === 0) {
                    this.errorMessage = '{{ __('File bukti transaksi tidak ditemukan.') }}';
                    this.loading = false;
                    return;
                }

                this.blobUrl = URL.createObjectURL(blob);
                this.imageSrc = this.blobUrl;
            } catch (_) {
                this.errorMessage = '{{ __('Gambar bukti transaksi gagal dimuat. Periksa koneksi lalu coba lagi.') }}';
                this.loading = false;
            }
        },
        onImgError() {
            if (!this.show) return;
            this.loading = false;
            if (!this.errorMessage) {
                this.errorMessage = '{{ __('Gambar bukti transaksi gagal dimuat.') }}';
            }
        }
    }"
    x-on:open-bukti-modal.window="open($event.detail)"
    x-on:keydown.escape.window="if (show) close()"
>
    <template x-teleport="body">
        <div
            x-ref="evidenceDialogRoot"
            x-show="show"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="evidence-preview-modal-title"
            class="fixed inset-0 z-[70] flex items-center justify-center p-4 sm:p-6"
            style="display: none;"
        >
    <div
        x-show="show"
        x-on:click="close()"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-[1px]"
    ></div>

    <div
        x-show="show"
        x-on:click.stop
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="relative z-10 flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
    >
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 bg-[#284034] px-6 py-4 text-white">
            <div class="min-w-0">
                <h2 id="evidence-preview-modal-title" class="text-base font-semibold tracking-tight" x-text="title"></h2>
                <p class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-200">
                    <span x-show="code" class="rounded bg-[#d8a858]/20 px-2 py-0.5 font-semibold text-[#f3d499]" x-text="code"></span>
                    <span x-show="meta" class="truncate" x-text="meta"></span>
                </p>
            </div>
            <button
                type="button"
                x-on:click="close()"
                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-200 transition hover:bg-white/10 hover:text-white focus:outline-none focus:ring-2 focus:ring-[#d8a858]"
                aria-label="{{ __('Tutup preview bukti') }}"
            >
                <x-lucide-x class="h-4 w-4" />
            </button>
        </header>

        <div class="flex min-h-[240px] flex-1 items-center justify-center overflow-auto bg-slate-50 p-4 sm:p-6">
            <div x-show="loading" class="flex flex-col items-center gap-3 py-10 text-center text-slate-600" role="status">
                <span class="h-8 w-8 animate-spin rounded-full border-4 border-[#d0ddd4] border-t-[#284034]"></span>
                <p class="text-sm font-medium">{{ __('Memuat gambar bukti transaksi...') }}</p>
            </div>

            <div x-show="!loading && errorMessage" x-cloak class="w-full max-w-md rounded-xl border border-rose-200 bg-rose-50 p-5 text-center" role="alert">
                <x-lucide-ban class="mx-auto h-8 w-8 text-rose-500" />
                <p class="mt-2 text-sm font-semibold text-rose-800" x-text="errorMessage"></p>
            </div>

            <img
                x-show="imageSrc && !errorMessage"
                x-bind:class="loading ? 'hidden' : 'mx-auto max-h-[68vh] w-auto max-w-full rounded-xl border border-slate-200 bg-white object-contain shadow-sm'"
                :src="imageSrc"
                :alt="title"
                x-on:load="loading = false"
                x-on:error="onImgError()"
            />
        </div>

        <footer class="flex items-center justify-end border-t border-slate-200 bg-white px-6 py-3.5">
            <x-secondary-button type="button" x-on:click="close()">{{ __('Tutup') }}</x-secondary-button>
        </footer>
    </div>
        </div>
    </template>
</div>
