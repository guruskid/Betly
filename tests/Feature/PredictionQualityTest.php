<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\MatchStatistic;
use App\Models\Prediction;
use App\Models\TeamForm;
use App\Services\Prediction\PredictionQualityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PredictionQualityTest extends TestCase
{
    use RefreshDatabase;

    public function test_quality_metadata_reports_only_available_fixture_data(): void
    {
        $fixture = Fixture::factory()->create();
        TeamForm::query()->create([
            'team_id' => $fixture->home_team_id,
            'league_id' => $fixture->league_id,
            'played_at' => now()->subDay(),
            'result' => 'W',
            'goals_for' => 2,
            'goals_against' => 0,
        ]);
        TeamForm::query()->create([
            'team_id' => $fixture->away_team_id,
            'league_id' => $fixture->league_id,
            'played_at' => now()->subDays(2),
            'result' => 'D',
            'goals_for' => 1,
            'goals_against' => 1,
        ]);
        MatchStatistic::query()->create([
            'fixture_id' => $fixture->id,
            'team_id' => $fixture->home_team_id,
            'is_home' => true,
            'xg' => 1.82,
            'shots' => 12,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'odds' => 2.2,
            'is_experimental' => false,
            'explanation' => 'Recent results support the modeled outcome.',
        ]);

        $quality = app(PredictionQualityService::class)->forFixture($fixture);

        $this->assertSame([
            'home', 'away', 'total', 'target', 'coverage_percent', 'label',
        ], array_keys($quality['sample_size']));
        $this->assertSame(2, $quality['sample_size']['total']);
        $this->assertSame(20.0, $quality['sample_size']['coverage_percent']);
        $this->assertTrue($quality['availability']['statistics']);
        $this->assertTrue($quality['availability']['xg']);
        $this->assertTrue($quality['availability']['odds']);
        $this->assertFalse($quality['experimental']);
        $this->assertContains('Model note: Recent results support the modeled outcome.', $quality['factors']);
    }

    public function test_quality_ignores_form_from_the_fixture_being_predicted(): void
    {
        $fixture = Fixture::factory()->create();

        TeamForm::query()->create([
            'team_id' => $fixture->home_team_id,
            'league_id' => $fixture->league_id,
            'fixture_id' => $fixture->id,
            'played_at' => now()->subDay(),
            'result' => 'W',
            'goals_for' => 2,
            'goals_against' => 0,
        ]);
        TeamForm::query()->create([
            'team_id' => $fixture->home_team_id,
            'league_id' => $fixture->league_id,
            'played_at' => now()->subDays(2),
            'result' => 'L',
            'goals_for' => 0,
            'goals_against' => 1,
        ]);

        $quality = app(PredictionQualityService::class)->forFixture($fixture);

        $this->assertSame(1, $quality['sample_size']['home']);
        $this->assertSame(0, $quality['sample_size']['away']);
        $this->assertSame(1, $quality['sample_size']['total']);
    }

    public function test_prediction_page_renders_quality_metadata_without_changing_pending_behavior(): void
    {
        $fixture = Fixture::factory()->create();

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Predictions are being prepared')
            ->assertSee('Data quality')
            ->assertSee('data-sample-coverage="0"', false)
            ->assertSee('No published model predictions yet.');
    }
}
