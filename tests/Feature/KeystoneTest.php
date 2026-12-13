<?php

namespace Tests\Feature;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Subscription;
use App\Models\Team;
use App\Models\User;
use App\Services\Prediction\KeystoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeystoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_board_combines_legs_honestly_instead_of_claiming_certainty(): void
    {
        $this->seed();
        $this->board(5);

        $board = app(KeystoneService::class)->board($this->proUser());

        $tickets = collect($board['tickets'])->keyBy('key');

        $this->assertTrue($tickets['keystone']['available']);
        $this->assertSame(95.0, (float) $tickets['keystone']['combined_probability']);

        // Five 95% legs are 77.4%, not a sure thing.
        $this->assertSame(5, count($tickets['keystone_5']['legs']));
        $this->assertLessThan(80.0, $tickets['keystone_5']['combined_probability']);
        $this->assertGreaterThan(75.0, $tickets['keystone_5']['combined_probability']);
    }

    public function test_a_ticket_is_unavailable_when_the_board_cannot_fill_it(): void
    {
        $this->seed();
        $this->board(3);

        $board = app(KeystoneService::class)->board($this->proUser());
        $tickets = collect($board['tickets'])->keyBy('key');

        $this->assertTrue($tickets['keystone_3']['available']);
        $this->assertFalse($tickets['keystone_5']['available']);
        $this->assertNull($tickets['keystone_5']['combined_probability']);
    }

    public function test_free_accounts_see_the_board_but_not_the_picks(): void
    {
        $this->seed();
        $this->board(5);

        $board = app(KeystoneService::class)->board(User::factory()->create());

        $this->assertNotEmpty($board['picks']);
        $this->assertNull($board['picks'][0]['probability']);
        $this->assertNull($board['picks'][0]['outcome_label']);
        $this->assertTrue($board['picks'][0]['locked']);

        $ticket = collect($board['tickets'])->firstWhere('key', 'keystone');
        $this->assertNull($ticket['combined_probability']);
        $this->assertTrue($ticket['locked']);
    }

    public function test_live_matches_never_enter_the_board(): void
    {
        $this->seed();
        $this->board(1);
        $this->board(1, ['status' => 'live', 'kickoff_at' => now()->subMinutes(20)]);

        $board = app(KeystoneService::class)->board($this->proUser());

        $this->assertCount(1, $board['picks']);
        $this->assertSame(1, $board['tickets'][0]['size']);
        $this->assertCount(1, $board['tickets'][0]['legs']);
    }

    public function test_the_predictions_page_publishes_the_board(): void
    {
        $this->seed();
        $this->board(3);

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('Keystone')
            ->assertSee('Unlock Keystone with Pro');
    }

    public function test_the_mobile_api_returns_the_board(): void
    {
        $this->seed();
        $this->board(5);

        $this->actingAs($this->proUser())
            ->getJson('/api/v1/mobile/keystone')
            ->assertOk()
            ->assertJsonPath('data.tickets.0.key', 'keystone')
            ->assertJsonPath('data.tickets.2.key', 'keystone_5')
            ->assertJsonStructure([
                'data' => [
                    'picks',
                    'tickets' => [['key', 'label', 'legs', 'combined_probability']],
                    'record' => ['settled', 'wins', 'hit_rate'],
                ],
            ]);
    }

    public function test_each_keystone_leg_can_be_added_to_the_slip(): void
    {
        $this->seed();
        $this->board(5);

        $prediction = Prediction::query()
            ->whereHas('market', fn ($market) => $market->where('code', 'over_under_0_5'))
            ->orderByDesc('probability')
            ->firstOrFail();

        $addUrl = route('builder.add', $prediction);

        $this->actingAs($this->proUser())
            ->get(route('predictions.index'))
            ->assertOk()
            ->assertSee($addUrl, false);

        $this->withSession(['builder.selections' => [$prediction->id]])
            ->actingAs($this->proUser())
            ->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('Added', false)
            ->assertDontSee($addUrl, false);
    }

    /**
     * Create upcoming fixtures with strong over 0.5 calls.
     */
    private function board(int $count, array $overrides = []): void
    {
        $market = PredictionMarket::where('code', 'over_under_0_5')->firstOrFail();

        for ($index = 1; $index <= $count; $index++) {
            $fixture = Fixture::factory()->create([
                'home_team_id' => Team::factory()->create(['name' => "Keystone Home {$index}"])->id,
                'away_team_id' => Team::factory()->create(['name' => "Keystone Away {$index}"])->id,
                'kickoff_at' => now()->addHours($index),
                ...$overrides,
            ]);

            Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'over',
                'outcome_label' => 'Over 0.5',
                'probability' => 95,
                'confidence' => PredictionConfidence::High,
                'is_recommended' => true,
            ]);
        }
    }

    private function proUser(): User
    {
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();

        Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'manual',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addWeek(),
        ]);

        return $user;
    }
}
