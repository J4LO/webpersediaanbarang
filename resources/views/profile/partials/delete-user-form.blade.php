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

    <x-confirm-delete-modal
        name="confirm-user-deletion"
        dialogId="confirm-user-deletion-dialog"
        :show="$errors->userDeletion->isNotEmpty()"
        :title="__('Hapus Akun?')"
        :subtitle="__('Masukkan password untuk konfirmasi penghapusan akun')"
        :action="route('profile.destroy')"
        method="delete"
        :confirmLabel="__('Hapus Akun')"
        :cancelLabel="__('Kembali')"
        :noticeTitle="__('Tindakan ini bersifat permanen.')"
        :notice="__('Setelah akun dihapus, seluruh data terkait akun Anda akan dihapus permanen dan sesi Anda akan diakhiri.')"
    >
        <div>
            <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Password') }} <span class="text-rose-600">*</span></label>
            <input
                id="password"
                name="password"
                type="password"
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064]"
                placeholder="{{ __('Masukkan password') }}"
            />
            <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-1 text-xs font-medium text-rose-600" />
        </div>
    </x-confirm-delete-modal>
</section>
