<x-guest-layout>
    <section>
        <p class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-600">CV Akurat Sukses Sejati</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Sistem Informasi Persediaan Barang</h1>
        <p class="mt-1 text-sm text-slate-500">
            {{ __('Login untuk mengakses sistem persediaan barang.') }}
        </p>
    </section>

    <x-auth-session-status class="mt-5" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="mt-5 space-y-5">
        @csrf

        <div>
            <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Email') }}</label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ old('email') }}"
                autocomplete="username"
                required
                autofocus
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
            />
            @error('email')
            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div x-data="{ showPassword: false }">
            <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Password') }}</label>
            <div class="relative">
                <input
                    id="password"
                    :type="showPassword ? 'text' : 'password'"
                    name="password"
                    autocomplete="current-password"
                    required
                    class="block w-full rounded-xl border-slate-300 pr-10 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                />
                <button
                    type="button"
                    @click="showPassword = !showPassword"
                    class="absolute inset-y-0 right-0 inline-flex items-center px-3 text-slate-500 transition hover:text-slate-700 focus:outline-none"
                    :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                    :aria-pressed="showPassword.toString()"
                >
                    <x-lucide-eye x-cloak x-show="!showPassword" class="h-5 w-5" aria-hidden="true" />
                    <x-lucide-eye-off x-cloak x-show="showPassword" class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>
            @error('password')
            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between gap-3">
            <label for="remember_me" class="inline-flex items-center gap-2 text-sm text-slate-600">
                <input
                    id="remember_me"
                    type="checkbox"
                    name="remember"
                    class="rounded border-slate-300 text-indigo-500 shadow-sm focus:ring-indigo-400"
                />
                <span>{{ __('Ingat saya') }}</span>
            </label>

            @if (Route::has('password.request'))
                <a
                    href="{{ route('password.request') }}"
                    class="text-sm font-medium text-indigo-600 transition hover:text-indigo-500"
                >
                    {{ __('Lupa password?') }}
                </a>
            @endif
        </div>

        <div class="flex justify-end">
            <button
                type="submit"
                class="inline-flex items-center justify-center rounded-xl bg-[#5f12f2] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6] focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:ring-offset-2"
            >
                {{ __('Masuk') }}
            </button>
        </div>
    </form>
</x-guest-layout>
