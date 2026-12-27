<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use App\Services\Football\ApiFootballSupplementImporter;
use App\Services\Football\TeamNameResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiFootballSupplementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'football.api_key' => 'test-key',
            'football.base_url' => 'https://v3.football.api-sports.io',
            'football.provider' => 'sportapi',
            'football.api_football_season' => 2026,
        ]);
    }

    public function test_supplement_import_creates_missing_league_teams_and_fixtures(): void
    {
        config([
            'football.api_football_leagues' => [
                283 => ['name' => 'Romanian Liga I', 'country' => 'Romania'],
            ],
        ]);

        $kickoff = now()->addDay()->startOfHour();

        Http::fake([
            'v3.football.api-sports.io/*' => Http::response([
                'response' => [$this->apiRow(
                    id: 9001,
                    leagueId: 283,
                    leagueName: 'Liga I',
                    country: 'Romania',
                    home: 'FCSB',
                    away: 'CFR Cluj',
                    kickoff: $kickoff,
                )],
                'errors' => [],
            ]),
        ]);

        $result = app(ApiFootballSupplementImporter::class)->importDateRange(
            Carbon::today(),
            Carbon::today(),
            [283],
        );

        $this->assertSame(1, $result['created']);

        $league = League::query()->where('name', 'Romanian Liga I')->first();

        $this->assertNotNull($league);
        $this->assertSame('Romania', $league->country);
        $this->assertSame('api-football:283', $league->provider_id);

        $home = Team::query()->where('name', 'FCSB')->first();
        $away = Team::query()->where('name', 'CFR Cluj')->first();

        $this->assertSame('Romania', $home?->country);
        $this->assertSame('Romania', $away?->country);

        $fixture = Fixture::query()->where('provider_id', 'api-football:9001')->first();

        $this->assertNotNull($fixture);
        $this->assertTrue($fixture->league->is($league));
        $this->assertTrue($fixture->homeTeam->is($home));
        $this->assertTrue($fixture->awayTeam->is($away));
        $this->assertSame(FixtureStatus::Scheduled, $fixture->status);
        $this->assertFalse($fixture->is_demo);
        $this->assertSame(9001, $fixture->external_payload['api_football_fixture_id']);
        $this->assertSame(283, $fixture->external_payload['api_football_league_id']);
    }

    public function test_saudi_super_cup_is_covered_by_the_default_supplement(): void
    {
        $leagues = (array) config('football.api_football_leagues');

        $this->assertSame('Saudi Super Cup', $leagues[826]['name'] ?? null);
        $this->assertSame('Saudi Arabia', $leagues[826]['country'] ?? null);

        $kickoff = Carbon::today()->addHours(16);

        Http::fake([
            'v3.football.api-sports.io/*' => Http::response([
                'response' => [$this->apiRow(
                    id: 1660710,
                    leagueId: 826,
                    leagueName: 'Super Cup',
                    country: 'Saudi-Arabia',
                    home: 'Al-Ahli Jeddah',
                    away: 'Al-Nassr',
                    kickoff: $kickoff,
                    season: 2027,
                )],
                'errors' => [],
            ]),
        ]);

        $result = app(ApiFootballSupplementImporter::class)->importDateRange(
            Carbon::today(),
            Carbon::today(),
            [826],
        );

        $this->assertSame(1, $result['created']);

        $fixture = Fixture::query()->where('provider_id', 'api-football:1660710')->first();

        $this->assertNotNull($fixture);
        $this->assertSame('Saudi Super Cup', $fixture->league->name);
        $this->assertSame('Saudi Arabia', $fixture->league->country);
        $this->assertSame('Al-Ahli Jeddah', $fixture->homeTeam->name);
        $this->assertSame('Al-Nassr', $fixture->awayTeam->name);
        $this->assertSame('Saudi Arabia', $fixture->homeTeam->country);
    }

    public function test_supplement_updates_primary_fixture_instead_of_duplicating_it(): void
    {
        $kickoff = Carbon::today()->addHours(18);

        $league = League::factory()->create([
            'name' => 'Colombian Primera A',
            'country' => 'Colombia',
            'provider_id' => 'sportapi:68094',
            'priority' => 10,
        ]);
        $home = Team::factory()->create(['name' => 'Real Cartagena', 'country' => 'Colombia', 'provider_id' => 'sportapi:501']);
        $away = Team::factory()->create(['name' => 'Envigado', 'country' => 'Colombia', 'provider_id' => 'sportapi:502']);

        $fixture = Fixture::factory()->create([
            'provider_id' => 'sportapi:555001',
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => $kickoff,
            'status' => FixtureStatus::Live,
            'home_score' => 1,
            'away_score' => 1,
            'external_payload' => ['odds' => ['home' => 1.9]],
            'is_demo' => false,
        ]);

        Http::fake([
            'v3.football.api-sports.io/*' => Http::response([
                'response' => [$this->apiRow(
                    id: 7701,
                    leagueId: 239,
                    leagueName: 'Primera A',
                    country: 'Colombia',
                    home: 'Real Cartagena',
                    away: 'Envigado',
                    kickoff: $kickoff,
                    status: 'FT',
                    homeScore: 3,
                    awayScore: 2,
                    htHome: 1,
                    htAway: 1,
                )],
                'errors' => [],
            ]),
        ]);

        app(ApiFootballSupplementImporter::class)->importDateRange(
            Carbon::today(),
            Carbon::today(),
            [239],
        );

        $this->assertSame(1, Fixture::query()->count());

        $fixture->refresh();

        $this->assertSame('sportapi:555001', $fixture->provider_id);
        $this->assertSame(FixtureStatus::Finished, $fixture->status);
        $this->assertSame(3, $fixture->home_score);
        $this->assertSame(2, $fixture->away_score);
        $this->assertSame(1, $fixture->ht_home_score);
        $this->assertSame(1.9, $fixture->external_payload['odds']['home']);
        $this->assertSame(7701, $fixture->external_payload['api_football_fixture_id']);
    }

    public function test_supplement_keeps_live_scores_current_for_owned_fixtures(): void
    {
        config([
            'football.api_football_leagues' => [
                303 => ['name' => 'UAE Division 1', 'country' => 'United Arab Emirates'],
            ],
        ]);

        $kickoff = now()->subHour();

        Http::fake([
            'v3.football.api-sports.io/*' => Http::sequence()
                ->push([
                    'response' => [$this->apiRow(
                        id: 9101,
                        leagueId: 303,
                        leagueName: 'Division 1',
                        country: 'United-Arab-Emirates',
                        home: 'Emirates Club',
                        away: 'Dibba Al Hisn',
                        kickoff: $kickoff,
                        status: '2H',
                        homeScore: 1,
                        awayScore: 0,
                        htHome: 0,
                        htAway: 0,
                    )],
                    'errors' => [],
                ])
                ->push([
                    'response' => [$this->apiRow(
                        id: 9101,
                        leagueId: 303,
                        leagueName: 'Division 1',
                        country: 'United-Arab-Emirates',
                        home: 'Emirates Club',
                        away: 'Dibba Al Hisn',
                        kickoff: $kickoff,
                        status: '2H',
                        homeScore: 2,
                        awayScore: 2,
                        htHome: 1,
                        htAway: 1,
                    )],
                    'errors' => [],
                ]),
        ]);

        $importer = app(ApiFootballSupplementImporter::class);
        $importer->importDateRange(Carbon::today(), Carbon::today(), [303]);

        $fixture = Fixture::query()->where('provider_id', 'api-football:9101')->firstOrFail();

        $this->assertSame(FixtureStatus::Live, $fixture->status);
        $this->assertSame(1, $fixture->home_score);
        $this->assertSame(0, $fixture->away_score);
        $this->assertSame(0, $fixture->ht_home_score);
        $this->assertSame(0, $fixture->ht_away_score);

        Cache::flush();

        $importer->importDateRange(Carbon::today(), Carbon::today(), [303]);
        $fixture->refresh();

        $this->assertSame(FixtureStatus::Live, $fixture->status);
        $this->assertSame(2, $fixture->home_score);
        $this->assertSame(2, $fixture->away_score);
        $this->assertSame(1, $fixture->ht_home_score);
        $this->assertSame(1, $fixture->ht_away_score);
    }

    public function test_same_named_clubs_are_kept_in_their_own_countries(): void
    {
        $portugal = Team::factory()->create(['name' => 'Nacional', 'country' => 'Portugal']);
        $resolver = app(TeamNameResolver::class);

        $uruguay = $resolver->resolveInCountry('Nacional', 'Uruguay');

        $this->assertNotSame($portugal->id, $uruguay->id);
        $this->assertSame('Uruguay', $uruguay->country);
        $this->assertTrue($resolver->resolveInCountry('Nacional', 'Uruguay')->is($uruguay));
        $this->assertTrue($resolver->resolveInCountry('Nacional', 'Portugal')->is($portugal));
    }

    public function test_sync_command_imports_the_configured_window(): void
    {
        config([
            'football.api_football_leagues' => [
                292 => ['name' => 'K League 1', 'country' => 'South Korea'],
            ],
        ]);

        Http::fake([
            'v3.football.api-sports.io/*' => Http::response([
                'response' => [$this->apiRow(
                    id: 6601,
                    leagueId: 292,
                    leagueName: 'K League 1',
                    country: 'South-Korea',
                    home: 'Ulsan HD',
                    away: 'FC Seoul',
                    kickoff: now()->addHours(3),
                )],
                'errors' => [],
            ]),
        ]);

        $this->artisan('betly:sync-api-football', [
            '--days-back' => 0,
            '--days-forward' => 0,
            '--leagues' => '292',
            '--no-live' => true,
        ])->assertExitCode(0);

        $fixture = Fixture::query()->where('provider_id', 'api-football:6601')->first();

        $this->assertNotNull($fixture);
        $this->assertSame('K League 1', $fixture->league->name);
        $this->assertSame('South Korea', $fixture->league->country);
        $this->assertSame('South Korea', $fixture->homeTeam->country);
    }

    public function test_history_command_imports_finished_results_for_training(): void
    {
        config([
            'football.api_football_leagues' => [
                283 => ['name' => 'Romanian Liga I', 'country' => 'Romania'],
            ],
        ]);

        Http::fake([
            'v3.football.api-sports.io/*' => Http::response([
                'response' => [$this->apiRow(
                    id: 8801,
                    leagueId: 283,
                    leagueName: 'Liga I',
                    country: 'Romania',
                    home: 'FCSB',
                    away: 'CFR Cluj',
                    kickoff: Carbon::parse('2025-08-10 18:00:00'),
                    status: 'FT',
                    homeScore: 2,
                    awayScore: 0,
                    htHome: 1,
                    htAway: 0,
                    season: 2025,
                )],
                'errors' => [],
            ]),
        ]);

        $this->artisan('betly:import-api-football', [
            '--leagues' => '283',
            '--from' => 2025,
            '--to' => 2025,
        ])->assertExitCode(0);

        $fixture = Fixture::query()->where('provider_id', 'api-football:8801')->first();

        $this->assertNotNull($fixture);
        $this->assertSame(FixtureStatus::Finished, $fixture->status);
        $this->assertSame(2, $fixture->home_score);
        $this->assertSame(0, $fixture->away_score);
        $this->assertSame(2025, $fixture->season);
    }

    /**
     * @return array<string, mixed>
     */
    private function apiRow(
        int $id,
        int $leagueId,
        string $leagueName,
        string $country,
        string $home,
        string $away,
        Carbon $kickoff,
        string $status = 'NS',
        ?int $homeScore = null,
        ?int $awayScore = null,
        ?int $htHome = null,
        ?int $htAway = null,
        int $season = 2026,
    ): array {
        return [
            'fixture' => [
                'id' => $id,
                'date' => $kickoff->copy()->utc()->toIso8601String(),
                'timezone' => 'UTC',
                'status' => ['short' => $status, 'elapsed' => null],
                'venue' => ['name' => 'Test Stadium'],
            ],
            'league' => [
                'id' => $leagueId,
                'name' => $leagueName,
                'country' => $country,
                'logo' => null,
                'season' => $season,
                'round' => 'Regular Season - 1',
            ],
            'teams' => [
                'home' => ['id' => $id * 10 + 1, 'name' => $home, 'logo' => null],
                'away' => ['id' => $id * 10 + 2, 'name' => $away, 'logo' => null],
            ],
            'goals' => ['home' => $homeScore, 'away' => $awayScore],
            'score' => ['halftime' => ['home' => $htHome, 'away' => $htAway]],
        ];
    }
}
