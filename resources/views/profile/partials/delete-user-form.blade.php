<section class="space-y-5">
    <header>
        <h2 class="text-xl font-semibold tracking-tight text-slate-900">
            {{ __('Hapus Akun') }}
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            {{ __('Setelah akun dihapus, semua data terkait akan dihapus permanen.') }}
        </p>
    </header>

    <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm font-semibold text-rose-600 transition hover:bg-rose-100"
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
    >
        <x-lucide-trash-2 class="h-4 w-4" />
        <span>{{ __('Hapus Akun') }}</span>
    </button>

    <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" maxWidth="lg" focusable>
        <form method="post" action="{{ route('profile.destroy') }}" class="space-y-5 p-6">
            @csrf
            @method('delete')

            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                {{ __('Yakin ingin menghapus akun ini?') }}
            </h2>

            <p class="text-sm text-slate-500">
                {{ __('Tindakan ini tidak bisa dibatalkan. Masukkan password untuk konfirmasi penghapusan akun.') }}
            </p>

            <div>
                <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Password') }}</label>
                <input id="password" name="password" type="password" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" placeholder="{{ __('Masukkan password') }}" />
                <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-1 text-xs font-medium text-rose-600" />
            </div>

            <div class="flex items-center justify-end gap-2">
                <button type="button" x-on:click="$dispatch('close')" class="inline-flex items-center rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    {{ __('Batal') }}
                </button>

                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-700">
                    <x-lucide-trash-2 class="h-4 w-4" />
                    <span>{{ __('Hapus Akun') }}</span>
                </button>
            </div>
        </form>
    </x-modal>
</section>
