@php
    $nameValue = old('name', $user->name);
    $emailValue = old('email', $user->email);
    $statusValue = old('status', $user->status ?? 'active');
    $roleIdValue = old('role_id', $user->role_id);
    $isEdit = $user->exists;
@endphp

<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
        <div>
            <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Nama') }}</label>
            <input
                id="name"
                type="text"
                name="name"
                value="{{ $nameValue }}"
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                placeholder="{{ __('Contoh: Admin Gudang') }}"
                required
            />
            @error('name')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Email') }}</label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ $emailValue }}"
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                placeholder="{{ __('nama@email.com') }}"
                required
            />
            @error('email')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="role_id" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Peran') }}</label>
            <select
                id="role_id"
                name="role_id"
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                required
            >
                <option value="" disabled @selected(blank($roleIdValue))>{{ __('Pilih Peran') }}</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->id }}" @selected((string) $roleIdValue === (string) $role->id)>{{ $role->name }}</option>
                @endforeach
            </select>
            @error('role_id')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="status" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Status') }}</label>
            <select
                id="status"
                name="status"
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                required
            >
                <option value="active" @selected($statusValue === 'active')>{{ __('Active') }}</option>
                <option value="inactive" @selected($statusValue === 'inactive')>{{ __('Inactive') }}</option>
            </select>
            @error('status')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">
                {{ __('Password') }}
                @if ($isEdit)
                    <span class="font-normal text-slate-400">({{ __('Kosongkan jika tidak diubah') }})</span>
                @endif
            </label>
            <input
                id="password"
                type="password"
                name="password"
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                placeholder="{{ __('Minimal 8 karakter') }}"
                @if (! $isEdit) required @endif
            />
            @error('password')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password_confirmation" class="mb-1.5 block text-sm font-semibold text-slate-700">{{ __('Konfirmasi Password') }}</label>
            <input
                id="password_confirmation"
                type="password"
                name="password_confirmation"
                class="block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-indigo-400 focus:ring-indigo-400"
                placeholder="{{ __('Ulangi password') }}"
                @if (! $isEdit) required @endif
            />
        </div>
    </div>
</div>

<div class="flex items-center justify-end gap-2">
    <a
        href="{{ route('users.index') }}"
        class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
    >
        {{ __('Batal') }}
    </a>
    <button
        type="submit"
        class="inline-flex items-center gap-2 rounded-xl bg-[#5f12f2] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5310d6]"
    >
        <x-lucide-save class="h-4 w-4" />
        <span>{{ $submitLabel }}</span>
    </button>
</div>
