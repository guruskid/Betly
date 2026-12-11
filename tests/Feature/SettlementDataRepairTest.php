<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
use App\Services\Football\EspnStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SettlementDataRepairTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_espn_summary_enriches_half_time_corners_and_cards(): void
    {
        [$fixture] = $this->fixtureWithTeams('UEFA Europa League', 'Marseille', 'Celta');

        Http::fake([
            '*/uefa.europa/scoreboard*' => Http::response([
                'events' => [[
                    'id' => '401915495',
                    'date' => $fixture->kickoff_at->copy()->utc()->toIso8601String(),
                    'competitions' => [[
                        'competitors' => [
                            ['homeAway' => 'home', 'team' => ['displayName' => 'Marseille']],
                            ['homeAway' => 'away', 'team' => ['displayName' => 'Celta Vigo']],
                        ],
                    ]],
                ]],
            ]),
            '*/uefa.europa/summary*' => Http::response([
                'header' => [
                    'competitions' => [[
                        'competitors' => [
                            ['homeAway' => 'home', 'linescores' => [['displayValue' => '0'], ['displayValue' => '1']]],
                            ['homeAway' => 'away', 'linescores' => [['displayValue' => '0'], ['displayValue' => '1']]],
                        ],
                    ]],
                ],
                'boxscore' => [
                    'teams' => [
                        [
                            'team' => ['displayName' => 'Marseille'],
                            'statistics' => [
                                ['name' => 'wonCorners', 'displayValue' => '3'],
                                ['name' => 'yellowCards', 'displayValue' => '2'],
                                ['name' => 'redCards', 'displayValue' => '0'],
                                ['name' => 'possessionPct', 'displayValue' => '56.5'],
                                ['name' => 'totalShots', 'displayValue' => '13'],
                                ['name' => 'shotsOnTarget', 'displayValue' => '5'],
                            ],
                        ],
                        [
                            'team' => ['displayName' => 'Celta Vigo'],
                            'statistics' => [
                                ['name' => 'wonCorners', 'displayValue' => '3'],
                                ['name' => 'yellowCards', 'displayValue' => '0'],
                                ['name' => 'redCards', 'displayValue' => '0'],
                                ['name' => 'possessionPct', 'displayValue' => '43.5'],
                                ['name' => 'totalShots', 'displayValue' => '9'],
                                ['name' => 'shotsOnTarget', 'displayValue' => '5'],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $this->assertTrue(app(EspnStatsService::class)->enrich($fixture));

        $fixture->refresh();

        $this->assertSame(0, $fixture->ht_home_score);
        $this->assertSame(0, $fixture->ht_away_score);
        $this->assertSame(3, $fixture->statistics()->where('is_home', true)->value('corners'));
        $this->assertSame(3, $fixture->statistics()->where('is_home', false)->value('corners'));
        $this->assertSame(2, $fixture->statistics()->where('is_home', true)->value('yellow_cards'));
    }

    public function test_repair_command_re_settles_void_half_time_predictions(): void
    {
        [$fixture] = $this->fixtureWithTeams('Test League', 'Home FC', 'Away FC', finished: true);
        $fixture->forceFill([
            'home_score' => 2,
            'away_score' => 0,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
            'updated_at' => now(),
        ])->save();

        $market = PredictionMarket::factory()->create([
            'code' => 'ht_result',
            'name' => 'Half-time Result',
            'is_active' => true,
        ]);

        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win at Half-time',
            'is_recommended' => true,
            'probability' => 55,
        ]);

        PredictionResult::create([
            'prediction_id' => $prediction->id,
            'status' => PredictionStatus::Void,
            'actual_outcome' => 'Void — Half-time score unavailable',
            'resolved_at' => now()->subHour(),
        ]);

        PredictionHistory::create([
            'prediction_id' => $prediction->id,
            'fixture_id' => $fixture->id,
            'league_id' => $fixture->league_id,
            'fixture_label' => $fixture->fixtureLabel(),
            'league_name' => $fixture->league->name,
            'market_name' => $market->name,
            'market_category' => $market->category,
            'outcome_label' => $prediction->outcome_label,
            'probability' => $prediction->probability,
            'confidence' => $prediction->confidence->value,
            'status' => PredictionStatus::Void,
            'kickoff_at' => $fixture->kickoff_at,
            'settled_at' => now()->subHour(),
            'snapshot' => ['market_code' => 'ht_result'],
        ]);

        $this->artisan('betly:repair-settlements', [
            '--fixture' => $fixture->id,
            '--days' => 1,
            '--limit' => 1,
        ])->assertExitCode(0);

        $this->assertSame(PredictionStatus::Won, $prediction->fresh()->result->status);
        $this->assertSame(PredictionStatus::Won, PredictionHistory::where('prediction_id', $prediction->id)->first()->status);
        $this->assertSame('HT Home Win', PredictionHistory::where('prediction_id', $prediction->id)->first()->snapshot['actual_outcome']);
    }

    /**
     * @return array{0: Fixture}
     */
    private function fixtureWithTeams(
        string $leagueName,
        string $homeName,
        string $awayName,
        bool $finished = false,
    ): array {
        $league = League::factory()->create([
            'name' => $leagueName,
            'country' => 'Europe',
            'is_active' => true,
        ]);
        $home = Team::factory()->create(['name' => $homeName]);
        $away = Team::factory()->create(['name' => $awayName]);

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subHours(3),
            'status' => $finished ? FixtureStatus::Finished : FixtureStatus::Scheduled,
            'home_score' => $finished ? 1 : null,
            'away_score' => $finished ? 1 : null,
            'is_demo' => false,
        ]);

        return [$fixture->load(['league', 'homeTeam', 'awayTeam'])];
    }
}
