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

    public function test_how_it_works_and_responsible_gambling_pages_are_public(): void
    {
        $this->seed();

        $this->get('/how-it-works')->assertOk()->assertSee('Dixon–Coles');
        $this->get('/responsible-gambling')->assertOk()->assertSee('18+');
    }
}
