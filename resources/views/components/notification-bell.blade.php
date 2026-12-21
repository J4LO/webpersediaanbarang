<div
    class="relative z-50"
    x-data="notificationBell()"
    @keydown.escape.window="open = false"
    @click.outside="open = false"
    @notifications-synced.window="syncFromEvent($event.detail)"
>
    <button
        type="button"
        @click="toggle()"
        aria-label="{{ __('Notifikasi') }}"
        title="{{ __('Notifikasi') }}"
        :aria-expanded="open"
        class="relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-[#284034] shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-[#508064]"
    >
        <x-lucide-bell class="h-5 w-5" />
        <span
            x-cloak
            x-show="unread > 0"
            x-text="unread > 99 ? '99+' : unread"
            class="absolute -right-1.5 -top-1.5 min-w-5 rounded-full bg-red-600 px-1 text-center text-[10px] font-bold leading-5 text-white shadow-sm"
        ></span>
    </button>

    <section
        x-cloak
        x-show="open"
        x-transition
        class="absolute right-0 top-12 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
        role="dialog"
        aria-label="{{ __('Notifikasi Terbaru') }}"
    >
        <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3.5">
            <div class="flex items-center gap-2">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Notifikasi') }}</h2>
                <span
                    x-cloak
                    x-show="unread > 0"
                    x-text="unread > 99 ? '99+' : unread"
                    class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-[#d8a858] px-1.5 text-[11px] font-bold text-[#1f3329]"
                ></span>
            </div>
            <button
                type="button"
                @click="markAll()"
                x-show="unread > 0"
                class="text-xs font-semibold text-[#284034] transition hover:underline"
            >
                {{ __('Tandai semua dibaca') }}
            </button>
        </header>

        <div class="max-h-[24rem] divide-y divide-slate-100 overflow-y-auto" aria-live="polite">
            <template x-if="loading">
                <p class="p-6 text-center text-sm text-slate-500">{{ __('Memuat notifikasi...') }}</p>
            </template>

            <template x-if="error">
                <p class="p-6 text-center text-sm text-rose-600">
                    {{ __('Gagal memuat notifikasi.') }}
                    <button type="button" @click="load()" class="font-semibold underline">{{ __('Coba lagi') }}</button>
                </p>
            </template>

            <template x-if="!loading && !error && items.length === 0">
                <div class="p-8 text-center">
                    <x-lucide-bell class="mx-auto mb-2 h-7 w-7 text-slate-400" />
                    <p class="text-sm font-medium text-slate-800">{{ __('Belum ada notifikasi') }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Peringatan stok dan pembatalan akan muncul di sini.') }}</p>
                </div>
            </template>

            <template x-for="item in items" :key="item.id">
                <button
                    type="button"
                    @click="visit(item)"
                    class="flex w-full items-start gap-3 px-4 py-3.5 text-left transition hover:bg-slate-50"
                    :class="item.read_at ? 'bg-white' : 'bg-[#f4f8f5]'"
                >
                    <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" :class="tone(item.type)">
                        <x-lucide-package-x x-show="item.type === 'out_of_stock'" class="h-4 w-4" />
                        <x-lucide-triangle-alert x-show="item.type === 'low_stock'" class="h-4 w-4" />
                        <x-lucide-clock x-show="item.type === 'aging_stock'" class="h-4 w-4" />
                        <x-lucide-undo-2 x-show="item.type === 'transaction_cancelled'" class="h-4 w-4" />
                        <x-lucide-bell x-show="!['out_of_stock','low_stock','aging_stock','transaction_cancelled'].includes(item.type)" class="h-4 w-4" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-start justify-between gap-2">
                            <strong class="text-sm font-semibold text-slate-900" x-text="item.title"></strong>
                            <span x-show="!item.read_at" class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-[#284034]"></span>
                        </span>
                        <span class="mt-0.5 line-clamp-2 block text-xs leading-relaxed text-slate-600" x-text="item.message"></span>
                        <span class="mt-1 block text-[11px] text-slate-400" x-text="item.created_human"></span>
                    </span>
                </button>
            </template>
        </div>

        <a
            href="{{ route('notifications.index') }}"
            class="block border-t border-slate-200 px-4 py-3 text-center text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8]"
        >
            {{ __('Lihat Semua Notifikasi') }}
        </a>
    </section>
</div>

<script>
function notificationBell() {
    return {
        open: false,
        unread: 0,
        items: [],
        loading: false,
        error: false,
        timer: null,
        async init() {
            await this.load();
            this.timer = setInterval(() => {
                if (!document.hidden) this.load();
            }, 30000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) this.load();
            });
        },
        async load() {
            this.loading = this.items.length === 0;
            this.error = false;
            try {
                const r = await fetch('{{ route('notifications.feed') }}', {
                    headers: { Accept: 'application/json' },
                });
                if (!r.ok) throw Error();
                const d = await r.json();
                this.unread = d.unread;
                this.items = d.notifications;
            } catch (e) {
                this.error = true;
            } finally {
                this.loading = false;
            }
        },
        async toggle() {
            this.open = !this.open;
            if (this.open) await this.load();
        },
        async markAll() {
            try {
                const r = await fetch('{{ route('notifications.read-all') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        Accept: 'application/json',
                    },
                });
                if (!r.ok) throw Error();
                this.unread = 0;
                this.items = this.items.map((i) => ({ ...i, read_at: new Date().toISOString() }));
                window.dispatchEvent(new CustomEvent('notifications-synced', { detail: { markAll: true, unread: 0 } }));
            } catch (e) {
                this.error = true;
            }
        },
        visit(item) {
            this.open = false;
            window.dispatchEvent(new CustomEvent('open-notification-detail', {
                detail: { id: item.id, prefill: item },
            }));
        },
        syncFromEvent(detail) {
            if (detail?.unread !== undefined) {
                this.unread = detail.unread;
            }
            if (detail?.markAll) {
                this.items = this.items.map((i) => ({ ...i, read_at: new Date().toISOString() }));
            } else if (detail?.readId) {
                this.items = this.items.map((i) => (i.id === detail.readId ? { ...i, read_at: new Date().toISOString() } : i));
            }
        },
        tone(type) {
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
