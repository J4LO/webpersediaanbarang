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
<body class="font-sans antialiased text-slate-900 {{ (request()->routeIs('login') || request()->is('login')) ? '' : 'bg-[#eef0f4]' }}">
    @php($isLoginPage = request()->routeIs('login') || request()->is('login'))

    <div
        class="flex min-h-screen items-center justify-center px-4 py-6 sm:px-6 lg:px-8"
        @if ($isLoginPage)
            style="background-image: linear-gradient(rgba(0, 0, 0, 0.55), rgba(0, 0, 0, 0.55)), url('{{ asset('image.png') }}'); background-size: cover; background-position: center;"
        @endif
    >
        <div class="w-full max-w-md rounded-2xl border {{ $isLoginPage ? 'border-white/20 bg-white/90' : 'border-slate-200 bg-white' }} p-6 shadow-sm">
            {{ $slot }}
        </div>
    </div>
</body>

</html>
