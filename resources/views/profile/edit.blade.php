<x-app-layout>
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            <x-page-header>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Pengaturan Profil') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Kelola informasi akun, keamanan password, dan penghapusan akun.') }}</p>
            </x-page-header>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                @include('profile.partials.update-profile-information-form')
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                @include('profile.partials.update-password-form')
            </section>

            <section class="rounded-2xl border border-rose-200 bg-white p-6 shadow-sm">
                @include('profile.partials.delete-user-form')
            </section>
        </div>
    </div>
</x-app-layout>
