<?php

namespace Tests\Feature;

use App\Services\Bookmakers\BookingCodeResolver;
use App\Services\Bookmakers\BookmakerManager;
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
        $this->assertSame(['away_team_goals', 'over'], $resolver->canonicalCodes('Goal Bounds - Away', '1-3+'));
        $this->assertSame(0.5, $resolver->canonicalLine('Goal Bounds - Away', '1-3+'));
        $this->assertSame([null, null], $resolver->canonicalCodes('1X2 - 2UP', 'Home'));
        $this->assertSame([null, null], $resolver->canonicalCodes('Double Chance - 1UP', 'Draw or Away'));
    }

    public function test_bookmaker_support_includes_half_time_goal_lines(): void
    {
        $manager = app(BookmakerManager::class);

        foreach (['bet9ja', 'betking', 'sportybet'] as $bookmaker) {
            $supported = $manager->supportedMarketCodes($bookmaker);

            foreach (['ht_over_under_0_5', 'ht_over_under_1_5', 'ht_over_under_2_5'] as $market) {
                $this->assertContains($market, $supported, "{$bookmaker} should book {$market}");
            }

            $this->assertNotContains('ht_over_under_3_5', $supported, "{$bookmaker} does not offer a 3.5 first-half line");
        }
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
    }
}
