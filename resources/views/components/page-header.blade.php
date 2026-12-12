<header {{ $attributes->class(['flex items-center justify-between gap-3 overflow-visible']) }} data-page-header>
    <div class="min-w-0 flex-1">
        {{ $slot }}
    </div>
    <div class="flex shrink-0 items-center gap-2 sm:gap-3">
        {{ $actions ?? '' }}
        <x-notification-bell />
    </div>
</header>
