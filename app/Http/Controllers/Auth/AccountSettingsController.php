<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "My settings" area (sub-navigation like the Laravel starter kit): Profile, Password (PasswordController), Two-factor
 * (TwoFactorController), Appearance (theme, language, digits: stored in the browser + users.locale) and Notifications (placeholder).
 */
class AccountSettingsController extends Controller
{
    public function profile(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Settings/Profile', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'locale' => $user->locale === 'ur' ? 'ur' : 'en',
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'two_factor' => $user->hasTwoFactorEnabled(),
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        Normalize::request($request, ['phone' => 'mobile', 'email' => 'email', 'name' => 'text']);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [...Fields::email(required: true), Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => Fields::mobile(),
            'locale' => ['required', 'in:en,ur'],
        ]);

        $before = $user->only(['name', 'email', 'phone', 'locale']);
        $user->forceFill([
            'name' => trim($data['name']),
            'email' => strtolower($data['email']),
            'phone' => ($data['phone'] ?? null) ?: null,
            'locale' => $data['locale'],
        ])->save();
        $request->session()->put('locale', $data['locale']);
        app(AuditLogger::class)->log('user.profile_updated', $user, ['old' => $before, 'new' => $user->only(array_keys($before))]);

        return back(303)->with('success', __('Profile saved.'));
    }

    public function appearance(): Response
    {
        return Inertia::render('Settings/Appearance');
    }

    public function notifications(): Response
    {
        return Inertia::render('Settings/Notifications');
    }
}
