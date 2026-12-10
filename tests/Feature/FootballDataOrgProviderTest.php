<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Services\Football\FootballDataOrgProvider;
use App\Services\Football\FootballDataService;
use App\Services\Football\FootballProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FootballDataOrgProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_football_data_org_is_the_default_provider(): void
    {
        config([
            'football.provider' => 'football-data-org',
            'football.data_org_key' => 'test-token',
        ]);

        $this->assertInstanceOf(FootballDataOrgProvider::class, app(FootballProvider::class));
    }

    public function test_matches_are_normalised_and_persisted(): void
    {
        $provider = new FootballDataOrgProvider('test-token', 'https://api.football-data.org/v4');

        Http::fake([
            'https://api.football-data.org/v4/matches*' => Http::response([
                'matches' => [[
                    'id' => 998877,
                    'utcDate' => '2026-02-14T15:00:00Z',
                    'status' => 'FINISHED',
                    'matchday' => 25,
                    'stage' => 'REGULAR_SEASON',
                    'competition' => [
                        'id' => 2021,
                        'code' => 'PL',
                        'name' => 'Premier League',
                        'emblem' => 'https://crests.example/pl.png',
                    ],
                    'season' => ['startDate' => '2025-08-15'],
                    'homeTeam' => ['id' => 57, 'name' => 'Arsenal FC', 'crest' => 'https://crests.example/arsenal.png'],
                    'awayTeam' => ['id' => 61, 'name' => 'Chelsea FC', 'crest' => 'https://crests.example/chelsea.png'],
                    'score' => [
                        'fullTime' => ['home' => 2, 'away' => 1],
                        'halfTime' => ['home' => 1, 'away' => 0],
                    ],
                ]],
            ]),
        ]);

        $rows = $provider->fixturesByDate('2026-02-14');

        $this->assertCount(1, $rows);
        $this->assertSame('football-data-org:PL:998877', $rows[0]['provider_id']);
        $this->assertSame('FT', $rows[0]['status_short']);
        $this->assertSame('Premier League', $rows[0]['league']['name']);
        $this->assertSame(2, $rows[0]['goals']['home']);
        $this->assertSame(1, $rows[0]['goals']['away']);

        $fixture = app(FootballDataService::class)->persistFixture($rows[0]);

        $this->assertInstanceOf(Fixture::class, $fixture);
        $this->assertSame('football-data-org:PL:998877', $fixture->provider_id);
        $this->assertSame('finished', $fixture->status->value);
        $this->assertSame(2, $fixture->home_score);
        $this->assertSame(1, $fixture->away_score);
        $this->assertSame('Premier League', $fixture->league->name);
        $this->assertSame('Arsenal FC', $fixture->homeTeam->name);
    }

    public function test_missing_key_leaves_the_provider_unconfigured(): void
    {
        $provider = new FootballDataOrgProvider(null, 'https://api.football-data.org/v4');

        $this->assertFalse($provider->isConfigured());
        $this->assertSame([], $provider->fixturesByDate('2026-02-14'));
    }
}
