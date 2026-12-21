<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\InventoryNotificationService;
use App\Services\InventorySettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'inventoryNotifications' => InventorySettingService::agingSettings(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    public function updateInventoryNotifications(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'aging_stock_enabled' => ['nullable', 'boolean'],
            'aging_stock_days' => ['required', 'integer', 'min:1', 'max:3650'],
        ], [
            'aging_stock_days.required' => 'Batas umur persediaan wajib diisi.',
            'aging_stock_days.integer' => 'Batas umur persediaan harus berupa bilangan bulat.',
            'aging_stock_days.min' => 'Batas umur persediaan minimal 1 hari.',
            'aging_stock_days.max' => 'Batas umur persediaan maksimal 3.650 hari.',
        ]);

        $enabled = $request->boolean('aging_stock_enabled');
        $days = (int) $validated['aging_stock_days'];

        $result = InventorySettingService::saveAgingSettings($enabled, $days, (int) $request->user()->getKey());

        if ($result['changed']) {
            app(InventoryNotificationService::class)->agingBatches();
        }

        return Redirect::route('profile.edit')
            ->with('status', 'inventory-notifications-updated')
            ->with('success', __('Pengaturan notifikasi persediaan berhasil disimpan.'));
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
