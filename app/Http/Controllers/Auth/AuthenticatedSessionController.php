<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $redirectRoute = $this->resolveLandingRoute($request->user());

        if ($redirectRoute === null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => __('Akun Anda belum memiliki hak akses menu apa pun. Hubungi administrator.'),
            ]);
        }

        return redirect()->intended(route($redirectRoute, absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function resolveLandingRoute(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $routeByPermission = [
            ['feature' => 'dashboard', 'action' => 'read', 'route' => 'dashboard'],
            ['feature' => 'peran', 'action' => 'read', 'route' => 'roles.index'],
            ['feature' => 'pengguna', 'action' => 'read', 'route' => 'users.index'],
            ['feature' => 'barang_masuk', 'action' => 'read', 'route' => 'barang-masuk.index'],
            ['feature' => 'barang_keluar', 'action' => 'read', 'route' => 'barang-keluar.index'],
            ['feature' => 'data_supplier', 'action' => 'read', 'route' => 'suppliers.index'],
            ['feature' => 'data_barang', 'action' => 'read', 'route' => 'barang.index'],
            ['feature' => 'data_persediaan', 'action' => 'read', 'route' => 'persediaan.index'],
            ['feature' => 'pengaturan', 'action' => 'read', 'route' => 'profile.edit'],
        ];

        foreach ($routeByPermission as $permission) {
            if ($user->hasPermission($permission['feature'], $permission['action'])) {
                return $permission['route'];
            }
        }

        return null;
    }
}
