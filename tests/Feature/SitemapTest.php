<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_lists_public_discovery_urls_and_excludes_private_pages(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
        ]);

        $response = $this->get('/sitemap.xml');

        $response
            ->assertOk()
            ->assertHeader('content-type', 'application/xml; charset=UTF-8')
            ->assertSee(route('home'))
            ->assertSee(route('predictions.index'))
            ->assertSee(route('teams.show', $fixture->homeTeam))
            ->assertSee(route('leagues.show', $fixture->league))
            ->assertSee(route('predictions.show', $fixture))
            ->assertSee(route('privacy'))
            ->assertSee(route('support'))
            ->assertSee(route('pricing'))
            ->assertSee(route('analyzer.index'))
            ->assertSee('<lastmod>', false)
            ->assertDontSee(route('dashboard'))
            ->assertDontSee(route('builder.index'))
            ->assertDontSee(route('admin.dashboard'));
    }
}
