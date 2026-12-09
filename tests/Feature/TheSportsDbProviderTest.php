<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\MatchStatistic;
use App\Models\Team;
use App\Services\Football\FootballDataService;
use App\Services\Football\FootballProvider;
use App\Services\Football\TheSportsDbProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TheSportsDbProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_thesportsdb_is_the_default_provider(): void
    {
        config([
            'football.provider' => 'thesportsdb',
            'football.sportsdb_key' => '123',
        ]);

        $this->assertInstanceOf(TheSportsDbProvider::class, app(FootballProvider::class));
    }

    public function test_events_by_date_are_normalised_for_the_football_service(): void
    {
        Http::fake([
            '*eventsday.php*' => Http::response([
                'events' => [[
                    'idEvent' => '2274279',
                    'strTimestamp' => '2025-12-09T19:45:00',
                    'strEvent' => 'Barnet vs Bristol Rovers',
                    'idLeague' => '4397',
                    'strLeague' => 'English League 2',
                    'strLeagueBadge' => 'https://example.test/league.png',
                    'strSeason' => '2025-2026',
                    'intRound' => '19',
                    'idHomeTeam' => '134402',
                    'strHomeTeam' => 'Barnet',
                    'strHomeTeamBadge' => 'https://example.test/barnet.png',
                    'idAwayTeam' => '134358',
                    'strAwayTeam' => 'Bristol Rovers',
                    'intHomeScore' => '4',
                    'intAwayScore' => '0',
                    'strVenue' => 'The Hive Stadium',
                    'strCountry' => 'England',
                    'strStatus' => 'FT',
                ]],
            ]),
        ]);

        $fixtures = $this->provider()->fixturesByDate('2025-12-09');

        $this->assertCount(1, $fixtures);

        $fixture = $fixtures[0];

        $this->assertSame('2274279', $fixture['provider_id']);
        $this->assertSame('2025-12-09T19:45:00+00:00', $fixture['kickoff_at']);
        $this->assertSame('FT', $fixture['status_short']);
        $this->assertSame('The Hive Stadium', $fixture['venue']);
        $this->assertSame('4397', $fixture['league']['provider_id']);
        $this->assertSame(2025, $fixture['league']['season']);
        $this->assertSame('19', $fixture['league']['round']);
        $this->assertSame('134402', $fixture['home']['provider_id']);
        $this->assertSame(4, $fixture['goals']['home']);
        $this->assertSame(0, $fixture['goals']['away']);

        $this->assertDatabaseHas('sports_api_logs', [
            'provider' => 'thesportsdb',
            'endpoint' => 'eventsday.php',
            'success' => true,
        ]);
    }

    public function test_live_scores_are_normalised(): void
    {
        Http::fake([
            '*livescore.php*' => Http::response([
                'livescore' => [[
                    'idEvent' => '2630476',
                    'idLeague' => '5959',
                    'strLeague' => 'Italian Coppa Italia Serie D',
                    'idHomeTeam' => '140295',
                    'strHomeTeam' => 'Turris',
                    'idAwayTeam' => '156665',
                    'strAwayTeam' => 'Modica',
                    'intHomeScore' => '1',
                    'intAwayScore' => '0',
                    'strStatus' => '2H',
                    'strProgress' => '67',
                    'strTimestamp' => '2026-12-09T13:30:00',
                ]],
            ]),
        ]);

        $fixtures = $this->provider()->liveFixtures();

        $this->assertCount(1, $fixtures);
        $this->assertSame('2H', $fixtures[0]['status_short']);
        $this->assertSame(67, $fixtures[0]['minute']);
        $this->assertSame(1, $fixtures[0]['goals']['home']);
    }

    public function test_event_statistics_are_stored_per_team(): void
    {
        Http::fake([
            '*lookupeventstats.php*' => Http::response([
                'eventstats' => [
                    ['strStat' => 'Ball Possession', 'intHome' => '55', 'intAway' => '45'],
                    ['strStat' => 'Total Shots', 'intHome' => '18', 'intAway' => '9'],
                    ['strStat' => 'Shots on Goal', 'intHome' => '11', 'intAway' => '3'],
                    ['strStat' => 'Corner Kicks', 'intHome' => '7', 'intAway' => '2'],
                    ['strStat' => 'Yellow Cards', 'intHome' => '1', 'intAway' => '3'],
                    ['strStat' => 'expected_goals', 'intHome' => '1.75', 'intAway' => '0.8'],
                ],
            ]),
        ]);

        $fixture = Fixture::factory()->finished(2, 1)->create(['provider_id' => '2274279']);

        $service = new FootballDataService($this->provider());
        $service->syncFixtureDetails($fixture->fresh());

        $home = MatchStatistic::where('fixture_id', $fixture->id)
            ->where('team_id', $fixture->home_team_id)
            ->firstOrFail();
        $away = MatchStatistic::where('fixture_id', $fixture->id)
            ->where('team_id', $fixture->away_team_id)
            ->firstOrFail();

        $this->assertSame(55, $home->possession);
        $this->assertSame(18, $home->shots);
        $this->assertSame(11, $home->shots_on_target);
        $this->assertSame(7, $home->corners);
        $this->assertSame('1.75', $home->xg);
        $this->assertSame(45, $away->possession);
        $this->assertSame(3, $away->yellow_cards);
        $this->assertSame('0.80', $away->xg);
    }

    public function test_injuries_and_odds_are_not_requested(): void
    {
        Http::fake();

        $this->assertSame([], $this->provider()->injuries(2274279));
        $this->assertNull($this->provider()->odds(2274279));

        Http::assertNothingSent();
    }

    public function test_sync_reuses_existing_teams_and_leagues_by_name(): void
    {
        Http::fake();

        $league = League::factory()->create([
            'name' => 'Premier League',
            'provider_id' => 'espn:eng.1:2026',
        ]);
        $home = Team::factory()->create([
            'name' => 'Arsenal',
            'slug' => 'arsenal',
            'provider_id' => null,
        ]);
        $away = Team::factory()->create([
            'name' => 'Chelsea',
            'slug' => 'chelsea',
            'provider_id' => null,
        ]);

        $service = new FootballDataService($this->provider());
        $fixture = $service->persistFixture([
            'provider_id' => '900001',
            'kickoff_at' => '2026-12-12T15:00:00+00:00',
            'status_short' => 'NS',
            'minute' => null,
            'venue' => 'Emirates Stadium',
            'league' => [
                'provider_id' => '4328',
                'name' => 'English Premier League',
                'country' => 'England',
                'logo' => null,
                'season' => 2026,
                'round' => '16',
            ],
            'home' => ['provider_id' => '133604', 'name' => 'Arsenal', 'logo' => null],
            'away' => ['provider_id' => '133610', 'name' => 'Chelsea', 'logo' => null],
            'goals' => ['home' => null, 'away' => null],
            'half_time' => ['home' => null, 'away' => null],
            'raw' => [],
        ]);

        $this->assertSame($league->id, $fixture->league_id);
        $this->assertSame($home->id, $fixture->home_team_id);
        $this->assertSame($away->id, $fixture->away_team_id);
        $this->assertSame(2, Team::count());
        $this->assertSame(1, League::count());
    }

    public function test_sync_reuses_a_fixture_imported_by_another_source(): void
    {
        Http::fake();

        $league = League::factory()->create(['name' => 'Premier League']);
        $home = Team::factory()->create(['name' => 'Arsenal', 'slug' => 'arsenal']);
        $away = Team::factory()->create(['name' => 'Chelsea', 'slug' => 'chelsea']);

        $existing = Fixture::factory()->create([
            'provider_id' => 'espn:eng.1:401925394',
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => '2026-12-12 15:00:00',
        ]);

        $service = new FootballDataService($this->provider());
        $fixture = $service->persistFixture([
            'provider_id' => '900002',
            'kickoff_at' => '2026-12-12T15:30:00+00:00',
            'status_short' => 'NS',
            'minute' => null,
            'venue' => null,
            'league' => [
                'provider_id' => '4328',
                'name' => 'Premier League',
                'country' => 'England',
                'logo' => null,
                'season' => 2026,
                'round' => null,
            ],
            'home' => ['provider_id' => '133604', 'name' => 'Arsenal', 'logo' => null],
            'away' => ['provider_id' => '133610', 'name' => 'Chelsea', 'logo' => null],
            'goals' => ['home' => null, 'away' => null],
            'half_time' => ['home' => null, 'away' => null],
            'raw' => [],
        ]);

        $this->assertSame($existing->id, $fixture->id);
        $this->assertSame('900002', $fixture->provider_id);
        $this->assertSame(1, Fixture::count());
    }

    private function provider(): TheSportsDbProvider
    {
        return new TheSportsDbProvider(
            apiKey: '123',
            baseUrl: 'https://www.thesportsdb.com/api/v1/json',
            timeout: 5,
            retryTimes: 1,
            cacheTtl: 60,
        );
    }
}
