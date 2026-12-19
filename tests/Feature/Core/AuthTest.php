<?php

namespace Tests\Feature\Core;

use App\Models\Platform\Setting;
use App\Support\Auth\Totp;
use App\Support\Tenancy\CurrentTenant;

class AuthTest extends CoreTestCase
{
    public function test_login_logout_and_generic_failure(): void
    {
        $i = $this->institute('Gamma', 'GAMMA');

        $this->post('/login', ['email' => 'gamma.owner@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'GAMMA.owner@example.test', 'password' => 'secret-123'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($i['owner']);
        $this->assertDatabaseHas('activity_log', ['event' => 'auth.login']);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_is_throttled(): void
    {
        $this->institute('Delta', 'DELTA');

        for ($n = 0; $n < 5; $n++) {
            $this->post('/login', ['email' => 'delta.owner@example.test', 'password' => 'nope']);
        }

        $this->post('/login', ['email' => 'delta.owner@example.test', 'password' => 'secret-123'])->assertStatus(429);
    }

    public function test_inactive_user_cannot_login_and_is_signed_out(): void
    {
        $i = $this->institute();
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']], 'clerk@example.test');
        $clerk->forceFill(['is_active' => false])->save();

        $this->post('/login', ['email' => 'clerk@example.test', 'password' => 'secret-123'])->assertSessionHasErrors('email');
        $this->actingAs($clerk)->get('/dashboard')->assertRedirect('/login');
    }

    public function test_temporary_password_must_be_changed_first(): void
    {
        $i = $this->institute();
        $i['owner']->forceFill(['password_changed_at' => null])->save();

        $this->actingAs($i['owner'])->get('/admin/users')->assertRedirect('/account/password');
        $this->actingAs($i['owner'])->get('/account/password')->assertOk()->assertInertia(fn ($p) => $p->component('Auth/ChangePassword')->where('forced', true));

        $this->actingAs($i['owner'])->put('/account/password', [
            'current_password' => 'secret-123', 'password' => 'NewSecret99', 'password_confirmation' => 'NewSecret99',
        ])->assertRedirect('/dashboard');

        $this->actingAs($i['owner']->fresh())->get('/admin/users')->assertOk();
    }

    public function test_password_max_age_setting_forces_change(): void
    {
        $i = $this->institute();
        app(CurrentTenant::class)->runAs($i['company']->id, null, fn () => Setting::put('security.password_max_age_days', 30));
        $i['owner']->forceFill(['password_changed_at' => now()->subDays(31)])->save();

        $this->actingAs($i['owner'])->get('/admin/users')->assertRedirect('/account/password');
    }

    public function test_two_factor_login(): void
    {
        $i = $this->institute('Echo', 'ECHO');
        $secret = Totp::generateSecret();
        $i['owner']->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => ['aaaa1111-bbbb2222'], 'two_factor_confirmed_at' => now()])->save();

        $this->post('/login', ['email' => 'echo.owner@example.test', 'password' => 'secret-123'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/two-factor-challenge', ['code' => Totp::code($secret)])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($i['owner']);

        $this->post('/logout');
        $this->post('/login', ['email' => 'echo.owner@example.test', 'password' => 'secret-123']);
        $this->post('/two-factor-challenge', ['recovery_code' => 'aaaa1111-bbbb2222'])->assertRedirect('/dashboard');
        $this->assertSame([], $i['owner']->fresh()->two_factor_recovery_codes);
    }

    public function test_settings_branch_override_wins(): void
    {
        $i = $this->institute();
        $b2 = $this->branch($i['company'], 'B2');
        $c = $i['company']->id;

        Setting::put('calendar.weekly_off_days', [5], branchId: $b2->id, companyId: $c);

        $this->assertSame([0], Setting::lookup('calendar.weekly_off_days', null, $c, $i['branch']->id));
        $this->assertSame([5], Setting::lookup('calendar.weekly_off_days', null, $c, $b2->id));
        $this->assertSame('PKR', Setting::lookup('locale.currency', null, $c));
        $this->assertNull(Setting::lookup('locale.currency'));   // no tenant: default
    }

    public function test_security_headers_and_csp_nonce(): void
    {
        $response = $this->get('/login')->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Login')->where('auth.user', null)->where('nav', []));
        $csp = $response->headers->get('Content-Security-Policy-Report-Only') ?? $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }
}
