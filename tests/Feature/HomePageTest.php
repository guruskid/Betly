<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_displays_the_hero_and_market_sections(): void
    {
        $this->seed();

        $this->get('/')
            ->assertOk()
            ->assertSee('Prediction desk')
            ->assertSee('Bet slip')
            ->assertSee('All predictions')
            ->assertSee('Sample data');
    }

    public function test_public_information_pages_are_available(): void
    {
        $this->seed();

        $this->get('/how-it-works')->assertOk()->assertSee('Dixon–Coles');
        $this->get('/responsible-gambling')->assertOk()->assertSee('18+');
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Nigeria Data Protection Act 2023')
            ->assertSee(config('betly.support_email'));
        $this->get('/support')
            ->assertOk()
            ->assertSee('We are here to')
            ->assertSee(config('betly.support_email'));
        $this->get('/terms')
            ->assertOk()
            ->assertSee('Terms of Service')
            ->assertSee('Betly is not a bookmaker')
            ->assertSee(config('betly.support_email'));
    }
}
