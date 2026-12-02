@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 focus:border-[#508064] focus:ring-[#508064] rounded-md shadow-sm']) }}>
