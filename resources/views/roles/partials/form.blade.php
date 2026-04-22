@php
$roleNameValue = old('name', $role->name);
$roleDescriptionValue = old('description', $role->description);
@endphp

<div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <div class="grid gap-4 lg:grid-cols-2">
        <div>
            <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama Peran') }}</label>
            <input id="name" name="name" type="text" value="{{ $roleNameValue }}" placeholder="{{ __('Contoh: Admin Gudang') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" required />
            @error('name')
            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Deskripsi') }}</label>
            <input id="description" name="description" type="text" value="{{ $roleDescriptionValue }}" placeholder="{{ __('Deskripsi singkat peran') }}" class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400" />
            @error('description')
            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>
    </div>
</div>

<div data-permission-matrix class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-200 bg-slate-50 p-6">
        <h2 class="text-sm font-semibold text-slate-800">{{ __('Atur Permission Pengguna') }}</h2>
        <p class="mt-1 text-xs text-slate-500">{{ __('Centang per fitur atau gunakan centang kolom untuk memilih sekaligus.') }}</p>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-sm">
            <thead>
                <tr class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="sticky left-0 z-10 w-64 border-b border-slate-200 bg-slate-50 p-6">{{ __('Fitur') }}</th>
                    @foreach ($actions as $actionKey => $actionLabel)
                    <th class="w-36 border-b border-slate-200 px-4 py-3 text-center">
                        <div class="inline-flex flex-col items-center gap-1">
                            <span>{{ $actionLabel }}</span>
                            <input type="checkbox" class="js-toggle-action rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500" data-action="{{ $actionKey }}" aria-label="{{ __('Pilih semua :action', ['action' => $actionLabel]) }}" />
                        </div>
                    </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($features as $feature)
                <tr class="transition hover:bg-slate-50/60">
                    <td class="sticky left-0 z-[1] bg-white p-6">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-slate-700">{{ $feature['label'] }}</span>
                            <input type="checkbox" class="js-toggle-feature rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500" data-feature="{{ $feature['key'] }}" aria-label="{{ __('Pilih semua permission untuk :feature', ['feature' => $feature['label']]) }}" />
                        </div>
                    </td>
                    @foreach ($actions as $actionKey => $actionLabel)
                    @php
                    $permissionKey = "permissions.{$feature['key']}.{$actionKey}";
                    $isChecked = old($permissionKey, (bool) data_get($permissions, "{$feature['key']}.{$actionKey}", false));
                    @endphp
                    <td class="px-4 py-3 text-center">
                        <div class="inline-flex h-9 w-16 items-center justify-center rounded-lg border border-slate-200 bg-slate-50">
                            <input id="perm-{{ $feature['key'] }}-{{ $actionKey }}" type="checkbox" name="permissions[{{ $feature['key'] }}][{{ $actionKey }}]" value="1" data-feature="{{ $feature['key'] }}" data-action="{{ $actionKey }}" class="js-permission rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500" @checked((bool) $isChecked) />
                        </div>
                    </td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @error('permissions')
    <p class="border-t border-rose-200 bg-rose-50 px-4 py-2 text-xs font-medium text-rose-600">{{ $message }}</p>
    @enderror
</div>

<div class="flex items-center justify-end gap-2">
    <a href="{{ route('roles.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        {{ __('Batal') }}
    </a>
    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#5f12f2] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]">
        <x-lucide-save class="h-4 w-4" />
        <span>{{ $submitLabel }}</span>
    </button>
</div>