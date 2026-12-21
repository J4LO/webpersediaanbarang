<x-app-layout>
    <div class="app-page">
        <div class="app-page-content space-y-5">
            <x-page-header>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Pengaturan') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Kelola informasi akun, keamanan password, dan konfigurasi notifikasi persediaan.') }}</p>
                </div>
            </x-page-header>

            <x-flash-messages />

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                @include('profile.partials.update-inventory-notifications-form')
            </section>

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
