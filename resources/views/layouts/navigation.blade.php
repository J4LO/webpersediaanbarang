@php
$userRole = data_get(Auth::user(), 'role.name') ?? data_get(Auth::user(), 'role') ?? __('Admin');

$sidebarItems = [
[
'label' => __('Beranda'),
'route' => 'dashboard',
'active' => ['dashboard'],
'icon' => 'pulse',
'expandable' => false,
],
[
'label' => __('Hak Akses'),
'route' => null,
'active' => ['roles.*', 'permissions.*'],
'icon' => 'access',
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
'icon' => 'transaction',
'expandable' => true,
],
[
'label' => __('Laporan'),
'route' => null,
'active' => ['laporan.*'],
'icon' => 'report',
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
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
            </svg>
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
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>

        <label class="mt-4 flex items-center gap-2.5 rounded-xl border border-slate-300 bg-[#f2f3f5] px-3 py-2.5 text-slate-400">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15z" />
            </svg>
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
                @if ($item['icon'] === 'pulse')
                <svg class="h-[17px] w-[17px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12h4l2.2 4.2L13 7l2.3 5H21" />
                </svg>
                @elseif ($item['icon'] === 'access')
                <svg class="h-[17px] w-[17px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 9a3 3 0 1 0-6 0m8.5 9a6.5 6.5 0 1 0-13 0M19 10h3m-1.5-1.5v3" />
                </svg>
                @elseif ($item['icon'] === 'database')
                <svg class="h-[17px] w-[17px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <ellipse cx="12" cy="5.5" rx="7" ry="3.5" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 5.5V12c0 1.9 3.1 3.5 7 3.5s7-1.6 7-3.5V5.5M5 12v6.5c0 1.9 3.1 3.5 7 3.5s7-1.6 7-3.5V12" />
                </svg>
                @elseif ($item['icon'] === 'transaction')
                <svg class="h-[17px] w-[17px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <rect x="4" y="5" width="16" height="14" rx="2.5" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 9h8M8 13h5" />
                </svg>
                @elseif ($item['icon'] === 'report')
                <svg class="h-[17px] w-[17px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 11l2 2 4-4m5 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h8.5L20 8.5V11z" />
                </svg>
                @else
                <svg class="h-[17px] w-[17px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.3 4.9a1 1 0 0 1 1.4 0l.6.6a1 1 0 0 0 1 .25l.8-.2a1 1 0 0 1 1.2.7l.2.8a1 1 0 0 0 .7.7l.8.2a1 1 0 0 1 .7 1.2l-.2.8a1 1 0 0 0 .2 1l.6.6a1 1 0 0 1 0 1.4l-.6.6a1 1 0 0 0-.25 1l.2.8a1 1 0 0 1-.7 1.2l-.8.2a1 1 0 0 0-.7.7l-.2.8a1 1 0 0 1-1.2.7l-.8-.2a1 1 0 0 0-1 .2l-.6.6a1 1 0 0 1-1.4 0l-.6-.6a1 1 0 0 0-1-.25l-.8.2a1 1 0 0 1-1.2-.7l-.2-.8a1 1 0 0 0-.7-.7l-.8-.2a1 1 0 0 1-.7-1.2l.2-.8a1 1 0 0 0-.2-1l-.6-.6a1 1 0 0 1 0-1.4l.6-.6a1 1 0 0 0 .25-1l-.2-.8a1 1 0 0 1 .7-1.2l.8-.2a1 1 0 0 0 .7-.7l.2-.8a1 1 0 0 1 1.2-.7l.8.2a1 1 0 0 0 1-.2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z" />
                </svg>
                @endif

                <span class="truncate">{{ $item['label'] }}</span>

                @if ($item['expandable'])
                <svg class="ms-auto h-3.5 w-3.5 shrink-0 opacity-70" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                </svg>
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
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 16.5 19.5 12 15 7.5M19.5 12H9M12 5H7.5A2.5 2.5 0 0 0 5 7.5v9A2.5 2.5 0 0 0 7.5 19H12" />
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </div>
</aside>