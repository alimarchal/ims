<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** The root sends guests to the sign-in page (the app has no public home page). */
    public function test_the_root_sends_guests_to_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');
    }
}
