<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class ExampleTest extends DuskTestCase
{
    public function test_public_homepage_displays_club_branding(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/')
                ->assertTitleContains('TJ Sokol Kbely C & E')
                ->assertSee('TIME-OUT!');
        });
    }
}
