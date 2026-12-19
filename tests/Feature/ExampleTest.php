<?php

namespace Tests\Feature;

/** The root sends guests to the sign-in page (the app has no public home page). */
test('the root sends guests to sign in', function () {
    $this->get('/')->assertRedirect('/login');
});
