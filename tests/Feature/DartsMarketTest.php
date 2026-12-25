<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use App\Services\MultiSport\SportyBetDartsClient;
use App\Services\Prediction\FixtureFeatureBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DartsMarketTest extends TestCase
{
    use RefreshDatabase;

    public function test_sportybet_darts_event_odds_include_winner_and_checkout_total(): void
    {
        Http::fake([
            '*/api/gh/factsCenter/event*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'markets' => [
                        ['id' => '186', 'desc' => 'Winner', 'outcomes' => [
                            ['id' => '4', 'desc' => 'Home', 'odds' => 1.33],
                            ['id' => '5', 'desc' => 'Away', 'odds' => 3.14],
                        ]],
                        ['id' => '1260', 'desc' => '1st leg checkout total', 'specifier' => 'total=40.5|legnr=1', 'outcomes' => [
                            ['id' => '12', 'desc' => 'Over 40.5', 'odds' => 1.93],
                            ['id' => '13', 'desc' => 'Under 40.5', 'odds' => 1.78],
                        ]],
                    ],
                ],
            ]),
        ]);

        $odds = (new SportyBetDartsClient)->eventOdds('sr:match:77222360');

        $this->assertNotNull($odds);
        $this->assertSame(1.33, $odds['home']);
        $this->assertSame(3.14, $odds['away']);
        $this->assertSame([
            'source' => 'sportybet',
            'line' => 40.5,
            'over' => 1.93,
            'under' => 1.78,
        ], $odds['checkout_total']);
    }

    public function test_darts_feature_builder_exposes_winner_and_checkout_prior(): void
    {
        $league = League::factory()->create(['name' => 'PDC World Championship', 'sport' => 'darts']);
        $home = Team::factory()->create(['name' => 'Player A', 'sport' => 'darts']);
        $away = Team::factory()->create(['name' => 'Player B', 'sport' => 'darts']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'darts',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
            'external_payload' => [
                'odds' => ['source' => 'sportybet', 'home' => 1.72, 'away' => 2.0],
                'darts_odds' => ['source' => 'sportybet', 'line' => 40.5, 'over' => 1.93, 'under' => 1.78],
            ],
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertTrue($features['market']['available']);
        $this->assertGreaterThan(0.5, $features['market']['home_probability']);
        $this->assertSame(40.5, $features['market']['first_leg_checkout_line']);
        $this->assertGreaterThan(0.5, $features['market']['first_leg_checkout_under_probability']);
    }
}
