<?php

namespace Tests\Feature;

use App\Models\Fixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PredictionHistoryBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_scores_finished_matches_and_marks_them_as_backtest(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->subDays(2),
            'status' => 'finished',
            'home_score' => 2,
            'away_score' => 0,
        ]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => true,
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 61.0, 'confidence' => 'medium'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 23.0, 'confidence' => 'low'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 16.0, 'confidence' => 'low'],
                            ],
                        ],
                        [
                            'code' => 'btts',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Both Teams To Score — Yes', 'probability' => 58.0, 'confidence' => 'low'],
                                ['code' => 'no', 'label' => 'Both Teams To Score — No', 'probability' => 42.0, 'confidence' => 'low'],
                            ],
                        ],
                    ],
                ]],
            ]),
        ]);

        $this->artisan('betly:backfill-history', ['--limit' => 10])->assertSuccessful();

        // The model's top pick per market is archived and settled from the score.
        $this->assertDatabaseHas('prediction_history', [
            'fixture_id' => $fixture->id,
            'outcome_label' => 'Home Win',
            'status' => 'won',
            'is_backtest' => true,
        ]);

        $this->assertDatabaseHas('prediction_history', [
            'fixture_id' => $fixture->id,
            'outcome_label' => 'Both Teams To Score — Yes',
            'status' => 'lost',
            'is_backtest' => true,
        ]);

        // Backfilled rows are settled, never left pending.
        $this->assertDatabaseMissing('prediction_history', [
            'fixture_id' => $fixture->id,
            'status' => 'pending',
        ]);

        // A second run must not duplicate rows or re-score the match.
        $this->artisan('betly:backfill-history', ['--limit' => 10])->assertSuccessful();

        $this->assertSame(2, \DB::table('prediction_history')->where('fixture_id', $fixture->id)->count());
    }
}
