@props(['name', 'value' => '', 'required' => true])
@php
    $date = \App\Support\InventoryDate::tryParse($value);
    $displayValue = $date?->format('d-m-Y') ?? $value;
@endphp
<div class="relative" data-business-date>
    <input type="hidden" name="{{ $name }}" value="{{ $date?->format('Y-m-d') ?? $value }}" data-date-value />
    <input id="{{ $name }}" type="text" value="{{ $displayValue }}" placeholder="DD-MM-YYYY"
        pattern="[0-9]{2}-[0-9]{2}-[0-9]{4}" maxlength="10" autocomplete="off"
        aria-describedby="{{ $name }}-error" data-date-input @required($required)
        class="block w-full rounded-xl border-slate-300 pr-12 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]" />
    <button type="button" data-date-open aria-label="Buka kalender {{ str_replace('_', ' ', $name) }}"
        aria-controls="{{ $name }}" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-xl text-[#284034] focus:outline-none focus:ring-2 focus:ring-[#508064]">
        <x-lucide-calendar class="h-5 w-5" />
    </button>
</div>
