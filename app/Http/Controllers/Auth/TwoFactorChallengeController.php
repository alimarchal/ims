<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auth\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Second login step for users with TOTP enabled: a 6-digit code or one single-use recovery code. Pending login expires after 5 minutes. */
class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactorChallenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ]);

        $user = $this->pendingUser($request) ?? throw ValidationException::withMessages(['code' => __('Your sign-in expired. Please sign in again.')]);
        $pending = $request->session()->get(LoginController::TWO_FACTOR_SESSION);

        if (! empty($data['recovery_code'])) {
            $codes = $user->two_factor_recovery_codes ?? [];
            $given = strtolower(trim($data['recovery_code']));

            if (! in_array($given, $codes, true)) {
                throw ValidationException::withMessages(['recovery_code' => __('The recovery code is not valid.')]);
            }

            $user->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$given]))])->save();
        } elseif (empty($data['code']) || ! Totp::verify((string) $user->two_factor_secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('The code is not valid.')]);
        }

        return LoginController::completeLogin($request, $user, (bool) $pending['remember']);
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(LoginController::TWO_FACTOR_SESSION);

        if (! is_array($pending) || ($pending['at'] ?? 0) < time() - 300) {
            return null;
        }

        return User::query()->whereKey($pending['id'])->where('is_active', true)->first();
    }
}
