<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketOddsSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_upcoming_fixtures_are_enriched_with_bookmaker_odds(): void
    {
        $this->seed();

        $league = League::factory()->create(['name' => 'Premier League', 'country' => 'England']);
        $home = Team::factory()->create(['name' => 'Liverpool']);
        $away = Team::factory()->create(['name' => 'Leeds United']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
            'is_demo' => false,
        ]);

        Http::fake([
            '*/PalimpsestAjax/GetSports*' => Http::response([
                'R' => 'OK',
                'D' => ['PAL' => ['1' => ['SG' => ['11058' => [
                    'SG_DESC' => 'England',
                    'G' => ['170880' => ['G_DESC' => 'Premier League', 'D' => $fixture->kickoff_at->toDateTimeString()]],
                ]]]]],
            ]),
            '*/PalimpsestAjax/GetEventsInGroup*' => Http::response([
                'R' => 'OK',
                'D' => ['E' => [[
                    'ID' => 123456,
                    'C' => '3456',
                    'DS' => 'Liverpool - Leeds United',
                    'STARTDATE' => $fixture->kickoff_at->toDateTimeString(),
                    'SG' => 'England',
                    'GN' => 'Premier League',
                    'O' => ['S_1X2_1' => '1.8', 'S_1X2_X' => '3.7', 'S_1X2_2' => '4.4'],
                ]]],
            ]),
            '*/PalimpsestAjax/GetEvent*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'ID' => 123456,
                    'O' => [
                        'S_1X2_1' => '1.80',
                        'S_1X2_X' => '3.70',
                        'S_1X2_2' => '4.40',
                        'S_DC_1X' => '1.25',
                        'S_DNB_1' => '1.42',
                        'S_GGNG_Y' => '1.90',
                        'S_OU@2.5_O' => '1.72',
                        'S_OU@2.5_U' => '2.10',
                    ],
                ],
            ]),
        ]);

        $this->artisan('betly:sync-market-odds', ['--days' => 2, '--limit' => 10])->assertExitCode(0);

        $odds = $fixture->fresh()->external_payload['odds'] ?? null;

        $this->assertIsArray($odds);
        $this->assertSame(1.8, $odds['home']);
        $this->assertSame(3.7, $odds['draw']);
        $this->assertSame(4.4, $odds['away']);
        $this->assertSame(1.72, $odds['over_2_5']);
        $this->assertSame('bet9ja', $odds['source']);
        $this->assertSame(1.25, $odds['markets']['double_chance']['home_or_draw']);
        $this->assertSame(1.42, $odds['markets']['draw_no_bet']['home_dnb']);
        $this->assertSame(1.9, $odds['markets']['btts']['yes']);
        $this->assertSame(1.72, $odds['markets']['over_under_2_5']['over_2_5']);
    }
}
