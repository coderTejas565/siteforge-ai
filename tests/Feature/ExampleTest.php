<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_redirects_to_business_creation_page(): void
    {
        $this->get('/')
            ->assertRedirect(route('businesses.create'));
    }

    public function test_guests_are_redirected_to_login_when_accessing_business_creation(): void
    {
        $this->get(route('businesses.create'))
            ->assertRedirect(route('login'));
    }
}
