<?php

namespace Tests\Feature\Access;

use Tests\Feature\Core\CoreTestCase;

/** "My settings": profile, password, two-factor, appearance and notifications pages for every signed-in user. */
class AccountSettingsTest extends CoreTestCase
{
    public function test_every_user_reaches_the_settings_pages(): void
    {
        $i = $this->institute();
        $teacher = $this->staff($i['company'], ['teacher'], [$i['branch']]);

        $this->actingAs($teacher)->get('/settings')->assertRedirect('/settings/profile');
        $this->actingAs($teacher)->get('/profile')->assertRedirect('/settings/profile');
        foreach (['/settings/profile' => 'Settings/Profile', '/settings/password' => 'Auth/ChangePassword', '/settings/two-factor' => 'Auth/TwoFactorSetup',
            '/settings/appearance' => 'Settings/Appearance', '/settings/notifications' => 'Settings/Notifications'] as $url => $component) {
            $this->actingAs($teacher)->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component));
        }
    }

    public function test_profile_update_saves_name_email_phone_and_language(): void
    {
        $i = $this->institute();
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
        $taken = $this->staff($i['company'], ['receptionist'], [$i['branch']], 'taken@example.test');

        $this->actingAs($clerk)->from('/settings/profile')->put('/settings/profile', ['name' => 'Ayesha Khan', 'email' => 'taken@example.test', 'phone' => '', 'locale' => 'ur'])
            ->assertSessionHasErrors('email');

        $this->actingAs($clerk)->from('/settings/profile')->put('/settings/profile', ['name' => ' Ayesha Khan ', 'email' => 'Ayesha@Example.test', 'phone' => '0300-1234567', 'locale' => 'ur'])
            ->assertRedirect('/settings/profile')->assertSessionHasNoErrors();

        $clerk->refresh();
        $this->assertSame('Ayesha Khan', $clerk->name);
        $this->assertSame('ayesha@example.test', $clerk->email);
        $this->assertSame('0300-1234567', $clerk->phone);
        $this->assertSame('ur', $clerk->locale);
        $this->assertDatabaseHas('activity_log', ['event' => 'user.profile_updated']);
        $this->assertSame('taken@example.test', $taken->fresh()->email);
    }

    public function test_password_change_from_settings_returns_to_settings(): void
    {
        $i = $this->institute();
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

        $this->actingAs($clerk)->put('/account/password', ['current_password' => 'secret-123', 'password' => 'N3w-strong-pass!', 'password_confirmation' => 'N3w-strong-pass!'])
            ->assertRedirect('/settings/password');
    }
}
