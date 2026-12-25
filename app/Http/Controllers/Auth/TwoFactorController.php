<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePasswordIsCurrent;
use App\Services\Audit\AuditLogger;
use App\Support\Auth\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Account > Two-factor: enable (secret kept in session until confirmed with a code), show recovery codes once, disable with password. */
class TwoFactorController extends Controller
{
    private const PENDING = 'two_factor.pending_secret';

    public function show(Request $request): Response
    {
        $user = $request->user();
        $pending = $request->session()->get(self::PENDING);

        return Inertia::render('Auth/TwoFactorSetup', [
            'enabled' => $user->hasTwoFactorEnabled(),
            'required' => EnsurePasswordIsCurrent::needsTwoFactor($user),
            'pending' => $pending !== null,
            'secret' => $pending,
            'qr_svg' => $pending ? Totp::qrSvg(Totp::uri($pending, $user->email, (string) config('app.name'))) : null,
            'recovery_codes' => session('recovery_codes'),
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $request->session()->put(self::PENDING, Totp::generateSecret());

        return redirect()->route('settings.two-factor');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $secret = $request->session()->get(self::PENDING);

        if (! is_string($secret) || ! Totp::verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('The code is not valid.')]);
        }

        $codes = Totp::recoveryCodes();
        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();
        $request->session()->forget(self::PENDING);
        app(AuditLogger::class)->log('auth.two_factor_enabled', $request->user());

        return redirect()->route('settings.two-factor')->with('recovery_codes', $codes)->with('success', __('Two-factor sign-in is on.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $request->user()->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        app(AuditLogger::class)->log('auth.two_factor_disabled', $request->user());

        return redirect()->route('settings.two-factor')->with('success', __('Two-factor sign-in is off.'));
    }
}
