<section class="space-y-5">
    <header>
        <h2 class="text-xl font-semibold tracking-tight text-slate-900">
            {{ __('Informasi Profil') }}
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            {{ __('Perbarui nama akun dan alamat email Anda.') }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="space-y-5">
        @csrf
        @method('patch')

        <div>
            <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama') }}</label>
            <input id="name" name="name" type="text" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" value="{{ old('name', $user->name) }}" required autofocus autocomplete="name" />
            <x-input-error class="mt-1 text-xs font-medium text-rose-600" :messages="$errors->get('name')" />
        </div>

        <div>
            <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Email') }}</label>
            <input id="email" name="email" type="email" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" value="{{ old('email', $user->email) }}" required autocomplete="username" />
            <x-input-error class="mt-1 text-xs font-medium text-rose-600" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5">
                    <p class="text-sm text-amber-800">
                        {{ __('Email Anda belum terverifikasi.') }}

                        <button form="send-verification" class="ms-1 underline underline-offset-2 transition hover:text-amber-900 focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:ring-offset-2">
                            {{ __('Kirim ulang email verifikasi') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 text-xs font-semibold text-emerald-700">
                            {{ __('Link verifikasi baru sudah dikirim ke email Anda.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#5f12f2] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
                <x-lucide-save class="h-4 w-4" />
                <span>{{ __('Simpan') }}</span>
            </button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm font-medium text-emerald-700"
                >{{ __('Tersimpan.') }}</p>
            @endif
        </div>
    </form>
</section>
