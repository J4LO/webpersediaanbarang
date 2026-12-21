<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Sistem Informasi Persediaan Barang - CV Akurat Sukses Sejati</title>

    <!-- Fonts -->

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="font-sans antialiased">
    <div x-data="{
        sidebarOpen: false,
        sidebarSearch: '',
        normalizeSidebarText(value) {
            return String(value || '').toLowerCase();
        },
        sidebarMatch(label) {
            const query = this.normalizeSidebarText(this.sidebarSearch).trim();
            if (query === '') {
                return true;
            }

            return this.normalizeSidebarText(label).includes(query);
        },
        sidebarItemVisible(labels) {
            const query = this.normalizeSidebarText(this.sidebarSearch).trim();
            if (query === '') {
                return true;
            }

            return labels.some((label) => this.normalizeSidebarText(label).includes(query));
        }
    }" class="min-h-screen bg-[#f0f0ec]">
        @include('layouts.navigation')

        <div class="app-main">
            <!-- Page Content -->
            <main class="app-content">
                {{ $slot }}
            </main>
        </div>
    </div>

    @auth
        <x-notification-detail-modal />
    @endauth

    @if (session('success'))
        <div
            x-data="{ show: true }"
            x-init="setTimeout(() => show = false, 4500)"
            x-show="show"
            x-transition
            role="status"
            aria-live="polite"
            class="pointer-events-none fixed bottom-5 right-5 z-[60] max-w-sm"
        >
            <div class="pointer-events-auto flex items-center gap-3 rounded-xl border border-[#284034]/20 bg-[#284034] px-4 py-3 text-sm font-medium text-white shadow-xl">
                <x-lucide-circle-check class="h-4 w-4 shrink-0 text-[#d8a858]" />
                <span>{{ session('success') }}</span>
                <button type="button" @click="show = false" aria-label="{{ __('Tutup toast') }}" class="ml-1 inline-flex h-6 w-6 items-center justify-center rounded-md text-white/75 hover:bg-white/10 hover:text-white">
                    <x-lucide-x class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>
    @endif
</body>

</html>
