<?php

namespace Tests\Feature;

use App\Enums\BookingCodeStatus;
use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\BettingSlip;
use App\Models\BookmakerIntegration;
use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BettingSlipWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_builder_add_keeps_the_page_state_and_counts_selections(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
        ]);

        $this->postJson(route('builder.add', $prediction))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('message', 'Added to your prediction builder.');

        $this->postJson(route('builder.add', $prediction))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('already', true)
            ->assertJsonPath('count', 1);

        $this->assertSame([$prediction->id], session('builder.selections'));
    }

    public function test_json_builder_add_reports_a_closed_fixture_without_redirecting(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->subHour(),
            'status' => FixtureStatus::Live,
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
        ]);

        $this->postJson(route('builder.add', $prediction))
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'That prediction is no longer open.');
    }

    public function test_a_started_match_cannot_enter_the_builder_or_a_slip(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $live = Fixture::factory()->create([
            'kickoff_at' => now()->subHour(),
            'status' => FixtureStatus::Live,
        ]);
        $prediction = Prediction::factory()->create([
            'fixture_id' => $live->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Started Pick',
            'is_recommended' => true,
        ]);

        $this->post(route('builder.add', $prediction))
            ->assertRedirect()
            ->assertSessionHas('error');

        try {
            app(BettingSlipService::class)->create(null, 'sportybet', [$prediction->id]);
            $this->fail('A started match must not be accepted into a bookmaker slip.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'closed for predictions',
                (string) collect($exception->errors())->flatten()->first(),
            );
        }

        $this->assertSame(0, BettingSlip::count());
    }

    public function test_the_builder_supports_the_half_goal_line_for_sportybet_too(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'over_under_0_5')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over_0_5',
            'outcome_label' => 'Over 0.5 Goals',
            'probability' => 95.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->post(route('builder.add', $prediction))->assertRedirect();

        $this->actingAs($user)->get(route('builder.index'))
            ->assertOk()
            ->assertDontSee('Not available for this slip')
            ->assertSee('Total Goals 0.5')
            ->assertSee('Create BetKing slip')
            ->assertSee('Create Bet9ja slip')
            ->assertSee('Create SportyBet slip')
            ->assertDontSee('manual slip')
            ->assertDontSee('Manual transfer list');
    }

    public function test_a_goal_streak_slip_uses_a_manual_transfer_fallback_instead_of_blocking(): void
    {
        $this->seed();
        Http::fake();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => ['sportybet' => ['match_result' => ['home' => 1.5, 'draw' => 4.0, 'away' => 6.0]]],
            ],
        ]);
        $market = PredictionMarket::where('code', 'home_team_streak_3')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'no',
            'outcome_label' => 'No',
            'probability' => 88.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->post(route('builder.add', $prediction))->assertRedirect();

        $this->actingAs($user)->get(route('builder.index'))
            ->assertOk()
            ->assertDontSee('Not available for this slip')
            ->assertSee('Create SportyBet slip')
            ->assertDontSee('Create BetKing manual slip')
            ->assertDontSee('Create Bet9ja manual slip')
            ->assertDontSee('Manual transfer list')
            ->assertSee('Home Team To Score 3 or More Goals in a Row');

        $this->actingAs($user)->post(route('builder.store'), ['bookmaker' => 'betking'])
            ->assertSessionHasErrors('selections');
        $this->assertDatabaseCount('betting_slips', 0);

        $this->actingAs($user)->post(route('builder.store'), ['bookmaker' => 'sportybet'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('betting_slips', ['bookmaker_integration_id' => BookmakerIntegration::where('slug', 'sportybet')->value('id')]);
    }

    public function test_builder_offers_supported_bookmakers_when_no_single_bookmaker_has_full_coverage(): void
    {
        $this->seed();
        Http::fake();

        $market = PredictionMarket::where('code', 'over_under_1_5')->firstOrFail();

        $makePick = function (string $bookmaker) use ($market): Prediction {
            $fixture = Fixture::factory()->create([
                'kickoff_at' => now()->addDay(),
                'external_payload' => ['odds_bookmakers' => [
                    $bookmaker => ['over_1_5' => 1.25, 'under_1_5' => 3.6],
                ]],
            ]);

            return Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'over_1_5',
                'outcome_label' => 'Over 1.5 Goals',
                'probability' => 82.0,
                'confidence' => PredictionConfidence::High,
                'is_recommended' => true,
            ]);
        };

        $betKingOnly = $makePick('betking');
        $sportyBetOnly = $makePick('sportybet');

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->post(route('builder.add', $betKingOnly))->assertRedirect();
        $this->actingAs($user)->post(route('builder.add', $sportyBetOnly))->assertRedirect();

        $this->actingAs($user)->get(route('builder.index'))
            ->assertOk()
            ->assertDontSee('manual slip')
            ->assertSee('Create BetKing slip')
            ->assertSee('Create SportyBet slip')
            ->assertSee('Create Bet9ja slip');

        $this->actingAs($user)->post(route('builder.store'), ['bookmaker' => 'sportybet'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('betting_slips', [
            'bookmaker_integration_id' => BookmakerIntegration::where('slug', 'sportybet')->value('id'),
        ]);
    }

    public function test_single_bookmaker_niche_market_requires_fixture_coverage(): void
    {
        $this->seed();
        Http::fake();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => [
                    'betking' => ['markets' => [
                        'ht_over_under_2_5' => ['over_2_5' => 6.0, 'under_2_5' => 1.1],
                    ]],
                ],
            ],
        ]);
        $market = PredictionMarket::where('code', 'htft')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_home',
            'outcome_label' => 'Home / Home',
            'probability' => 92.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->post(route('builder.add', $prediction))
            ->assertSessionHas('error');

        $this->actingAs($user)
            ->withSession(['builder.selections' => [$prediction->id]])
            ->get(route('builder.index'))
            ->assertOk()
            ->assertDontSee('Create SportyBet slip')
            ->assertDontSee('Create BetKing slip')
            ->assertDontSee('Create Bet9ja slip')
            ->assertSee('Bookmaker status for this slip')
            ->assertSee('Remove these picks to create a SportyBet slip')
            ->assertSee('Remove these picks to create a BetKing slip');

        $this->actingAs($user)
            ->withSession(['builder.selections' => [$prediction->id]])
            ->followingRedirects()
            ->post(route('builder.store'), ['bookmaker' => 'sportybet'])
            ->assertOk()
            ->assertSee('SportyBet cannot automatically create a code for');

        $this->assertDatabaseCount('betting_slips', 0);
    }

    public function test_builder_does_not_offer_sportybet_for_a_fixture_it_does_not_list(): void
    {
        $this->seed();
        Http::fake();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => [
                    'betking' => ['over_1_5' => 1.23, 'under_1_5' => 3.75],
                ],
            ],
        ]);
        $market = PredictionMarket::where('code', 'over_under_1_5')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over_1_5',
            'outcome_label' => 'Over 1.5 Goals',
            'probability' => 82.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->post(route('builder.add', $prediction))->assertRedirect();

        $this->actingAs($user)->get(route('builder.index'))
            ->assertOk()
            ->assertSee('Create BetKing slip')
            ->assertDontSee('Create SportyBet slip')
            ->assertDontSee('Create Bet9ja slip');

        $this->actingAs($user)->post(route('builder.store'), ['bookmaker' => 'sportybet'])
            ->assertSessionHasErrors('selections');
    }

    public function test_unbookable_market_slip_is_an_unavailable_automatic_code_without_manual_ui(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'set_winner')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home',
            'probability' => 88.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $slip = app(BettingSlipService::class)->create($user, 'sportybet', [$prediction->id]);

        $this->actingAs($user)->post(route('slips.generate', $slip->share_token))->assertRedirect();

        $slip->refresh();
        $this->assertNull($slip->code);
        $this->assertSame(BookingCodeStatus::Manual, $slip->code_status);

        $this->actingAs($user)->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('Automatic code unavailable')
            ->assertSee('does not offer a direct booking code for: Set Winner')
            ->assertDontSee('How to transfer manually')
            ->assertDontSee('Manual transfer')
            ->assertDontSee('Prepare SportyBet Manual Transfer')
            ->assertDontSee('Change bookmaker');
    }

    public function test_a_manual_slip_can_be_switched_to_a_direct_bookmaker_without_reselecting(): void
    {
        $this->seed();
        Http::fake();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'away_team_streak_3')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'no',
            'outcome_label' => 'No',
            'probability' => 88.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $slip = app(BettingSlipService::class)->create($user, 'betking', [$prediction->id]);

        $this->actingAs($user)->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('Change bookmaker')
            ->assertSee('Switch to SportyBet')
            ->assertDontSee('Switch to Bet9ja')
            ->assertDontSee('Switch to BetKing');

        $this->actingAs($user)->post(route('slips.bookmaker', $slip->share_token), [
            'bookmaker' => 'sportybet',
        ])->assertRedirect();

        $switched = BettingSlip::latest('id')->firstOrFail();

        $this->assertNotSame($slip->id, $switched->id);
        $this->assertSame('sportybet', $switched->bookmaker->slug);
        $this->assertSame(1, $switched->selections_count);
        $this->assertSame($prediction->id, $switched->selections()->value('prediction_id'));
    }

    public function test_a_manual_slip_can_remove_a_blocking_selection_and_become_direct(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $matchMarket = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $streakMarket = PredictionMarket::where('code', 'away_team_streak_3')->firstOrFail();
        $matchPrediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $matchMarket->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 58.0,
            'confidence' => PredictionConfidence::Medium,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);
        $streakFixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $streakPrediction = Prediction::factory()->create([
            'fixture_id' => $streakFixture->id,
            'prediction_market_id' => $streakMarket->id,
            'outcome_code' => 'no',
            'outcome_label' => 'No',
            'probability' => 82.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $slip = app(BettingSlipService::class)->create($user, 'betking', [$matchPrediction->id, $streakPrediction->id]);
        $selection = $slip->selections()->where('prediction_id', $streakPrediction->id)->firstOrFail();

        $this->actingAs($user)->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('Remove selection')
            ->assertSee(route('slips.remove-selection', [$slip->share_token, $selection->id]), false);

        $this->actingAs($user)->delete(route('slips.remove-selection', [$slip->share_token, $selection->id]))
            ->assertRedirect();

        $slip->refresh();
        $this->assertSame(1, $slip->selections_count);
        $this->assertSame($matchPrediction->id, $slip->selections()->value('prediction_id'));
        $this->assertSame(BookingCodeStatus::Unavailable, $slip->code_status);

        $this->actingAs($user)->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('BetKing code not generated yet')
            ->assertSee('Generate BetKing code automatically')
            ->assertDontSee($streakFixture->homeTeam->name);
    }

    public function test_far_future_goal_streak_slip_explains_the_match_is_not_listed_yet(): void
    {
        $this->seed();
        Http::fake();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDays(120)]);
        $market = PredictionMarket::where('code', 'away_team_streak_3')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'no',
            'outcome_label' => 'No',
            'probability' => 91.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->post(route('builder.add', $prediction))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame([], session('builder.selections', []));

        $slip = app(BettingSlipService::class)->create($user, 'sportybet', [$prediction->id]);

        $this->actingAs($user)->post(route('slips.generate', $slip->share_token))->assertRedirect();

        $slip->refresh();
        $this->assertNull($slip->code);
        $this->assertSame(BookingCodeStatus::Manual, $slip->code_status);
        $this->assertDatabaseCount('bookmaker_booking_codes', 0);
        $this->assertStringContainsString('more than 45 days away', (string) $slip->meta['booking_message']);
        $this->assertStringContainsString('No code was fabricated', (string) $slip->meta['booking_message']);
        $this->assertStringNotContainsString('Nothing was created', (string) $slip->meta['booking_message']);

        $this->actingAs($user)->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('These matches are not listed yet')
            ->assertSee('more than 45 days away')
            ->assertDontSee('Ready to generate your SportyBet code');
    }

    public function test_the_builder_does_not_recommend_a_market_no_bookmaker_offers(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $halfLine = PredictionMarket::where('code', 'set_winner')->firstOrFail();
        $matchResult = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $unbookable = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $halfLine->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home',
            'probability' => 98.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $matchResult->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 60.0,
            'confidence' => PredictionConfidence::Medium,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->get(route('builder.index'))
            ->assertOk()
            ->assertSee('Home Win')
            ->assertDontSee(route('builder.add', $unbookable), false);
    }

    public function test_the_builder_routes_a_line_to_the_books_that_price_it(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Macará'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Aucas'])->id,
            'kickoff_at' => now()->addHours(3),
            // Bet9ja does not cover this fixture; BetKing and SportyBet do.
            'external_payload' => ['odds_bookmakers' => [
                'betking' => ['over_0_5' => 1.03],
                'sportybet' => ['over_0_5' => 1.08],
            ]],
        ]);
        $market = PredictionMarket::where('code', 'over_under_0_5')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over_0_5',
            'outcome_label' => 'Over 0.5 Goals',
            'probability' => 90.4,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->post(route('builder.add', $prediction))->assertRedirect();

        $this->actingAs($user)->get(route('builder.index'))
            ->assertOk()
            ->assertDontSee('Not available for this slip')
            ->assertSee('Create BetKing slip')
            ->assertSee('Create SportyBet slip')
            ->assertDontSee('Create Bet9ja slip')
            ->assertDontSee('manual slip');
    }

    public function test_a_guest_can_build_a_slip_and_receives_an_honest_manual_fallback(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 58.4,
            'confidence' => PredictionConfidence::Medium,
            'is_recommended' => true,
        ]);

        $this->post(route('builder.add', $prediction))->assertRedirect();
        $this->get(route('builder.index'))->assertOk()->assertSee('Home Win');

        $this->post(route('builder.store'), ['bookmaker' => 'bet9ja'])
            ->assertRedirect();

        $slip = BettingSlip::firstOrFail();
        $this->assertNull($slip->user_id);
        $this->assertSame(1, $slip->selections_count);

        $this->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('Bookmaker codes are a Pro feature')
            ->assertDontSee('How to transfer manually');

        $this->post(route('slips.generate', $slip->share_token))->assertRedirect();

        $slip->refresh();
        $this->assertNull($slip->code, 'An unavailable code must never be fabricated.');
        $this->assertSame(BookingCodeStatus::Manual, $slip->code_status);
        $this->assertDatabaseCount('bookmaker_booking_codes', 0);

        $this->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('Bookmaker codes are a Pro feature')
            ->assertDontSee('How to transfer manually');

        $this->get(route('slips.selections', $slip->share_token))
            ->assertOk()
            ->assertSee('Home Win');
    }

    public function test_an_authorised_bookmaker_response_is_required_before_a_code_is_displayed(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'is_recommended' => true,
        ]);

        Http::fake([
            '*/PalimpsestAjax/GetSports*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'PAL' => [
                        '1' => [
                            'SG' => [
                                '11058' => [
                                    'SG_DESC' => $fixture->league->country,
                                    'G' => [
                                        '170880' => [
                                            'G_DESC' => $fixture->league->name,
                                            'D' => $fixture->kickoff_at->copy()->addDays(5)->toDateTimeString(),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
            '*/PalimpsestAjax/GetEventsInGroup*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'E' => [[
                        'ID' => 875883144,
                        'C' => '5725',
                        'DS' => $fixture->homeTeam->name.' - '.$fixture->awayTeam->name,
                        'STARTDATE' => $fixture->kickoff_at->toDateTimeString(),
                        'SG' => $fixture->league->country,
                        'GN' => $fixture->league->name,
                        'O' => ['S_1X2_1' => '1.7'],
                    ]],
                ],
            ]),
            '*/placebet/BookABetV2*' => Http::response([
                'status' => 1,
                'data' => [['RIS' => 'REAL9JA']],
            ]),
            '*/CouponAjax/GetBookABetCouponV2*' => Http::response(['R' => 'OK', 'D' => []]),
        ]);

        $user = $this->proUser();

        $this->actingAs($user)->post(route('builder.add', $prediction));
        $this->actingAs($user)->post(route('builder.store'), ['bookmaker' => 'bet9ja'])->assertRedirect();

        $slip = BettingSlip::firstOrFail();
        $this->actingAs($user)->post(route('slips.generate', $slip->share_token))->assertRedirect();

        $slip->refresh();
        $this->assertSame('REAL9JA', $slip->code);
        $this->assertSame(BookingCodeStatus::Confirmed, $slip->code_status);
        $this->assertDatabaseHas('bookmaker_booking_codes', [
            'betting_slip_id' => $slip->id,
            'code' => 'REAL9JA',
            'status' => 'confirmed',
        ]);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'BookABetV2'));
    }

    public function test_betking_creates_a_real_code_through_the_public_booking_flow(): void
    {
        $this->seed();

        $this->assertDatabaseHas('bookmaker_integrations', ['slug' => 'betking', 'name' => 'BetKing']);
        $this->assertSame(3, BookmakerIntegration::where('is_enabled', true)->count());

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'is_recommended' => true,
        ]);

        $home = $fixture->homeTeam->name;
        $away = $fixture->awayTeam->name;

        Http::fake([
            '*/api/settings/globalvariables' => Http::response(['MaxNoOfSelections' => 40]),
            '*/api/feeds/prematch/GetPagedEvents/*' => Http::response([
                'TotalNoOfItems' => 1,
                'AreaMatches' => [['Items' => [[
                    'ItemID' => 1006116472,
                    'ItemName' => $home.' - '.$away,
                    'ItemDate' => '2026-12-10T21:00:00+01:00',
                    'CategoryId' => 10000840,
                    'CategoryName' => 'England',
                    'TournamentId' => 20000863,
                    'TournamentName' => 'Championship',
                    'SmartBetCode' => 116472,
                    'EventCategory' => 'F',
                    'OddsCollection' => [[
                        'OddCollectionID' => 839641648,
                        'SpecialBetValue' => 0,
                        'OddsType' => ['OddsTypeID' => 110, 'OddsTypeName' => '1X2'],
                        'MatchOdds' => [
                            ['MatchOddsID' => 1, 'OddAttribute' => ['OddName' => '1'], 'Outcome' => ['OddOutcome' => 1.64, 'UnboostedOddValue' => null]],
                            ['MatchOddsID' => 2, 'OddAttribute' => ['OddName' => 'X'], 'Outcome' => ['OddOutcome' => 4.25, 'UnboostedOddValue' => null]],
                            ['MatchOddsID' => 3, 'OddAttribute' => ['OddName' => '2'], 'Outcome' => ['OddOutcome' => 4.85, 'UnboostedOddValue' => null]],
                        ],
                    ]],
                ]]]],
            ]),
            '*/api/sports/v1/bet/Book/*' => Http::response(['ResponseStatus' => 1, 'BookedCouponCode' => 'TESTKING']),
            '*/api/sports/v1/bet/Booked/*' => Http::response([
                'ResponseStatus' => 1,
                'BookedCoupon' => ['Odds' => [['MatchName' => $home.' - '.$away]]],
            ]),
        ]);

        $user = $this->proUser();

        $this->actingAs($user)->post(route('builder.add', $prediction));
        $this->actingAs($user)->post(route('builder.store'), ['bookmaker' => 'betking'])->assertRedirect();

        $slip = BettingSlip::latest('id')->firstOrFail();
        $this->assertSame('betking', $slip->bookmaker->slug);
        $this->actingAs($user)->post(route('slips.generate', $slip->share_token))->assertRedirect();

        $slip->refresh();
        $this->assertSame('TESTKING', $slip->code);
        $this->assertSame(BookingCodeStatus::Confirmed, $slip->code_status);
    }

    public function test_an_account_slip_is_linked_to_the_user(): void
    {
        $this->seed();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'btts')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'yes',
            'outcome_label' => 'Both Teams To Score — Yes',
            'is_recommended' => true,
        ]);

        $this->actingAs($user)->post(route('builder.add', $prediction));
        $this->actingAs($user)->post(route('builder.store'), ['bookmaker' => 'bet9ja'])->assertRedirect();

        $this->assertDatabaseHas('betting_slips', ['user_id' => $user->id]);
    }

    public function test_the_builder_rejects_two_markets_from_the_same_match(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $resultMarket = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $bttsMarket = PredictionMarket::where('code', 'btts')->firstOrFail();

        $first = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $resultMarket->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
        ]);
        $second = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $bttsMarket->id,
            'outcome_code' => 'yes',
            'outcome_label' => 'Both Teams To Score — Yes',
        ]);

        $this->post(route('builder.add', $first));
        $this->post(route('builder.add', $second))->assertSessionHas('error');

        $this->assertSame([$first->id], session('builder.selections'));
    }

    private function proUser(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        return $user;
    }
}
