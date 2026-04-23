<section class="space-y-5">
    <header>
        <h2 class="text-xl font-semibold tracking-tight text-slate-900">
            {{ __('Ubah Password') }}
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            {{ __('Gunakan password yang kuat untuk menjaga keamanan akun.') }}
        </p>
    </header>

    <form method="post" action="{{ route('password.update') }}" class="space-y-5">
        @csrf
        @method('put')

        <div>
            <label for="update_password_current_password" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Password Saat Ini') }}</label>
            <input id="update_password_current_password" name="current_password" type="password" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" autocomplete="current-password" />
            <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-1 text-xs font-medium text-rose-600" />
        </div>

        <div>
            <label for="update_password_password" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Password Baru') }}</label>
            <input id="update_password_password" name="password" type="password" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" autocomplete="new-password" />
            <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-1 text-xs font-medium text-rose-600" />
        </div>

        <div>
            <label for="update_password_password_confirmation" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Konfirmasi Password Baru') }}</label>
            <input id="update_password_password_confirmation" name="password_confirmation" type="password" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" autocomplete="new-password" />
            <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-1 text-xs font-medium text-rose-600" />
        </div>

        <div class="flex items-center gap-4">
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#5f12f2] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
                <x-lucide-save class="h-4 w-4" />
                <span>{{ __('Simpan') }}</span>
            </button>

            @if (session('status') === 'password-updated')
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
