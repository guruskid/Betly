<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Models\League;
use App\Models\MatchStatistic;
use App\Models\Role;
use App\Models\SportsApiLog;
use App\Models\Team;
use App\Models\User;
use App\Services\Football\FootballDataService;
use App\Services\Football\FootballProvider;
use App\Services\Football\SportApiClient;
use App\Services\Prediction\FixtureFeatureBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SportApiSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'football.sportapi_key' => 'test-key',
            'football.sportapi_base_url' => 'https://sportapi.ai/api',
        ]);
    }

    public function test_confirmed_lineups_are_stored_and_become_model_features(): void
    {
        [$league, $home, $away] = $this->teams();

        $previous = Fixture::factory()->finished(1, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subWeek(),
            'is_demo' => false,
        ]);

        foreach ([['Alpha Keeper', true, 90], ['Bravo Back', true, 90], ['Charlie Bench', false, 20]] as [$name, $starter, $minutes]) {
            FixtureLineup::query()->create([
                'fixture_id' => $previous->id,
                'team_id' => $home->id,
                'player_name' => $name,
                'player_key' => FixtureLineup::keyFor($name),
                'is_starter' => $starter,
                'mins_played' => $minutes,
                'source' => 'sportapi',
            ]);
        }

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addHours(2),
            'is_demo' => false,
        ]);

        $this->fakeSportApi([$fixture]);

        $this->artisan('betly:sync-sportapi', [
            '--lineups' => true,
            '--days' => 1,
            '--window' => 240,
            '--limit' => 10,
        ])->assertExitCode(0);

        $this->assertSame(3, FixtureLineup::query()->where('fixture_id', $fixture->id)->count());
        $this->assertNotEmpty($fixture->fresh()->external_payload['sportapi_fixture_id'] ?? null);

        $features = app(FixtureFeatureBuilder::class)->build($fixture->fresh(), null, null, false);

        $this->assertTrue($features['home']['lineup_available']);
        $this->assertSame(2, $features['home']['starters']);
        $this->assertSame(0.5, $features['home']['previous_starter_continuity']);
        $this->assertSame(1, $features['home']['previous_starter_changes']);
        $this->assertSame(0.5, $features['home']['key_starter_continuity']);
        $this->assertFalse($features['away']['lineup_available']);
    }

    public function test_sportapi_provider_normalises_and_persists_live_fixtures(): void
    {
        config(['football.provider' => 'sportapi']);

        $kickoff = now()->subHour();

        Http::fake([
            '*/fixtures/date/*' => Http::response([
                'success' => true,
                'data' => [[
                    'id' => 123456,
                    'home_id' => 311,
                    'away_id' => 352,
                    'home_team' => 'Arsenal',
                    'away_team' => 'Leeds United',
                    'home_score' => 2,
                    'away_score' => 1,
                    'status' => 'LIVE',
                    'minute' => 63,
                    'kickoff_utc' => $kickoff->copy()->utc()->toIso8601String(),
                    'league_id' => 24,
                    'league_name' => 'Premier League',
                    'league_zone' => 'England',
                ]],
            ]),
        ]);

        $provider = app(FootballProvider::class);
        $this->assertSame('sportapi', $provider->name());

        $rows = $provider->fixturesByDate(now()->toDateString());
        $this->assertCount(1, $rows);
        $this->assertSame('LIVE', $rows[0]['status_short']);
        $this->assertSame(2, $rows[0]['goals']['home']);
        $this->assertSame(63, $rows[0]['minute']);

        $result = app(FootballDataService::class)->syncFixtures(0, 0);

        $this->assertSame(1, $result['fixtures']);

        $fixture = Fixture::query()->where('provider_id', 'sportapi:123456')->first();

        $this->assertNotNull($fixture);
        $this->assertSame(FixtureStatus::Live, $fixture->status);
        $this->assertSame('Arsenal', $fixture->homeTeam->name);
        $this->assertSame('Leeds United', $fixture->awayTeam->name);
        $this->assertSame('Premier League', $fixture->league->name);
        $this->assertSame(2, $fixture->home_score);
        $this->assertSame(1, $fixture->away_score);
        $this->assertFalse($fixture->is_demo);
    }

    public function test_fixture_sync_preserves_enrichment_payload(): void
    {
        config(['football.provider' => 'sportapi']);

        $league = League::factory()->create(['name' => 'Premier League', 'country' => 'England', 'is_active' => true]);
        $home = Team::factory()->create(['name' => 'Arsenal']);
        $away = Team::factory()->create(['name' => 'Leeds United']);

        $fixture = Fixture::factory()->create([
            'provider_id' => 'sportapi:999001',
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subHour(),
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 1,
            'external_payload' => [
                'odds' => ['home' => 1.8, 'draw' => 3.6, 'away' => 4.2],
                'sportapi_fixture_id' => 999001,
                'lineups_synced_at' => now()->toIso8601String(),
            ],
        ]);

        Http::fake([
            '*/fixtures/date/*' => Http::response([
                'success' => true,
                'data' => [[
                    'id' => 999001,
                    'home_id' => 311,
                    'away_id' => 352,
                    'home_team' => 'Arsenal',
                    'away_team' => 'Leeds United',
                    'home_score' => 2,
                    'away_score' => 1,
                    'status' => 'FT',
                    'minute' => null,
                    'kickoff_utc' => now()->subHour()->utc()->toIso8601String(),
                    'league_id' => 24,
                    'league_name' => 'Premier League',
                    'league_zone' => 'England',
                ]],
            ]),
        ]);

        app(FootballDataService::class)->syncFixtures(0, 0);

        $fixture->refresh();

        $this->assertSame(1.8, $fixture->external_payload['odds']['home']);
        $this->assertSame(999001, $fixture->external_payload['sportapi_fixture_id']);
        $this->assertNotNull($fixture->external_payload['lineups_synced_at'] ?? null);
    }

    public function test_match_statistics_are_merged_into_existing_rows(): void
    {
        [$league, $home, $away] = $this->teams();

        $fixture = Fixture::factory()->finished(2, 1)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subHours(4),
            'is_demo' => false,
        ]);

        MatchStatistic::query()->create([
            'fixture_id' => $fixture->id,
            'team_id' => $home->id,
            'is_home' => true,
            'xg' => 1.84,
            'corners' => 7,
        ]);

        $this->fakeSportApi([$fixture]);

        $this->artisan('betly:sync-sportapi', [
            '--stats' => true,
            '--finished-days' => 1,
            '--limit' => 10,
        ])->assertExitCode(0);

        $homeStats = MatchStatistic::query()
            ->where('fixture_id', $fixture->id)
            ->where('team_id', $home->id)
            ->first();

        $this->assertSame(13, $homeStats->shots);
        $this->assertSame(6, $homeStats->shots_on_target);
        $this->assertSame(512, $homeStats->passes);
        $this->assertSame(85.3, (float) $homeStats->pass_accuracy);
        $this->assertSame(4, $homeStats->saves);
        $this->assertSame(1.84, (float) $homeStats->xg);
        $this->assertSame(7, $homeStats->corners);
    }

    public function test_finished_matches_can_be_backfilled_with_lineups(): void
    {
        [$league, $home, $away] = $this->teams();

        $fixture = Fixture::factory()->finished(1, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subDays(3),
            'is_demo' => false,
        ]);

        $this->fakeSportApi([$fixture]);

        $this->artisan('betly:sync-sportapi', [
            '--backfill-lineups' => true,
            '--history-days' => 7,
            '--limit' => 10,
        ])->assertExitCode(0);

        $this->assertSame(3, FixtureLineup::query()->where('fixture_id', $fixture->id)->count());
        $this->assertNotNull($fixture->fresh()->external_payload['lineups_synced_at'] ?? null);
    }

    public function test_admin_can_view_and_trigger_sportapi_enrichment(): void
    {
        $this->seed();

        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.integrations.football'))
            ->assertOk()
            ->assertSee('SportAPI enrichment')
            ->assertSee('API-Football supplement');

        $this->actingAs($admin)
            ->post(route('admin.integrations.football.sportapi-sync'))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_sportapi_retries_a_transient_failure(): void
    {
        Http::fakeSequence()
            ->push(['success' => false], 500)
            ->push(['success' => true, 'data' => []], 200);

        $rows = app(SportApiClient::class)->fixturesByDate('2026-12-10');

        $this->assertSame([], $rows);
        $this->assertSame(1, SportsApiLog::query()->where('provider', 'sportapi')->count());
        $this->assertSame(200, SportsApiLog::query()->where('provider', 'sportapi')->value('status_code'));
    }

    public function test_command_is_a_no_op_without_an_api_key(): void
    {
        config(['football.sportapi_key' => null]);

        $this->artisan('betly:sync-sportapi', ['--lineups' => true])->assertExitCode(0);
    }

    /**
     * @return array{0: League, 1: Team, 2: Team}
     */
    private function teams(): array
    {
        $league = League::factory()->create(['name' => 'Premier League', 'country' => 'England']);
        $home = Team::factory()->create(['name' => 'Arsenal']);
        $away = Team::factory()->create(['name' => 'Leeds United']);

        return [$league, $home, $away];
    }

    /**
     * @param  array<int, Fixture>  $fixtures
     */
    private function fakeSportApi(array $fixtures): void
    {
        Http::fake(function ($request) use ($fixtures) {
            $url = $request->url();

            if (str_contains($url, '/fixtures/date/')) {
                $date = substr($url, (int) strrpos($url, '/') + 1);

                $rows = collect($fixtures)
                    ->filter(fn (Fixture $fixture): bool => $fixture->kickoff_at
                        ->copy()
                        ->setTimezone('Europe/Berlin')
                        ->toDateString() === $date)
                    ->map(fn (Fixture $fixture): array => [
                        'id' => 900000 + $fixture->id,
                        'home_team' => $fixture->homeTeam->name,
                        'away_team' => $fixture->awayTeam->name,
                        'kickoff_utc' => $fixture->kickoff_at->copy()->utc()->toIso8601String(),
                        'league_id' => 24,
                        'status' => $fixture->status->value === 'finished' ? 'FT' : 'Scheduled',
                    ])
                    ->values()
                    ->all();

                return Http::response(['success' => true, 'date' => $date, 'data' => $rows]);
            }

            if (str_ends_with($url, '/lineups')) {
                return Http::response([
                    'success' => true,
                    'available' => true,
                    'data' => [
                        'home' => [
                            'starters' => [
                                ['name' => 'Alpha Keeper', 'position' => 'Goalkeeper', 'shirt' => 1, 'is_captain' => true, 'mins_played' => 90],
                                ['name' => 'Delta New', 'position' => 'Defender', 'shirt' => 4, 'is_captain' => false, 'mins_played' => 90],
                            ],
                            'subs' => [
                                ['name' => 'Echo Sub', 'position' => 'Substitute', 'shirt' => 12, 'is_captain' => false, 'mins_played' => 5],
                            ],
                        ],
                        'away' => [
                            'starters' => [],
                            'subs' => [],
                        ],
                    ],
                ]);
            }

            if (str_ends_with($url, '/stats')) {
                return Http::response([
                    'success' => true,
                    'available' => true,
                    'data' => [
                        'home' => [
                            'shots' => 13,
                            'shots_on_target' => 6,
                            'shots_off_target' => 7,
                            'fouls' => 12,
                            'total_passes' => 512,
                            'pass_accuracy' => 85.3,
                            'tackles' => 12,
                            'tackle_success' => 66.7,
                            'saves' => 4,
                            'yellow_cards' => 1,
                        ],
                        'away' => [
                            'shots' => 11,
                            'shots_on_target' => 5,
                            'shots_off_target' => 6,
                            'fouls' => 20,
                            'total_passes' => 356,
                            'pass_accuracy' => 78.9,
                            'tackles' => 10,
                            'tackle_success' => 60,
                            'saves' => 4,
                            'yellow_cards' => 4,
                        ],
                    ],
                ]);
            }

            return Http::response(['success' => false], 404);
        });
    }
}
