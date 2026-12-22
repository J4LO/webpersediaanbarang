@props([
    'name',
    'show' => false,
    'maxWidth' => '2xl'
])

@php
$maxWidth = [
    'sm' => 'sm:max-w-sm',
    'md' => 'sm:max-w-md',
    'confirm' => 'sm:max-w-[460px]',
    'notif' => 'sm:max-w-[460px]',
    'lg' => 'sm:max-w-lg',
    'xl' => 'sm:max-w-xl',
    '2xl' => 'sm:max-w-2xl',
    '4xl' => 'sm:max-w-[920px]',
][$maxWidth] ?? 'sm:max-w-2xl';
@endphp

<div
    x-data="{
        show: @js($show),
        busy: false,
        returnFocus: null,
        modalContainer() {
            return this.$refs.dialogRoot || this.$el;
        },
        focusables() {
            let selector = 'a, button, input:not([type=\'hidden\']), textarea, select, details, [tabindex]:not([tabindex=\'-1\'])';
            return [...this.modalContainer().querySelectorAll(selector)]
                .filter(el => !el.hasAttribute('disabled') && el.offsetParent !== null);
        },
        firstFocusable() { return this.focusables()[0]; },
        lastFocusable() { return this.focusables().slice(-1)[0]; },
        nextFocusable() {
            let list = this.focusables();
            if (!list.length) return null;
            return list[(list.indexOf(document.activeElement) + 1) % list.length] || list[0];
        },
        prevFocusable() {
            let list = this.focusables();
            if (!list.length) return null;
            let idx = list.indexOf(document.activeElement);
            return list[idx <= 0 ? list.length - 1 : idx - 1] || list[list.length - 1];
        },
    }"
    x-init="$watch('show', value => {
        if (value) {
            {{ $attributes->has('restore-focus') ? 'returnFocus = document.activeElement;' : '' }}
            document.body.classList.add('overflow-hidden');
            {{ $attributes->has('focusable') ? '$nextTick(() => setTimeout(() => firstFocusable()?.focus(), 60));' : '' }}
        } else {
            busy = false;
            document.body.classList.remove('overflow-hidden');
            {{ $attributes->has('restore-focus') ? '$nextTick(() => returnFocus?.focus());' : '' }}
        }
    })"
    x-on:open-modal.window="if ($event.detail == '{{ $name }}') { busy = false; show = true; }"
    x-on:close-modal.window="if ($event.detail == '{{ $name }}' && !busy) { show = false; }"
    x-on:modal-busy.window="if ($event.detail?.name == '{{ $name }}') { busy = Boolean($event.detail.busy); }"
    x-on:close.stop="if (!busy) { show = false; }"
    x-on:keydown.escape.window="if (show && !busy && !document.body.dataset.evidencePreviewOpen) { show = false; }"
>
    <template x-teleport="body">
        <div
            x-ref="dialogRoot"
            x-show="show"
            x-cloak
            x-on:close.stop="if (!busy) { show = false; }"
            x-on:keydown.tab.prevent="if (show && !document.body.dataset.evidencePreviewOpen) { ($event.shiftKey ? prevFocusable() : nextFocusable())?.focus(); }"
            x-on:keydown.shift.tab.prevent="if (show && !document.body.dataset.evidencePreviewOpen) { prevFocusable()?.focus(); }"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            style="display: {{ $show ? 'flex' : 'none' }};"
        >
            <div
                x-show="show"
                class="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px] transition-opacity"
                x-on:click="if (!busy) { show = false; }"
                x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
            ></div>

            <div
                x-show="show"
                class="relative z-10 w-full {{ $maxWidth }} max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white shadow-xl transform transition-all"
                x-transition:enter="ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
            >
                {{ $slot }}
            </div>
        </div>
    </template>
</div>
