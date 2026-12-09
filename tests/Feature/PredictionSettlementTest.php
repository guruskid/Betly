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
