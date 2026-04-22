@php
$userRole = data_get(Auth::user(), 'role.name') ?? data_get(Auth::user(), 'role') ?? __('Admin');

$sidebarItems = [
[
'label' => __('Beranda'),
'route' => 'dashboard',
'active' => ['dashboard'],
'icon' => 'activity',
'expandable' => false,
],
[
'label' => __('Peran'),
'route' => 'roles.index',
'active' => ['roles.*'],
'icon' => 'shield-check',
'expandable' => false,
],
[
'label' => __('Pengguna'),
'route' => null,
'active' => ['users.*'],
'icon' => 'users',
'expandable' => false,
],
[
'label' => __('Data Master'),
'route' => null,
'active' => ['master.*'],
'icon' => 'database',
'expandable' => true,
],
[
'label' => __('Transaksi'),
'route' => null,
'active' => ['transaksi.*'],
'icon' => 'receipt',
'expandable' => true,
],
[
'label' => __('Laporan'),
'route' => null,
'active' => ['laporan.*'],
'icon' => 'file-text',
'expandable' => true,
],
[
'label' => __('Pengaturan'),
'route' => 'profile.edit',
'active' => ['profile.*'],
'icon' => 'settings',
'expandable' => false,
],
];
@endphp

<div class="sticky top-0 z-30 border-b border-slate-200 bg-white px-4 py-3 lg:hidden">
    <div class="flex items-center justify-between">
        <button type="button" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-300 text-slate-600 transition hover:bg-slate-100" @click="sidebarOpen = true" aria-label="{{ __('Buka sidebar') }}">
            <x-lucide-menu class="h-5 w-5" />
        </button>

        <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center">
            <img src="{{ asset('logopersediaan.png') }}" alt="{{ __('Logo Persediaan') }}" class="h-10 w-auto" />
        </a>

        <div class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-slate-200 text-xs font-semibold text-slate-700">
            {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
        </div>
    </div>
</div>

<div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden" @click="sidebarOpen = false"></div>

<aside class="fixed inset-y-0 left-0 z-50 flex w-[17.5rem] -translate-x-full p-3.5 text-slate-700 transition-transform duration-300 ease-out lg:translate-x-0" :class="sidebarOpen ? 'translate-x-0' : ''" @keydown.escape.window="sidebarOpen = false">
    <div class="flex h-full w-full flex-col rounded-3xl border border-slate-300/90 bg-[#f6f7f9] px-3.5 pb-4 pt-4 shadow-[0_18px_42px_rgba(15,23,42,0.08)]">
        <div class="relative flex items-center justify-center">
            <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center" @click="sidebarOpen = false">
                <img src="{{ asset('logopersediaan.png') }}" alt="{{ __('Logo Persediaan') }}" class="h-10 w-auto" />
            </a>

            <button type="button" class="absolute right-0 inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-200 lg:hidden" @click="sidebarOpen = false" aria-label="{{ __('Tutup sidebar') }}">
                <x-lucide-x class="h-4 w-4" />
            </button>
        </div>

        <label class="mt-4 flex items-center gap-2.5 rounded-xl border border-slate-300 bg-[#f2f3f5] px-3 py-2.5 text-slate-400">
            <x-lucide-search class="h-4 w-4 shrink-0" />
            <input type="text" placeholder="{{ __('Search') }}" class="w-full border-0 bg-transparent p-0 text-sm text-slate-600 placeholder:text-slate-400 focus:ring-0" />
        </label>

        <nav class="mt-4 space-y-1.5">
            @foreach ($sidebarItems as $item)
            @php
            $isActive = false;
            foreach ($item['active'] as $activePattern) {
            if (request()->routeIs($activePattern)) {
            $isActive = true;
            break;
            }
            }

            $hasRoute = filled($item['route']) && Route::has($item['route']);
            $targetUrl = $hasRoute ? route($item['route']) : '#';
            @endphp

            <a href="{{ $targetUrl }}" @click="{{ $hasRoute ? 'sidebarOpen = false' : '$event.preventDefault()' }}" @class([ 'group flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium transition' , 'bg-[#5f12f2] text-white shadow-[0_8px_18px_rgba(95,18,242,0.35)]'=> $isActive,
                'text-slate-700 hover:bg-slate-200/80' => ! $isActive,
                ])
                >
                <x-dynamic-component :component="'lucide-'.$item['icon']" class="h-[17px] w-[17px] shrink-0" />

                <span class="truncate">{{ $item['label'] }}</span>

                @if ($item['expandable'])
                <x-lucide-chevron-down class="ms-auto h-3.5 w-3.5 shrink-0 opacity-70" />
                @endif
            </a>
            @endforeach
        </nav>

        <div class="mt-auto border-t border-slate-300 pt-4">
            <div class="flex items-center gap-2.5 rounded-xl px-1.5 py-1.5">
                <div class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-amber-200 via-orange-200 to-rose-200 text-sm font-semibold text-slate-700">
                    {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
                </div>

                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-slate-700">{{ Auth::user()->name }}</p>
                    <p class="truncate text-xs text-slate-500">{{ $userRole }}</p>
                </div>

                <form method="POST" action="{{ route('logout') }}" class="ms-auto">
                    @csrf
                    <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-200 hover:text-slate-700" aria-label="{{ __('Logout') }}">
                        <x-lucide-log-out class="h-4 w-4" />
                    </button>
                </form>
            </div>
        </div>
    </div>
</aside>