@php
    $enabled = (bool) old('aging_stock_enabled', $inventoryNotifications['enabled'] ?? true);
    $days = (int) old('aging_stock_days', $inventoryNotifications['days'] ?? 90);
    $canUpdate = Auth::user()?->hasPermission('pengaturan', 'update') ?? false;
@endphp

<section class="space-y-5" x-data="{ enabled: @js($enabled) }">
    <header>
        <h2 class="text-xl font-semibold tracking-tight text-slate-900">
            {{ __('Notifikasi Persediaan') }}
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            {{ __('Atur peringatan otomatis untuk batch persediaan FIFO yang tersimpan terlalu lama.') }}
        </p>
    </header>

    <form method="post" action="{{ route('profile.inventory-notifications.update') }}" class="space-y-5">
        @csrf
        @method('patch')

        <div class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
            <div class="space-y-1">
                <label for="aging_stock_enabled" class="block text-sm font-semibold text-slate-800">
                    {{ __('Aktifkan Notifikasi Persediaan Lama') }}
                </label>
                <p class="text-xs leading-relaxed text-slate-500">
                    {{ __('Menonaktifkan notifikasi persediaan lama tidak memengaruhi grafik umur persediaan, perhitungan stok, maupun metode FIFO.') }}
                </p>
            </div>

            <div class="flex shrink-0 items-center pt-0.5">
                <input type="hidden" name="aging_stock_enabled" value="0" />
                <button
                    type="button"
                    role="switch"
                    aria-checked="true"
                    :aria-checked="enabled ? 'true' : 'false'"
                    aria-labelledby="aging_stock_enabled"
                    @click="enabled = !enabled"
                    @disabled(! $canUpdate)
                    :class="enabled ? 'bg-[#284034]' : 'bg-slate-300'"
                    class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-[#508064] focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span
                        aria-hidden="true"
                        :class="enabled ? 'translate-x-5' : 'translate-x-0'"
                        class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                    ></span>
                </button>
                <input
                    id="aging_stock_enabled"
                    type="checkbox"
                    name="aging_stock_enabled"
                    value="1"
                    x-model="enabled"
                    class="sr-only"
                />
            </div>
        </div>

        <div class="max-w-md">
            <label for="aging_stock_days" class="mb-1.5 block text-sm font-semibold text-slate-700">
                {{ __('Batas Umur Persediaan') }}
            </label>
            <div class="flex items-stretch">
                <input
                    id="aging_stock_days"
                    name="aging_stock_days"
                    type="number"
                    min="1"
                    max="3650"
                    step="1"
                    required
                    @disabled(! $canUpdate)
                    value="{{ $days }}"
                    class="block w-full rounded-l-xl border-slate-300 text-sm shadow-sm focus:border-[#284034] focus:ring-[#508064] disabled:bg-slate-100"
                />
                <span class="inline-flex items-center rounded-r-xl border border-l-0 border-slate-300 bg-slate-50 px-3.5 text-sm font-medium text-slate-600">
                    {{ __('hari') }}
                </span>
            </div>
            <p class="mt-1.5 text-xs leading-relaxed text-slate-500">
                {{ __('Notifikasi akan muncul ketika persediaan masih memiliki sisa stok dan telah tersimpan selama batas waktu yang ditentukan.') }}
            </p>
            <x-input-error class="mt-1 text-xs font-medium text-rose-600" :messages="$errors->get('aging_stock_days')" />
        </div>

        @if ($canUpdate)
            <div class="flex items-center gap-4">
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#284034] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f3329]">
                    <x-lucide-save class="h-4 w-4" />
                    <span>{{ __('Simpan Pengaturan') }}</span>
                </button>
            </div>
        @endif
    </form>
</section>
