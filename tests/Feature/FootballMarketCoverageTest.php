<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Services\Bookmakers\BookingCodeResolver;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\Bookmakers\MarketAvailability;
use App\Services\Bookmakers\SlipTextParser;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FootballMarketCoverageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_football_derived_market_names_map_to_canonical_codes(): void
    {
        $resolver = app(BookingCodeResolver::class);

        $this->assertSame(['second_half_result', 'home'], $resolver->canonicalCodes('2nd Half - 1X2', 'Home'));
        $this->assertSame(['over_under_4_5', 'under_4_5'], $resolver->canonicalCodes('Over/Under', 'Under 4.5'));
        $this->assertSame(['point_spread', 'away'], $resolver->canonicalCodes('Handicap 0:2', 'Away (0:2)'));
        $this->assertSame(2.0, $resolver->canonicalLine('Handicap 0:2', 'Away (0:2)'));
        $this->assertSame(['home_clean_sheet', 'no'], $resolver->canonicalCodes('Home Team Clean Sheet', 'No'));
        $this->assertSame(['ht_over_under_2_5', 'under_2_5'], $resolver->canonicalCodes('1st Half - Over/Under', 'Under 2.5'));
        $this->assertSame(['ht_over_under_2_5', 'under_2_5'], $resolver->canonicalCodes('1st Half - Over/Under', 'Under 3'));
        $this->assertSame(['home_team_streak_3', 'no'], $resolver->canonicalCodes('Home Team To Score 3 or More Goals in a Row', 'No'));
        $this->assertSame(['highest_scoring_half', 'second_half'], $resolver->canonicalCodes('Highest Scoring Half', '2nd half'));
        $this->assertSame(['highest_scoring_half', 'first_half'], $resolver->canonicalCodes('Highest Scoring Half', '1st half'));
        $this->assertSame(['highest_scoring_half', 'tie'], $resolver->canonicalCodes('Highest Scoring Half', 'Tie'));
        $this->assertSame(['away_team_streak_3', 'no'], $resolver->canonicalCodes('Away Team To Score 3 or More Goals in a Row', 'No'));
        $this->assertSame(['any_team_streak_3', 'no'], $resolver->canonicalCodes('Any Team To Score 3 or More Goals in a Row', 'No'));
        $this->assertSame(['any_team_streak_3', 'yes'], $resolver->canonicalCodes('Any Team To Score 3 or More Goals in a Row', 'Yes'));
        $this->assertSame(['draw_or_over_2_5', 'yes'], $resolver->canonicalCodes('Draw or Over 2.5', 'Yes'));
        $this->assertSame(['away_or_over_2_5', 'yes'], $resolver->canonicalCodes('Away or Over 2.5', 'Yes'));
        $this->assertSame(['double_chance_under_4_5', 'draw_or_away'], $resolver->canonicalCodes('Double Chance & Over/Under 4.5', 'Draw/Away & Under 4.5'));
        $this->assertSame(['ht_double_chance', 'home_or_draw'], $resolver->canonicalCodes('1st Half - Double Chance', 'Home or Draw'));
        $this->assertSame(['second_half_double_chance', 'home_or_away'], $resolver->canonicalCodes('2nd Half - Double Chance', 'Home or Away'));
        $this->assertSame(['multigoals', '2_4'], $resolver->canonicalCodes('Multigoals', '2-4'));
        $this->assertSame(['second_half_multigoals', '1_3'], $resolver->canonicalCodes('2nd Half - Multigoals', '1-3'));
        $this->assertSame(['home_multigoals', '1_3'], $resolver->canonicalCodes('Home Multigoals', '1-3'));
        $this->assertSame(['away_multigoals', '1_3'], $resolver->canonicalCodes('Away Multigoals', '1-3'));
        $this->assertSame(['home_lead_by_one', 'yes'], $resolver->canonicalCodes('Home Team to lead by 1 Goal at any time', 'Yes'));
        $this->assertSame(['first_leg_checkout_total', 'under'], $resolver->canonicalCodes('1st leg checkout total', 'Under 40.5'));
        $this->assertSame(40.5, $resolver->canonicalLine('1st leg checkout total', 'Under 40.5'));
        $this->assertSame(['away_team_goals', 'over'], $resolver->canonicalCodes('Goal Bounds - Away', '1-3+'));
        $this->assertSame(0.5, $resolver->canonicalLine('Goal Bounds - Away', '1-3+'));
        $this->assertSame([null, null], $resolver->canonicalCodes('1X2 - 2UP', 'Home'));
        $this->assertSame(['double_chance_1up', 'draw_or_away'], $resolver->canonicalCodes('Double Chance - 1UP', 'Draw or Away'));
        $this->assertSame(['double_chance_1up', 'home_or_draw'], $resolver->canonicalCodes('Double Chance - 1UP', 'Home or Draw'));
        $this->assertSame(['away_lead_by_one', 'yes'], $resolver->canonicalCodes('1X2 - 1UP', 'Away'));
        $this->assertSame(['home_lead_by_one', 'yes'], $resolver->canonicalCodes('1X2 - 1UP', 'Home'));
        $this->assertSame(['away_win_either_half', 'yes'], $resolver->canonicalCodes('Away Team to Win Either Half', 'Yes'));
        $this->assertSame(['home_win_either_half', 'no'], $resolver->canonicalCodes('Home Team to Win Either Half', 'No'));
        $this->assertSame(['both_halves_under_1_5', 'no'], $resolver->canonicalCodes('Both Halves Under 1.5', 'No'));
        $this->assertSame(['draw_or_btts', 'yes'], $resolver->canonicalCodes('Draw or GG', 'Yes'));
        $this->assertSame(['away_win_to_nil', 'no'], $resolver->canonicalCodes('Away Team to Win to Nil', 'No'));
        $this->assertSame(['home_win_to_nil', 'yes'], $resolver->canonicalCodes('Home Team to Win to Nil', 'Yes'));
        $this->assertSame(['excluded_goals_away', '1'], $resolver->canonicalCodes('Excluded Number of Goals - Away', '1'));
        $this->assertSame(['excluded_goals_first_half', '1'], $resolver->canonicalCodes('Excluded Number of Goals - First Half', '1'));
        $this->assertSame(['excluded_goals_home', '3plus'], $resolver->canonicalCodes('Excluded Number of Goals - Home', '3+'));
        $this->assertSame(['over_under_5_5', 'under_5_5'], $resolver->canonicalCodes('Over/Under', 'Under 6'));
        $this->assertSame(['over_under_5_5', 'over_5_5'], $resolver->canonicalCodes('Over/Under', 'Over 5.5'));
    }

    public function test_bookmaker_support_includes_half_time_goal_lines(): void
    {
        $manager = app(BookmakerManager::class);

        foreach (['bet9ja', 'betking', 'sportybet'] as $bookmaker) {
            $supported = $manager->supportedMarketCodes($bookmaker);

            foreach (['ht_over_under_0_5', 'ht_over_under_1_5', 'ht_over_under_2_5'] as $market) {
                $this->assertContains($market, $supported, "{$bookmaker} should book {$market}");
            }
        }

        $this->assertNotContains('ht_over_under_3_5', $manager->supportedMarketCodes('bet9ja'));
        $this->assertNotContains('ht_over_under_3_5', $manager->supportedMarketCodes('betking'));
        $this->assertNotContains('ht_over_under_3_5', $manager->supportedMarketCodes('sportybet'));
    }

    public function test_complete_bookmaker_snapshot_absence_is_definitive(): void
    {
        $fixture = Fixture::factory()->create([
            'external_payload' => [
                'odds_bookmakers' => [
                    'betking' => [
                        'markets' => [
                            'match_result' => ['home' => 2.48, 'draw' => 3.25, 'away' => 2.77],
                        ],
                        'markets_complete' => true,
                    ],
                ],
            ],
        ]);

        $this->assertTrue(MarketAvailability::supportsSelection(
            $fixture,
            'betking',
            'match_result',
            'home',
        ));
        $this->assertFalse(MarketAvailability::supportsSelection(
            $fixture,
            'betking',
            'home_win_either_half',
            'no',
        ));
    }

    public function test_team_total_markets_resolve_the_named_side(): void
    {
        $parser = app(SlipTextParser::class);

        $away = $parser->parse('Raja Casablanca vs Wydad AC | Wydad AC Over/Under | Over 0.5')[0] ?? null;
        $aliasedAway = $parser->parse('Petrojet vs Future | Modern Sport FC Over/Under | Over 0.5')[0] ?? null;

        $this->assertSame('away_team_goals', $away['market_code'] ?? null);
        $this->assertSame('over', $away['outcome_code'] ?? null);
        $this->assertSame(0.5, $away['line'] ?? null);
        $this->assertSame('away_team_goals', $aliasedAway['market_code'] ?? null);
    }

    public function test_bookmaker_team_alias_matches_cardiff_metropolitan(): void
    {
        $this->assertTrue(TeamNameMatcher::matches('Cardiff Metropolitan University FC', 'Cardiff Met'));
        $this->assertTrue(TeamNameMatcher::matches('Cardiff Met', 'Cardiff Metropolitan University FC'));
        $this->assertTrue(TeamNameMatcher::matches('Hapoel Jerusalem FC', 'Hapoel Katamon'));
        $this->assertTrue(TeamNameMatcher::matches('Hapoel Katamon', 'Hapoel Jerusalem FC'));
        $this->assertTrue(TeamNameMatcher::matches('GD Chaves', 'Chaves'));
        $this->assertTrue(TeamNameMatcher::matches('SCU Torreense', 'Torreense'));
        $this->assertTrue(TeamNameMatcher::matches('Tranmere Rovers FC', 'Tranmere Rovers'));
        $this->assertTrue(TeamNameMatcher::matches('Stevenage FC', 'Stevenage'));
        $this->assertTrue(TeamNameMatcher::matches('Reading FC', 'Reading'));
        $this->assertTrue(TeamNameMatcher::matches('Heart of Midlothian FC', 'Hearts'));
        $this->assertTrue(TeamNameMatcher::matches('Hibernian FC', 'Hibernian'));
    }
}
