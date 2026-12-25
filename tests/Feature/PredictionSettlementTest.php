<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PredictionSettlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_finished_fixture_is_settled_and_archived_immutably(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'kickoff_at' => now()->subHours(2),
            'home_score' => 2,
            'away_score' => 1,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
        ]);

        $predictions = [
            ['code' => 'match_result', 'outcome' => 'home', 'label' => 'Home Win', 'expected' => 'won'],
            ['code' => 'match_result', 'outcome' => 'draw', 'label' => 'Draw', 'expected' => 'lost'],
            ['code' => 'over_under_2_5', 'outcome' => 'over_2_5', 'label' => 'Over 2.5 Goals', 'expected' => 'won'],
            ['code' => 'over_under_2_5', 'outcome' => 'under_2_5', 'label' => 'Under 2.5 Goals', 'expected' => 'lost'],
            ['code' => 'btts', 'outcome' => 'yes', 'label' => 'Both Teams To Score — Yes', 'expected' => 'won'],
            ['code' => 'correct_score', 'outcome' => '2_1', 'label' => '2-1', 'expected' => 'won'],
            ['code' => 'draw_no_bet', 'outcome' => 'home_dnb', 'label' => 'Home (Draw No Bet)', 'expected' => 'won'],
        ];

        $created = collect($predictions)->map(function (array $row) use ($fixture): Prediction {
            $market = PredictionMarket::where('code', $row['code'])->firstOrFail();

            return Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => $row['outcome'],
                'outcome_label' => $row['label'],
                'probability' => 62.4,
                'is_recommended' => true,
            ]);
        });

        $service = app(PredictionSettlementService::class);
        $this->assertSame(7, $service->settleFixture($fixture));
        $this->assertSame(7, PredictionHistory::count());

        foreach ($predictions as $index => $row) {
            $this->assertDatabaseHas('prediction_results', [
                'prediction_id' => $created[$index]->id,
                'status' => $row['expected'],
            ]);
        }

        $fixture->refresh();
        $this->assertTrue($created->every(fn (Prediction $prediction): bool => $prediction->fresh()->locked_at !== null));

        $snapshot = PredictionHistory::where('prediction_id', $created[0]->id)->firstOrFail();
        $this->assertSame('won', $snapshot->status->value);
        $this->assertSame(62.4, (float) $snapshot->probability);

        // A correction after settlement must not rewrite history.
        $fixture->update(['home_score' => 0, 'away_score' => 4, 'ht_home_score' => 0, 'ht_away_score' => 2]);
        $this->assertSame(0, $service->settleFixture($fixture->fresh()));

        $this->assertDatabaseHas('prediction_results', ['prediction_id' => $created[0]->id, 'status' => 'won']);
        $this->assertSame(7, PredictionHistory::count());
    }

    public function test_result_or_total_and_double_chance_combos_settle_from_the_score(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'kickoff_at' => now()->subHours(2),
            'home_score' => 2,
            'away_score' => 1,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
        ]);

        $rows = [
            ['draw_or_over_2_5', 'yes', 'yes', 'won'],
            ['away_or_over_2_5', 'no', 'no', 'lost'],
            ['home_or_over_2_5', 'yes', 'yes', 'won'],
            ['double_chance_under_4_5', 'draw_or_away', 'Draw or Away', 'lost'],
            ['double_chance_over_4_5', 'home_or_away', 'Home or Away', 'lost'],
            ['multigoals', '2_4', '2-4', 'won'],
            ['home_multigoals', '1_3', '1-3', 'won'],
            ['away_multigoals', '1_3', '1-3', 'won'],
            ['second_half_multigoals', '1_3', '1-3', 'won'],
            ['ht_double_chance', 'home_or_draw', 'Home or Draw', 'won'],
            ['second_half_double_chance', 'draw_or_away', 'Draw or Away', 'won'],
            ['double_chance_1up', 'home_or_draw', 'Home or Draw', 'won'],
            ['over_under_5_5', 'under_5_5', 'Under 5.5', 'won'],
            ['home_win_either_half', 'yes', 'Yes', 'won'],
            ['away_win_either_half', 'no', 'No', 'won'],
            ['both_halves_under_1_5', 'no', 'No', 'won'],
            ['draw_or_btts', 'yes', 'Yes', 'won'],
            ['home_win_to_nil', 'no', 'No', 'won'],
            ['away_win_to_nil', 'no', 'No', 'won'],
            ['excluded_goals_home', '1', '1', 'won'],
            ['excluded_goals_away', '2', '2', 'won'],
            ['excluded_goals_first_half', '2', '2', 'won'],
        ];

        $predictions = collect($rows)->map(function (array $row) use ($fixture): Prediction {
            $market = PredictionMarket::where('code', $row[0])->firstOrFail();

            return Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => $row[1],
                'outcome_label' => $row[2],
            ]);
        });

        app(PredictionSettlementService::class)->settleFixture($fixture);

        foreach ($rows as $index => $row) {
            $this->assertDatabaseHas('prediction_results', [
                'prediction_id' => $predictions[$index]->id,
                'status' => $row[3],
            ]);
        }
    }

    public function test_draw_no_bet_is_void_when_the_match_is_drawn(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'kickoff_at' => now()->subHours(2),
            'home_score' => 1,
            'away_score' => 1,
            'ht_home_score' => 0,
            'ht_away_score' => 0,
        ]);

        $market = PredictionMarket::where('code', 'draw_no_bet')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_dnb',
            'outcome_label' => 'Home (Draw No Bet)',
        ]);

        app(PredictionSettlementService::class)->settleFixture($fixture);

        $this->assertDatabaseHas('prediction_results', [
            'prediction_id' => $prediction->id,
            'status' => 'void',
        ]);
    }
}
