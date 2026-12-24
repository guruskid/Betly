<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PredictionBestPickTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed();
        SystemSetting::put('football.data_mode', 'live', 'string', 'football');
    }

    public function test_headline_pick_is_the_highest_probability_market_not_a_lower_match_result_call(): void
    {
        $fixture = $this->fixture('Ajman', 'Al-Wasl', FixtureStatus::Scheduled);

        $overOneHalf = $this->prediction($fixture, 'over_under_1_5', 'over', 'Over 1.5 Goals', 86.74);
        $this->prediction($fixture, 'over_under_0_5', 'over_0_5', 'Over 0.5 Goals', 95.92);
        $this->prediction($fixture, 'double_chance', 'home_or_away', 'Home or Away', 77.37);
        $this->prediction($fixture, 'match_result', 'away', 'Away Win', 52.42);
        $this->prediction($fixture, 'over_under_2_5', 'over_2_5', 'Over 2.5 Goals', 66.99);

        $best = $fixture->fresh()->bestPrediction();

        $this->assertNotNull($best);
        $this->assertSame($overOneHalf->id, $best->id);
        $this->assertSame('over_under_1_5', $best->market->code);

        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Best pick · Total Goals 1.5')
            ->assertSee('Over 1.5 Goals')
            ->assertDontSee('Best pick · Match Result');
    }

    public function test_kalba_baniyas_headline_uses_77_percent_over_1_5_not_73_percent_double_chance(): void
    {
        $fixture = $this->fixture('Al-Ittihad Kalba', 'Baniyas', FixtureStatus::Scheduled);

        $overOneHalf = $this->prediction($fixture, 'over_under_1_5', 'over', 'Over 1.5 Goals', 77.59);
        $this->prediction($fixture, 'over_under_0_5', 'over_0_5', 'Over 0.5 Goals', 92.73);
        $this->prediction($fixture, 'double_chance', 'home_or_away', 'Home or Away', 72.98);
        $this->prediction($fixture, 'match_result', 'away', 'Away Win', 38.96, false);

        $best = $fixture->fresh()->bestPrediction();

        $this->assertNotNull($best);
        $this->assertSame($overOneHalf->id, $best->id);
        $this->assertSame('over_under_1_5', $best->market->code);
    }

    public function test_history_primary_pick_follows_the_headline_and_results_respect_plan_access(): void
    {
        $fixture = $this->fixture('Ajman', 'Al-Wasl', FixtureStatus::Finished);
        $fixture->update([
            'home_score' => 2,
            'away_score' => 2,
            'kickoff_at' => now()->subHours(4),
        ]);

        $overOneHalf = $this->prediction($fixture, 'over_under_1_5', 'over', 'Over 1.5 Goals', 86.74);
        $doubleChance = $this->prediction($fixture, 'double_chance', 'home_or_away', 'Home or Away', 77.37);
        $awayWin = $this->prediction($fixture, 'match_result', 'away', 'Away Win', 52.42);

        $this->history($fixture, $overOneHalf, 'Total Goals 1.5', 'goals', PredictionStatus::Won);
        $this->history($fixture, $doubleChance, 'Double Chance', 'result', PredictionStatus::Lost);
        $this->history($fixture, $awayWin, 'Match Result', 'result', PredictionStatus::Lost);

        PredictionHistory::markPrimaryForFixture($fixture->fresh());

        $this->assertDatabaseHas('prediction_history', [
            'fixture_id' => $fixture->id,
            'prediction_id' => $overOneHalf->id,
            'is_primary' => true,
            'is_backtest' => false,
        ]);
        $this->assertDatabaseHas('prediction_history', [
            'fixture_id' => $fixture->id,
            'prediction_id' => $doubleChance->id,
            'is_primary' => false,
        ]);
        $this->assertDatabaseHas('prediction_history', [
            'fixture_id' => $fixture->id,
            'prediction_id' => $awayWin->id,
            'is_primary' => false,
        ]);

        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('results.index'))
            ->assertOk()
            ->assertSee('Over 1.5 Goals')
            ->assertSee('Won')
            ->assertDontSee('Away Win');

        // Free visitors get the highest-probability free-market row instead
        // of a blank card when the overall top pick is a premium market.
        auth()->logout();
        $this->get(route('results.index'))
            ->assertOk()
            ->assertSee('Home or Away')
            ->assertDontSee('Over 1.5 Goals');
    }

    private function fixture(string $home, string $away, FixtureStatus $status): Fixture
    {
        $league = League::factory()->create(['name' => 'UAE Pro League', 'sport' => 'football']);

        return Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => Team::factory()->create(['name' => $home])->id,
            'away_team_id' => Team::factory()->create(['name' => $away])->id,
            'sport' => 'football',
            'status' => $status,
            'kickoff_at' => $status === FixtureStatus::Finished ? now()->subHours(4) : now()->addHours(3),
        ]);
    }

    private function prediction(
        Fixture $fixture,
        string $marketCode,
        string $outcomeCode,
        string $outcomeLabel,
        float $probability,
        bool $recommended = true,
    ): Prediction {
        $market = PredictionMarket::query()->where('code', $marketCode)->firstOrFail();

        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => $outcomeCode,
            'outcome_label' => $outcomeLabel,
            'probability' => $probability,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => $recommended,
            'data_quality' => 0.85,
            'is_experimental' => false,
            'generated_at' => now(),
        ]);
    }

    private function history(
        Fixture $fixture,
        Prediction $prediction,
        string $marketName,
        string $category,
        PredictionStatus $status,
    ): PredictionHistory {
        return PredictionHistory::query()->create([
            'prediction_id' => $prediction->id,
            'fixture_id' => $fixture->id,
            'league_id' => $fixture->league_id,
            'sport' => 'football',
            'fixture_label' => $fixture->fixtureLabel(),
            'league_name' => $fixture->league->name,
            'market_name' => $marketName,
            'market_category' => $category,
            'outcome_label' => $prediction->outcome_label,
            'probability' => $prediction->probability,
            'confidence' => $prediction->confidence->value,
            'status' => $status->value,
            'is_backtest' => false,
            'is_primary' => false,
            'kickoff_at' => $fixture->kickoff_at,
            'settled_at' => now(),
            'snapshot' => [
                'market_code' => $prediction->market->code,
                'probability' => (float) $prediction->probability,
            ],
        ]);
    }
}
