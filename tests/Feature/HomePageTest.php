<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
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

    public function test_prediction_builder_is_noindexed_with_a_clean_canonical(): void
    {
        $this->seed();

        $canonical = '<link rel="canonical" href="'.route('builder.index').'">';

        $this->get('/builder')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee($canonical, false);

        $this->get('/builder?bookmaker=sportybet')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee($canonical, false);
    }

    public function test_home_and_methodology_pages_expose_structured_data(): void
    {
        $this->seed();

        $this->get('/')
            ->assertOk()
            ->assertSee('"@type":"Organization"', false)
            ->assertSee('"@type":"WebSite"', false)
            ->assertSee('"@type":"SearchAction"', false)
            ->assertSee('<meta property="og:site_name" content="Betly">', false);

        $this->get('/how-it-works')
            ->assertOk()
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('Football prediction questions, answered')
            ->assertSee('Is Betly a bookmaker?');

        $this->get('/bookmakers')
            ->assertOk()
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('Booking-code questions, answered');
    }

    public function test_home_bet_slip_only_offers_bookmakers_listing_every_pick(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => [
                    'betking' => ['match_result' => ['home' => 1.8, 'draw' => 3.4, 'away' => 4.4]],
                ],
            ],
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'is_recommended' => true,
        ]);

        $this->post(route('builder.add', $prediction))->assertRedirect();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Create BetKing slip')
            ->assertDontSee('Create SportyBet slip')
            ->assertDontSee('Create Bet9ja slip')
            ->assertDontSee('manual slip');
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
