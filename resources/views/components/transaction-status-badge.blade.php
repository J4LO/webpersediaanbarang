@props(['status'])

@php
    $normalized = strtolower(trim((string) $status));
    $styles = match ($normalized) {
        'dibatalkan', 'cancelled' => 'bg-[#FEE2E2] text-[#B91C1C]',
        'habis', 'empty', 'anomali saldo' => 'bg-[#FEE2E2] text-[#991B1B]',
        'dikoreksi', 'corrected', 'menipis', 'low' => 'bg-[#FEF3C7] text-[#92400E]',
        'nonaktif', 'inactive' => 'bg-[#F1F5F9] text-[#64748B]',
        default => 'bg-[#DCFCE7] text-[#166534]',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center whitespace-nowrap rounded-[6px] px-[10px] py-[4px] text-[12px] font-semibold leading-none {$styles}"]) }}>
    {{ $status }}
</span>
