<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Sistem Informasi Persediaan Barang - CV Akurat Sukses Sejati</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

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

        <div class="min-h-screen lg:pl-[17.5rem]">
            <!-- Page Content -->
            <main>
                {{ $slot }}
            </main>
        </div>
    </div>
</body>

</html>
