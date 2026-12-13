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
use Illuminate\Support\Carbon;
use Tests\TestCase;

class KeystoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Keystone is a same-day board, so pin the clock to midday and keep
        // the fixtures safely inside today.
        $this->travelTo(Carbon::today()->setTime(12, 0));
    }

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

    public function test_the_board_only_carries_todays_fixtures(): void
    {
        $this->seed();
        $this->board(2);
        $this->board(2, ['kickoff_at' => now()->addDay()]);

        $board = app(KeystoneService::class)->board($this->proUser());

        $this->assertCount(2, $board['picks']);

        foreach ($board['picks'] as $pick) {
            $this->assertTrue(
                Carbon::parse($pick['kickoff_at'])->isToday(),
                'Keystone carried a fixture that does not kick off today.',
            );
        }
    }

    public function test_the_same_match_from_two_feeds_is_listed_once(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'over_under_0_5')->firstOrFail();
        $home = Team::factory()->create(['name' => 'FC Porto']);
        $away = Team::factory()->create(['name' => 'Estrela']);
        $alias = Team::factory()->create(['name' => 'CF Estrela da Amadora']);

        foreach ([[$home, $away], [$home, $alias]] as [$homeTeam, $awayTeam]) {
            $fixture = Fixture::factory()->create([
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'kickoff_at' => now()->addHours(3),
                'external_payload' => ['odds' => ['over_0_5' => 1.03, 'under_0_5' => 11.5]],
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

        $board = app(KeystoneService::class)->board($this->proUser());
        $porto = collect($board['picks'])->filter(
            fn (array $pick): bool => str_contains((string) $pick['fixture_label'], 'FC Porto'),
        );

        $this->assertCount(1, $porto, 'The same fixture should appear once on the board.');
    }

    public function test_a_half_goal_pick_the_bookmaker_does_not_price_is_not_published(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'over_under_0_5')->firstOrFail();
        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Real Madrid'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Osasuna'])->id,
            'kickoff_at' => now()->addHours(3),
            // Bet9ja hides Over 0.5 on the biggest favourites.
            'external_payload' => ['odds' => [
                'over_0_5' => null,
                'under_0_5' => 24,
                'over_1_5' => 1.06,
            ]],
        ]);

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over_0_5',
            'outcome_label' => 'Over 0.5 Goals',
            'probability' => 96,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $board = app(KeystoneService::class)->board($this->proUser());

        $this->assertCount(0, $board['picks'], 'An unpriced Over 0.5 pick must not reach the board.');
    }

    public function test_a_leg_only_one_bookmaker_prices_does_not_reach_the_board(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'over_under_0_5')->firstOrFail();
        $bookmakers = [
            'all_three' => ['bet9ja' => 1.03, 'betking' => 1.04, 'sportybet' => 1.04],
            'one_only' => ['bet9ja' => null, 'betking' => null, 'sportybet' => 1.02],
        ];

        foreach ($bookmakers as $name => $prices) {
            $fixture = Fixture::factory()->create([
                'home_team_id' => Team::factory()->create(['name' => $name.' Home'])->id,
                'away_team_id' => Team::factory()->create(['name' => $name.' Away'])->id,
                'kickoff_at' => now()->addHours(2),
                'external_payload' => ['odds_bookmakers' => array_map(
                    fn (?float $over): array => ['over_0_5' => $over, 'under_0_5' => 11.5],
                    $prices,
                )],
            ]);

            Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'over_0_5',
                'outcome_label' => 'Over 0.5 Goals',
                'probability' => 94,
                'confidence' => PredictionConfidence::High,
                'is_recommended' => true,
            ]);
        }

        $board = app(KeystoneService::class)->board($this->proUser());

        $this->assertCount(1, $board['picks']);
        $this->assertSame(['bet9ja', 'betking', 'sportybet'], $board['picks'][0]['bookmakers']);
        $this->assertSame(3, $board['picks'][0]['bookmakers_checked']);
    }

    /**
     * Create upcoming fixtures with strong over 0.5 calls.
     */
    private function board(int $count, array $overrides = []): void
    {
        $market = PredictionMarket::where('code', 'over_under_0_5')->firstOrFail();

        for ($index = 1; $index <= $count; $index++) {
            // Distinct clubs: the board merges fixtures whose names match.
            $clubs = [
                ['Arsenal', 'Chelsea'],
                ['Barcelona', 'Sevilla'],
                ['Bayern', 'Dortmund'],
                ['Paris', 'Marseille'],
                ['Turin', 'Milan'],
                ['Lisbon', 'Porto'],
            ][($index - 1) % 6];

            $fixture = Fixture::factory()->create([
                'home_team_id' => Team::factory()->create(['name' => $clubs[0]])->id,
                'away_team_id' => Team::factory()->create(['name' => $clubs[1]])->id,
                'kickoff_at' => now()->addHours($index),
                'external_payload' => [
                    'odds' => ['over_0_5' => 1.03, 'under_0_5' => 11.5, 'over_1_5' => 1.22, 'under_1_5' => 4.2],
                ],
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
