<?php

namespace Tests\Feature\Access;

/** "My settings": profile, password, two-factor, appearance and notifications pages for every signed-in user. */
test('every user reaches the settings pages', function () {
    $i = $this->institute();
    $teacher = $this->staff($i['company'], ['teacher'], [$i['branch']]);

    $this->actingAs($teacher)->get('/settings')->assertRedirect('/settings/profile');
    $this->actingAs($teacher)->get('/profile')->assertRedirect('/settings/profile');
    foreach (['/settings/profile' => 'Settings/Profile', '/settings/password' => 'Auth/ChangePassword', '/settings/two-factor' => 'Auth/TwoFactorSetup',
        '/settings/appearance' => 'Settings/Appearance', '/settings/notifications' => 'Settings/Notifications'] as $url => $component) {
        $this->actingAs($teacher)->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component));
    }
});

test('profile update saves name email phone and language', function () {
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
    $this->assertSame('+923001234567', $clerk->phone, 'stored canonical (E.164)');
    $this->assertSame('ur', $clerk->locale);
    $this->assertDatabaseHas('activity_log', ['event' => 'user.profile_updated']);
    $this->assertSame('taken@example.test', $taken->fresh()->email);
});

test('password change from settings returns to settings', function () {
    $i = $this->institute();
    $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

    $this->actingAs($clerk)->put('/account/password', ['current_password' => 'secret-123', 'password' => 'N3w-strong-pass!', 'password_confirmation' => 'N3w-strong-pass!'])
        ->assertRedirect('/settings/password');
});
