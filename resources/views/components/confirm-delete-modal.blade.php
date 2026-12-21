@props([
    'name',
    'dialogId' => null,
    'title' => 'Hapus Data?',
    'subtitle' => 'Konfirmasi penghapusan data secara permanen',
    'action',
    'method' => 'DELETE',
    'confirmLabel' => 'Hapus',
    'loadingLabel' => 'Menghapus...',
    'cancelLabel' => 'Kembali',
    'details' => [],
    'noticeTitle' => null,
    'notice' => null,
    'tone' => 'danger',
    'disabled' => false,
    'maxWidth' => 'confirm',
    'show' => false,
])

@php
    $resolvedDialogId = $dialogId ?: $name;
    $titleId = $resolvedDialogId.'-title';
    $isDanger = $tone === 'danger';
    $iconWrapClass = $isDanger ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-600';
    $noticeBoxClass = $isDanger ? 'border-rose-200 bg-rose-50 text-rose-900' : 'border-amber-200 bg-amber-50 text-amber-900';
    $submitClass = $isDanger ? 'bg-rose-600 hover:bg-rose-700' : 'bg-[#284034] hover:bg-[#1f3329]';
@endphp

<x-modal :name="$name" :show="$show" :maxWidth="$maxWidth" focusable restore-focus>
    <section
        id="{{ $resolvedDialogId }}"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $titleId }}"
        class="p-6"
    >
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $iconWrapClass }}">
                    @if ($isDanger)
                        <x-lucide-trash-2 class="h-5 w-5" />
                    @else
                        <x-lucide-triangle-alert class="h-5 w-5" />
                    @endif
                </span>
                <div>
                    <h2 id="{{ $titleId }}" class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
                    <p class="text-xs text-slate-500">{{ $subtitle }}</p>
                </div>
            </div>
            <button
                type="button"
                x-on:click="$dispatch('close')"
                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                aria-label="{{ __('Tutup') }}"
            >
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        @if (! empty($details))
            <dl class="mt-4 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm sm:grid-cols-2">
                @foreach ($details as $detail)
                    <div class="{{ ($detail['full'] ?? false) ? 'sm:col-span-2' : '' }}">
                        <dt class="text-xs text-slate-500">{{ $detail['label'] }}</dt>
                        <dd class="mt-0.5 break-words {{ ($loop->first ? 'font-semibold' : 'font-medium') }} text-slate-900">{{ $detail['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if (filled($noticeTitle) || filled($notice))
            <div class="mt-4 space-y-1.5 rounded-xl border {{ $noticeBoxClass }} px-3.5 py-3 text-xs leading-relaxed">
                @if (filled($noticeTitle))
                    <p class="font-semibold">{{ $noticeTitle }}</p>
                @endif
                @if (filled($notice))
                    <p>{{ $notice }}</p>
                @endif
            </div>
        @endif

        <form
            method="POST"
            action="{{ $action }}"
            x-data="{ submitting: false }"
            @submit="if (submitting || @js($disabled)) { $event.preventDefault() } else { submitting = true; $dispatch('modal-busy', { name: @js($name), busy: true }) }"
            class="mt-5 space-y-4"
        >
            @csrf
            @if (strtoupper($method) !== 'POST')
                @method($method)
            @endif

            {{ $slot }}

            <div class="flex items-center justify-end gap-2 pt-1">
                <button
                    type="button"
                    x-on:click="$dispatch('close')"
                    x-bind:disabled="submitting"
                    class="inline-flex h-10 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                >
                    {{ $cancelLabel }}
                </button>
                <button
                    type="submit"
                    @disabled($disabled)
                    x-bind:disabled="submitting || @js($disabled)"
                    class="inline-flex h-10 items-center justify-center rounded-xl {{ $submitClass }} px-4 text-sm font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span x-text="submitting ? @js($loadingLabel) : @js($confirmLabel)">{{ $confirmLabel }}</span>
                </button>
            </div>
        </form>
    </section>
</x-modal>
