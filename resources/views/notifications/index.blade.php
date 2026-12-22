@php
    $tabLink = fn (string $tabStatus): string => route('notifications.index', array_filter([
        'status' => $tabStatus !== 'all' ? $tabStatus : null,
        'type' => $selectedType !== '' ? $selectedType : null,
    ]));
    $resetCategoryUrl = route('notifications.index', array_filter([
        'status' => $status !== 'all' ? $status : null,
    ]));
    $activeFilterCount = $selectedType !== '' ? 1 : 0;
@endphp

<x-app-layout>
    <div
        class="app-page"
        x-data="notificationsPage({{ $unreadCount }})"
        @notifications-synced.window="syncPage($event.detail)"
    >
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Notifikasi') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Pantau informasi penting dan kondisi persediaan.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 bg-white px-6 py-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <nav class="flex flex-wrap items-center gap-1.5" aria-label="{{ __('Filter status baca notifikasi') }}">
                            @foreach (['all' => 'Semua', 'unread' => 'Belum Dibaca', 'read' => 'Sudah Dibaca'] as $tabKey => $tabLabel)
                                @php $isActiveTab = $status === $tabKey; @endphp
                                <a
                                    href="{{ $tabLink($tabKey) }}"
                                    @class([
                                        'inline-flex h-10 items-center gap-2 rounded-xl border px-3.5 text-sm font-semibold transition',
                                        'border-[#284034] bg-[#284034] text-white' => $isActiveTab,
                                        'border-slate-200 bg-white text-slate-600 hover:bg-[#e6ede8] hover:text-[#284034]' => ! $isActiveTab,
                                    ])
                                >
                                    <span>{{ __($tabLabel) }}</span>
                                    @if ($tabKey === 'unread')
                                        <span
                                            x-cloak
                                            x-show="unreadCount > 0"
                                            x-text="unreadCount > 99 ? '99+' : unreadCount"
                                            class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-[#d8a858] px-1.5 text-[11px] font-bold text-[#1f3329]"
                                        ></span>
                                    @endif
                                </a>
                            @endforeach
                        </nav>

                        <div class="flex flex-wrap items-center gap-2">
                            <form
                                method="GET"
                                action="{{ route('notifications.index') }}"
                                x-data="reportFilters(false)"
                                @keydown.escape.window="close()"
                                @resize.window="if (open) position()"
                                @scroll.window="if (open) position()"
                                @click.outside="close(false)"
                            >
                                @if ($status !== 'all')
                                    <input type="hidden" name="status" value="{{ $status }}" />
                                @endif
                                <button
                                    type="button"
                                    x-ref="trigger"
                                    @click="toggle()"
                                    :aria-expanded="open"
                                    aria-controls="notifications-category-filter"
                                    aria-label="{{ __('Filter kategori notifikasi') }}"
                                    :class="open || @js($activeFilterCount > 0) ? 'bg-[#e6ede8] border-[#d0ddd4] text-[#284034]' : 'bg-white border-slate-300 text-slate-600'"
                                    class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border px-3.5 text-sm font-semibold transition hover:bg-[#e6ede8] focus:outline-none focus:ring-2 focus:ring-[#508064]"
                                >
                                    <x-lucide-filter class="h-4 w-4" />
                                    <span>{{ __('Filter') }}</span>
                                    @if ($activeFilterCount > 0)
                                        <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-[#d8a858] px-1.5 text-[11px] font-bold text-[#1f3329]">{{ $activeFilterCount }}</span>
                                    @endif
                                    <x-lucide-chevron-down class="h-3.5 w-3.5 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
                                </button>

                                <section
                                    id="notifications-category-filter"
                                    x-ref="panel"
                                    x-cloak
                                    x-show="open"
                                    :style="panelStyle"
                                    role="dialog"
                                    aria-modal="false"
                                    aria-labelledby="notifications-category-filter-title"
                                    tabindex="-1"
                                    class="fixed z-40 flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl focus:outline-none"
                                >
                                    <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                                        <h2 id="notifications-category-filter-title" class="text-base font-semibold text-slate-900">{{ __('Filter Kategori') }}</h2>
                                        <button type="button" @click="close()" aria-label="{{ __('Tutup filter') }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-[#508064]">
                                            <x-lucide-x class="h-4 w-4" />
                                        </button>
                                    </header>
                                    <div class="space-y-4 px-5 py-4">
                                        <div>
                                            <label for="notifications-filter-type" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Kategori Notifikasi') }}</label>
                                            <select id="notifications-filter-type" name="type" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]">
                                                <option value="">{{ __('Semua Kategori') }}</option>
                                                @foreach ($categories as $catValue => $catLabel)
                                                    <option value="{{ $catValue }}" @selected($selectedType === $catValue)>{{ __($catLabel) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <footer class="flex shrink-0 items-center gap-2 border-t border-slate-200 px-5 py-4">
                                        <a href="{{ $resetCategoryUrl }}" class="inline-flex h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">{{ __('Reset') }}</a>
                                        <button type="submit" class="h-11 flex-1 rounded-xl bg-[#284034] px-4 text-sm font-semibold text-white hover:bg-[#1f3329]">{{ __('Terapkan') }}</button>
                                    </footer>
                                </section>
                            </form>

                            <form method="POST" action="{{ route('notifications.read-all') }}" @submit.prevent="markAllRead()">
                                @csrf
                                <button
                                    type="submit"
                                    :disabled="unreadCount <= 0 || markingAll"
                                    class="inline-flex h-11 items-center justify-center gap-1.5 rounded-xl border border-[#284034] bg-white px-3.5 text-sm font-semibold text-[#284034] transition hover:bg-[#e6ede8] disabled:cursor-not-allowed disabled:border-slate-200 disabled:bg-slate-100 disabled:text-slate-400"
                                >
                                    <x-lucide-check-check class="h-4 w-4" />
                                    <span>{{ __('Tandai Semua Dibaca') }}</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse ($notifications as $notification)
                        @php
                            $itemId = $notification['id'];
                            $type = $notification['type'];
                            $isRead = $notification['read_at'] !== null;
                            $iconTone = match ($type) {
                                'out_of_stock' => 'bg-[#FEE2E2] text-[#B91C1C]',
                                'low_stock' => 'bg-[#FEF3C7] text-[#92400E]',
                                'aging_stock' => 'bg-[#FFEDD5] text-[#C2410C]',
                                'transaction_cancelled' => 'bg-[#DBEAFE] text-[#1D4ED8]',
                                'stock_in' => 'bg-[#DCFCE7] text-[#166534]',
                                'stock_out' => 'bg-[#FEF3C7] text-[#92400E]',
                                default => 'bg-slate-100 text-slate-600',
                            };
                        @endphp
                        <button
                            type="button"
                            @click="openDetail(@js($itemId), @js(collect($notification)->except('model')->all()))"
                            :class="isRead(@js($itemId), @js($isRead)) ? 'bg-white' : 'bg-[#f4f8f5]'"
                            class="flex w-full items-start gap-3.5 px-6 py-4 text-left transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-[#508064]"
                        >
                            <span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $iconTone }}">
                                @switch($type)
                                    @case('out_of_stock')
                                        <x-lucide-package-x class="h-5 w-5" />
                                        @break
                                    @case('low_stock')
                                        <x-lucide-triangle-alert class="h-5 w-5" />
                                        @break
                                    @case('aging_stock')
                                        <x-lucide-clock class="h-5 w-5" />
                                        @break
                                    @case('transaction_cancelled')
                                        <x-lucide-undo-2 class="h-5 w-5" />
                                        @break
                                    @case('stock_in')
                                        <x-lucide-package-plus class="h-5 w-5" />
                                        @break
                                    @case('stock_out')
                                        <x-lucide-package-minus class="h-5 w-5" />
                                        @break
                                    @default
                                        <x-lucide-bell class="h-5 w-5" />
                                @endswitch
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-semibold text-slate-900">{{ $notification['title'] }}</h3>
                                        @if ($notification['category_label'] !== $notification['title'])
                                            <span class="inline-flex items-center rounded-[6px] bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">
                                                {{ $notification['category_label'] }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2 text-xs text-slate-400">
                                        <span title="{{ $notification['created_datetime'] }}">{{ $notification['created_human'] }}</span>
                                        <span
                                            x-cloak
                                            x-show="!isRead(@js($itemId), @js($isRead))"
                                            aria-label="{{ __('Belum dibaca') }}"
                                            class="h-2.5 w-2.5 rounded-full bg-[#284034]"
                                        ></span>
                                    </div>
                                </div>
                                <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $notification['message'] }}</p>
                            </div>
                        </button>
                    @empty
                        <div class="px-6 py-14 text-center">
                            <x-lucide-bell class="mx-auto mb-3 h-9 w-9 text-slate-300" />
                            <p class="text-sm font-semibold text-slate-800">{{ __('Tidak ada notifikasi') }}</p>
                            <p class="mt-1 text-sm text-slate-500">
                                @if ($status !== 'all' || $selectedType !== '')
                                    {{ __('Tidak ada notifikasi yang sesuai dengan tab atau filter kategori yang dipilih.') }}
                                @else
                                    {{ __('Peringatan stok menipis, habis, persediaan lama, dan pembatalan transaksi akan muncul di sini.') }}
                                @endif
                            </p>
                        </div>
                    @endforelse
                </div>

                <x-pagination-five :paginator="$notifications" />
            </section>
        </div>
    </div>
</x-app-layout>

<script>
function notificationsPage(initialUnread) {
    return {
        unreadCount: initialUnread,
        readIds: {},
        allRead: false,
        markingAll: false,
        isRead(id, defaultRead) {
            return Boolean(defaultRead || this.allRead || this.readIds[id]);
        },
        openDetail(id, summary) {
            this.readIds[id] = true;
            window.dispatchEvent(new CustomEvent('open-notification-detail', {
                detail: { id, prefill: summary },
            }));
        },
        async markAllRead() {
            if (this.markingAll || this.unreadCount <= 0) return;
            this.markingAll = true;
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.content;
                const r = await fetch('{{ route('notifications.read-all') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf || '',
                        Accept: 'application/json',
                    },
                });
                if (!r.ok) throw Error();
                this.unreadCount = 0;
                this.allRead = true;
                window.dispatchEvent(new CustomEvent('notifications-synced', { detail: { markAll: true, unread: 0 } }));
            } finally {
                this.markingAll = false;
            }
        },
        syncPage(detail) {
            if (detail?.unread !== undefined) {
                this.unreadCount = detail.unread;
            }
            if (detail?.markAll) {
                this.allRead = true;
            } else if (detail?.readId) {
                this.readIds[detail.readId] = true;
            }
        },
    };
}
</script>
