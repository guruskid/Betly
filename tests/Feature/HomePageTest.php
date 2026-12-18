<?php

namespace Tests\Feature;

use App\Models\Fixture;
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

    public function test_home_page_has_canonical_and_ignores_fixture_and_filter_query_variants(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create();

        $canonical = '<link rel="canonical" href="'.route('home').'">';

        $this->get('/')
            ->assertOk()
            ->assertSee('<meta name="robots" content="index, follow">', false)
            ->assertSee($canonical, false);

        $this->get('/?fixture='.$fixture->id)
            ->assertOk()
            ->assertSee($canonical, false);

        // Stale fixture and league ids render the page instead of redirecting.
        $this->get('/?fixture=999999')
            ->assertOk()
            ->assertSee($canonical, false);

        $this->get('/?league=999999')
            ->assertOk()
            ->assertSee($canonical, false);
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
