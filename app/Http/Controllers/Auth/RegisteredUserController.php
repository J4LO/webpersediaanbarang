<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $defaultRole = Role::query()->firstOrCreate(
            ['name' => 'Petugas Gudang'],
            [
                'description' => 'Mengelola transaksi barang masuk dan barang keluar.',
                'permissions' => $this->defaultRegistrationPermissions(),
            ]
        );

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role_id' => $defaultRole->id,
            'status' => 'active',
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    private function defaultRegistrationPermissions(): array
    {
        $permissions = Role::emptyPermissions();

        $permissions['dashboard']['read'] = true;
        $permissions['data_barang']['read'] = true;
        $permissions['data_supplier']['read'] = true;
        $permissions['data_persediaan']['read'] = true;
        $permissions['barang_masuk']['read'] = true;
        $permissions['barang_masuk']['create'] = true;
        $permissions['barang_masuk']['update'] = true;
        $permissions['barang_keluar']['read'] = true;
        $permissions['barang_keluar']['create'] = true;
        $permissions['barang_keluar']['update'] = true;
        $permissions['pengaturan']['read'] = true;
        $permissions['pengaturan']['update'] = true;

        return $permissions;
    }
}
