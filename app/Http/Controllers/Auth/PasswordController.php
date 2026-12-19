<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePasswordIsCurrent;
use App\Services\Audit\AuditLogger;
use App\Support\Access\NavBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Auth/ChangePassword', [
            'forced' => EnsurePasswordIsCurrent::mustChange($request->user()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user = $request->user();
        $wasForced = EnsurePasswordIsCurrent::mustChange($user);
        $user->forceFill(['password' => Hash::make($data['password']), 'password_changed_at' => now()])->save();
        $request->session()->regenerate();
        app(AuditLogger::class)->log('auth.password_changed', $user);

        return ($wasForced ? redirect(NavBuilder::landing($user)) : redirect()->route('settings.password'))->with('success', __('Password changed.'));
    }
}
