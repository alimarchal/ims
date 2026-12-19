<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Access\NavBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public const TWO_FACTOR_SESSION = 'login.two_factor';

    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'can_reset_password' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $user = User::query()->whereRaw('lower(email) = ?', [strtolower($data['email'])])->first();

        // one generic message for unknown e-mail, wrong password, disabled user or suspended institute (no account probing)
        if ($user === null || ! Hash::check($data['password'], $user->password) || ! $user->is_active
            || ($user->company_id !== null && ! Company::query()->whereKey($user->company_id)->where('is_active', true)->exists())) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put(self::TWO_FACTOR_SESSION, ['id' => $user->id, 'remember' => (bool) ($data['remember'] ?? false), 'at' => time()]);

            return redirect()->route('two-factor.challenge');
        }

        return self::completeLogin($request, $user, (bool) ($data['remember'] ?? false));
    }

    public static function completeLogin(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget([self::TWO_FACTOR_SESSION, 'current_branch_id']);

        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        app(AuditLogger::class)->log('auth.login', $user, [], 'Signed in', $user->company_id);

        return redirect()->intended(NavBuilder::landing($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
