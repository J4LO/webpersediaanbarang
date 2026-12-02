<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-4 py-2 bg-[#284034] border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-[#1f3329] focus:bg-[#1f3329] active:bg-[#182920] focus:outline-none focus:ring-2 focus:ring-[#508064] focus:ring-offset-2 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
