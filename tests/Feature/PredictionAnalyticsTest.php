<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\PredictionHistory;
use App\Services\Prediction\PredictionAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PredictionAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_accuracy_breaks_down_by_market_and_league(): void
    {
        $this->seed();

        $league = League::factory()->create(['name' => 'Test League']);
        $kickoff = now()->subDay();

        foreach ([
            ['market' => 'Match Result', 'category' => 'result', 'status' => 'won'],
            ['market' => 'Match Result', 'category' => 'result', 'status' => 'lost'],
            ['market' => 'Both Teams To Score', 'category' => 'goals', 'status' => 'won'],
            ['market' => 'Over 2.5 Goals', 'category' => 'goals', 'status' => 'void'],
            ['market' => 'Correct Score', 'category' => 'score', 'status' => 'pending'],
        ] as $index => $row) {
            PredictionHistory::create([
                'fixture_id' => null,
                'league_id' => $league->id,
                'fixture_label' => 'Alpha vs Beta',
                'league_name' => $league->name,
                'market_name' => $row['market'],
                'market_category' => $row['category'],
                'outcome_label' => 'Home Win',
                'probability' => 55,
                'confidence' => 'high',
                'status' => $row['status'],
                'kickoff_at' => $kickoff,
                'settled_at' => $row['status'] === 'pending' ? null : now()->subHours($index),
                'snapshot' => ['actual_outcome' => 'Home Win'],
            ]);
        }

        $service = app(PredictionAnalyticsService::class);
        $overview = $service->overview();

        $this->assertSame(3, $overview['total']);
        $this->assertSame(2, $overview['wins']);
        $this->assertSame(66.7, $overview['accuracy']);
        $this->assertSame(1, $overview['void']);
        $this->assertSame(1, $overview['pending']);

        $byMarket = $service->byMarket()->keyBy('market');
        $this->assertSame(50.0, $byMarket['Match Result']['accuracy']);
        $this->assertSame(100.0, $byMarket['Both Teams To Score']['accuracy']);

        $byLeague = $service->byLeague()->first();
        $this->assertSame('Test League', $byLeague['league']);
        $this->assertSame(66.7, $byLeague['accuracy']);

        $this->assertCount(1, $service->byConfidence());
        $this->assertNotEmpty($service->timeline('daily'));
    }
}
