<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Services\MultiSport\ApiBasketballClient;
use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\Prediction\TrainingDatasetBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MultiSportImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_sports_imports_and_updates_espn_basketball_fixtures(): void
    {
        Http::fake([
            'site.web.api.espn.com/apis/site/v2/sports/basketball/nba/scoreboard*' => Http::response([
                'events' => [[
                    'id' => '123',
                    'date' => '2026-12-24T00:00:00Z',
                    'name' => 'Detroit Pistons at Atlanta Hawks',
                    'shortName' => 'DET @ ATL',
                    'season' => ['year' => 2027],
                    'competitions' => [[
                        'status' => [
                            'period' => 4,
                            'type' => ['name' => 'STATUS_FINAL', 'state' => 'post', 'completed' => true],
                        ],
                        'venue' => ['fullName' => 'State Farm Arena'],
                        'competitors' => [
                            [
                                'id' => '1',
                                'homeAway' => 'home',
                                'score' => '112',
                                'team' => [
                                    'id' => '1',
                                    'displayName' => 'Atlanta Hawks',
                                    'abbreviation' => 'ATL',
                                    'logo' => 'https://cdn.test/atl.png',
                                ],
                            ],
                            [
                                'id' => '2',
                                'homeAway' => 'away',
                                'score' => '104',
                                'team' => [
                                    'id' => '2',
                                    'displayName' => 'Detroit Pistons',
                                    'abbreviation' => 'DET',
                                    'logo' => 'https://cdn.test/det.png',
                                ],
                            ],
                        ],
                    ]],
                ]],
            ]),
        ]);

        $this->artisan('betly:sync-sports', [
            '--sports' => 'basketball',
            '--days-back' => 0,
            '--days-forward' => 0,
            '--sleep' => 0,
        ])->assertExitCode(0);

        $fixture = Fixture::query()->where('provider_id', 'espn:basketball:nba:123')->first();

        $this->assertNotNull($fixture);
        $this->assertSame('basketball', $fixture->sport);
        $this->assertSame(FixtureStatus::Finished, $fixture->status);
        $this->assertSame(112, $fixture->home_score);
        $this->assertSame(104, $fixture->away_score);
        $this->assertSame('NBA', $fixture->league->name);
        $this->assertSame('basketball', $fixture->league->sport);
        $this->assertSame('Atlanta Hawks', $fixture->homeTeam->name);
        $this->assertSame('basketball', $fixture->homeTeam->sport);

        // Re-syncing the same provider row updates in place rather than duplicating.
        $this->artisan('betly:sync-sports', [
            '--sports' => 'basketball',
            '--days-back' => 0,
            '--days-forward' => 0,
            '--sleep' => 0,
        ])->assertExitCode(0);

        $this->assertSame(1, Fixture::query()->where('provider_id', 'espn:basketball:nba:123')->count());
    }

    public function test_api_basketball_import_stores_half_time_scores_from_quarters(): void
    {
        Http::fake([
            'v1.basketball.api-sports.io/games*' => Http::response([
                'results' => 1,
                'response' => [[
                    'id' => 508366,
                    'date' => '2026-12-23T20:00:00+00:00',
                    'status' => ['long' => 'Game Finished', 'short' => 'FT'],
                    'league' => ['id' => 242, 'name' => 'Serie A2', 'season' => '2026-2027'],
                    'country' => ['name' => 'Italy'],
                    'teams' => [
                        'home' => ['id' => 6044, 'name' => 'Vigevano'],
                        'away' => ['id' => 7460, 'name' => 'Mestre'],
                    ],
                    'scores' => [
                        'home' => [
                            'quarter_1' => 14, 'quarter_2' => 25, 'quarter_3' => 11, 'quarter_4' => 21,
                            'total' => 71,
                        ],
                        'away' => [
                            'quarter_1' => 27, 'quarter_2' => 24, 'quarter_3' => 21, 'quarter_4' => 19,
                            'total' => 91,
                        ],
                    ],
                ]],
            ]),
        ]);

        $client = new ApiBasketballClient('test-key', 'https://v1.basketball.api-sports.io');
        $rows = $client->gamesForDate(now());

        $this->assertCount(1, $rows);
        $this->assertSame(39, $rows[0]['ht_home_score']);
        $this->assertSame(51, $rows[0]['ht_away_score']);

        $result = app(MultiSportFixtureImporter::class)->importRows($rows);
        $this->assertSame(1, $result['created']);

        $fixture = Fixture::query()->where('provider_id', 'api-basketball:basketball:508366')->firstOrFail();
        $this->assertSame(39, $fixture->ht_home_score);
        $this->assertSame(51, $fixture->ht_away_score);
        $this->assertSame(71, $fixture->home_score);
        $this->assertSame(91, $fixture->away_score);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'v1.basketball.api-sports.io/games'));
    }

    public function test_training_dataset_is_scoped_to_the_requested_sport(): void
    {
        $footballLeague = League::factory()->create(['sport' => 'football']);
        $basketballLeague = League::factory()->create(['sport' => 'basketball']);

        $football = Fixture::factory()->finished(2, 1)->create([
            'league_id' => $footballLeague->id,
            'sport' => 'football',
            'kickoff_at' => now()->subDays(2),
        ]);

        $basketball = Fixture::factory()->finished(112, 104)->create([
            'league_id' => $basketballLeague->id,
            'sport' => 'basketball',
            'kickoff_at' => now()->subDays(2),
        ]);

        $matches = app(TrainingDatasetBuilder::class)->build(false, null, 'basketball')['matches'];

        $this->assertCount(1, $matches);
        $this->assertSame($basketball->id, $matches[0]['fixture_id']);
        $this->assertNotSame($football->id, $matches[0]['fixture_id']);
        $this->assertSame('basketball', $matches[0]['features']['fixture']['sport']);
    }
}
