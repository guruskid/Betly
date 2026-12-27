<?php

namespace Tests\Feature;

use App\Enums\BettingSlipStatus;
use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BookmakerIntegration;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class BetAnalyzerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
    }

    public function test_analyzer_page_is_code_first(): void
    {
        $this->get('/analyzer')
            ->assertOk()
            ->assertSee('Check a code. See every leg.')
            ->assertSee('Booking code')
            ->assertDontSee('Add leg');
    }

    public function test_first_analyzer_use_starts_the_three_day_trial(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user);

        $this->post('/analyzer', ['code' => 'TRIAL1'])
            ->assertOk();

        $this->assertNotNull($user->fresh()->analyzer_trial_started_at);
    }

    public function test_expired_analyzer_trial_blocks_analysis(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'analyzer_trial_started_at' => now()->subDays(4),
        ]);
        $this->actingAs($user);

        $this->post('/analyzer', ['code' => 'EXPIRED1'])
            ->assertOk()
            ->assertSee('trial has ended')
            ->assertDontSee('Could not fetch this code');
    }

    public function test_guest_must_sign_in_before_starting_an_analyzer_trial(): void
    {
        $this->app['auth']->logout();

        $this->post('/analyzer', ['code' => 'GUEST1'])
            ->assertRedirect(route('login'));
    }

    public function test_analyzer_resolves_a_betly_slip_code_and_scores_every_leg(): void
    {
        $bookmaker = $this->bookmaker();
        $slip = $this->slip($bookmaker, [
            ['Arsenal', 'Chelsea', 'Match Result', 'Home Win', 60],
            ['PSG', 'Marseille', 'Both Teams To Score', 'Both Teams To Score — Yes', 50],
        ]);

        $this->post('/analyzer', ['code' => 'BETLY-'.$slip->id])
            ->assertOk()
            ->assertSee('30.0%')
            ->assertSee('Arsenal vs Chelsea')
            ->assertSee('PSG vs Marseille')
            ->assertSee('Betly slip')
            ->assertSee('Every leg')
            ->assertSee('Edge')
            ->assertSee('Model combo');
    }

    public function test_analyzer_fetches_and_matches_a_configured_lookup_endpoint(): void
    {
        $market = PredictionMarket::factory()->create(['name' => 'Match Result', 'code' => 'match_result', 'is_active' => true]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Home Win',
            'probability' => 70,
        ]);

        $bookmaker = $this->bookmaker();
        $bookmaker->update(['configuration' => [
            'lookup_url' => 'https://lookup.test/slips/{code}',
            'lookup_selections_path' => 'data.selections',
        ]]);

        Http::fake([
            'lookup.test/*' => Http::response([
                'data' => [
                    'selections' => [[
                        'home' => $fixture->homeTeam->name,
                        'away' => $fixture->awayTeam->name,
                        'market' => 'Match Result',
                        'outcome' => 'Home Win',
                    ]],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'CONFIG1', 'bookmaker' => $bookmaker->slug])
            ->assertOk()
            ->assertSee('70.0%')
            ->assertSee($fixture->homeTeam->name.' vs '.$fixture->awayTeam->name)
            ->assertSee('lookup');
    }

    public function test_analyzer_suggestion_can_be_added_to_the_builder(): void
    {
        $market = PredictionMarket::factory()->create(['name' => 'Match Result', 'code' => 'match_result', 'is_active' => true]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Home Win',
            'probability' => 70,
        ]);

        $bookmaker = $this->bookmaker();
        $bookmaker->update(['configuration' => [
            'lookup_url' => 'https://lookup.test/slips/{code}',
            'lookup_selections_path' => 'data.selections',
        ]]);

        Http::fake([
            'lookup.test/*' => Http::response([
                'data' => [
                    'selections' => [[
                        'home' => $fixture->homeTeam->name,
                        'away' => $fixture->awayTeam->name,
                        'market' => 'Match Result',
                        'outcome' => 'Home Win',
                    ]],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'CONFIG1', 'bookmaker' => $bookmaker->slug])
            ->assertOk()
            ->assertSee('pick for each game')
            ->assertSee(route('builder.add', $prediction), false)
            ->assertSee('to builder');
    }

    public function test_analyzer_parses_pasted_slip_text_without_manual_leg_entry(): void
    {
        $market = PredictionMarket::factory()->create(['name' => 'Match Result', 'code' => 'match_result', 'is_active' => true]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Home Win',
            'probability' => 55,
        ]);

        $this->post('/analyzer', [
            'code' => 'PASTE-1',
            'slip_text' => $fixture->homeTeam->name.' vs '.$fixture->awayTeam->name.' | Match Result | Home Win',
        ])
            ->assertOk()
            ->assertSee('55.0%')
            ->assertSee('Pasted slip');
    }

    public function test_analyzer_explains_when_a_code_cannot_be_resolved(): void
    {
        $this->post('/analyzer', ['code' => 'UNKNOWN-CODE'])
            ->assertOk()
            ->assertSee('Could not fetch this code')
            ->assertSee('Paste the slip text');
    }

    public function test_analyzer_scrapes_sportybet_share_payload(): void
    {
        $fixture = $this->fixtureWithPrediction();
        $this->bookmaker('sportybet', 'SportyBet');

        Http::fake([
            '*sportybet.com/*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'outcomes' => [[
                        'homeTeamName' => $fixture->homeTeam->name,
                        'awayTeamName' => $fixture->awayTeam->name,
                        'sport' => ['category' => ['tournament' => ['name' => 'Premier League']]],
                        'markets' => [[
                            'desc' => '1X2',
                            'outcomes' => [['desc' => '1', 'odds' => '2.10', 'isSelected' => true]],
                        ]],
                    ]],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'SPORTY1', 'bookmaker' => 'sportybet'])
            ->assertOk()
            ->assertSee('70.0%')
            ->assertSee($fixture->homeTeam->name.' vs '.$fixture->awayTeam->name)
            ->assertSee('SportyBet lookup');
    }

    public function test_analyzer_scrapes_betking_booked_coupon_payload(): void
    {
        $fixture = $this->fixtureWithPrediction();

        $this->bookmaker('betking', 'BetKing');

        Http::fake([
            '*betking.com/*' => Http::response([
                'ResponseStatus' => 200,
                'BookedCoupon' => [
                    'Odds' => [[
                        'MatchName' => $fixture->homeTeam->name.' - '.$fixture->awayTeam->name,
                        'MarketName' => '1X2',
                        'SelectionName' => '1',
                        'OddValue' => 2.1,
                    ]],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'KING1', 'bookmaker' => 'betking'])
            ->assertOk()
            ->assertSee('70.0%')
            ->assertSee($fixture->homeTeam->name.' vs '.$fixture->awayTeam->name)
            ->assertSee('BetKing lookup');
    }

    public function test_analyzer_scrapes_bet9ja_coupon_payload_and_skips_virtual_games(): void
    {
        $fixture = $this->fixtureWithPrediction();
        $this->bookmaker('bet9ja', 'Bet9ja');

        Http::fake([
            '*sports.bet9ja.com/*' => Http::response([
                'R' => 'OK',
                'D' => ['O' => [
                    '1$S_1X2_1' => [
                        'E_NAME' => $fixture->homeTeam->name.' - '.$fixture->awayTeam->name,
                        'GN' => 'Premier League',
                        'M_NAME' => '1X2',
                        'SGN' => '1',
                        'V' => '1.50',
                    ],
                    '9$Z_LIVES_1X2_1' => [
                        'E_NAME' => 'Z.'.$fixture->homeTeam->name.' - Z.'.$fixture->awayTeam->name,
                        'GN' => 'Premier-Zoom',
                        'M_NAME' => '1X2',
                        'SGN' => '1',
                        'V' => '1.02',
                    ],
                ]],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'B9CODE', 'bookmaker' => 'bet9ja'])
            ->assertOk()
            ->assertSee('70.0%')
            ->assertSee($fixture->homeTeam->name.' vs '.$fixture->awayTeam->name)
            ->assertSee('Bet9ja lookup')
            ->assertDontSee('Premier-Zoom');
    }

    public function test_analyzer_reads_bet9ja_combo_legs_where_group_name_holds_the_fixture(): void
    {
        $this->bookmaker('bet9ja', 'Bet9ja');

        Http::fake([
            '*sports.bet9ja.com/*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'BTYPE' => 3,
                    'O' => [
                        '878015061$SC_H_Y' => [
                            'E_NAME' => 'Manchester Utd To Win, Bruno Fernandes to Score',
                            'GN' => 'Manchester Utd - Leipzig',
                            'M_NAME' => 'To Happen',
                            'SGN' => 'Yes',
                            'V' => '3.85',
                            'STARTDATEUTC' => '2026-12-08T20:00:00Z',
                            'sportName' => 'Specials Combo',
                        ],
                    ],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => '658H793', 'bookmaker' => 'bet9ja'])
            ->assertOk()
            ->assertSee('Bet9ja lookup')
            ->assertSee('Manchester Utd vs Leipzig')
            ->assertSee('3.85');
    }

    public function test_analyzer_retries_bet9ja_lookup_through_reader_when_edge_blocks_server(): void
    {
        $this->bookmaker('bet9ja', 'Bet9ja');

        Http::fake([
            'https://r.jina.ai/*' => Http::response(
                "Title:\n\nMarkdown Content:\n{\"R\":\"OK\",\"D\":{\"BTYPE\":3,\"O\":{\"878015061\$SC_H_Y\":{\"E_NAME\":\"Manchester Utd To Win, Bruno Fernandes to Score\",\"GN\":\"Manchester Utd - Leipzig\",\"M_NAME\":\"To Happen\",\"SGN\":\"Yes\",\"V\":\"3.85\",\"STARTDATEUTC\":\"2026-12-08T20:00:00Z\",\"sportName\":\"Specials Combo\"}}}}",
                200,
            ),
            '*sports.bet9ja.com/*' => Http::response('<HTML><HEAD><TITLE>Access Denied</TITLE></HEAD></HTML>', 403),
        ]);

        $this->post('/analyzer', ['code' => '658H793', 'bookmaker' => 'bet9ja'])
            ->assertOk()
            ->assertSee('Manchester Utd vs Leipzig')
            ->assertSee('3.85');

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), 'sports.bet9ja.com/desktop/feapi/CouponAjax/GetBookABetCouponV2')) {
                return false;
            }

            return $request->hasHeader('Sec-Fetch-Site', 'same-origin')
                && $request->hasHeader('Accept-Language', 'en-GB,en;q=0.9');
        });
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://r.jina.ai/https://sports.bet9ja.com/'));
    }

    public function test_analyzer_explains_when_bet9ja_rejects_the_code(): void
    {
        $this->bookmaker('bet9ja', 'Bet9ja');

        Http::fake([
            '*sports.bet9ja.com/*' => Http::response([
                'R' => 'ERROR',
                'D' => ['ERROR_CODE' => 333, 'ERROR_MESSAGE' => '', 'ERROR_DATA' => []],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'A1B2C3D4', 'bookmaker' => 'bet9ja'])
            ->assertOk()
            ->assertSee('Bet9ja rejected the code itself');
    }

    public function test_analyzer_explains_when_betking_rejects_the_code(): void
    {
        $this->bookmaker('betking', 'BetKing');

        Http::fake([
            '*betking.com/*' => Http::response([
                'ResponseStatus' => 0,
                'BookedCoupon' => null,
                'OriginalEventCount' => 0,
                'AvailableEventCount' => 0,
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'BADKING', 'bookmaker' => 'betking'])
            ->assertOk()
            ->assertSee('BetKing rejected the code itself')
            ->assertSee('full booking code');
    }

    public function test_analyzer_uses_implied_probability_when_model_has_no_fixture(): void
    {
        $this->bookmaker('betking', 'BetKing');

        Http::fake([
            '*betking.com/*' => Http::response([
                'ResponseStatus' => 1,
                'BookedCoupon' => [
                    'Odds' => [[
                        'MatchName' => 'Unseen United - Unknown City',
                        'MarketName' => '1X2',
                        'SelectionName' => '1',
                        'OddValue' => 2.0,
                    ]],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'NOMATCH1', 'bookmaker' => 'betking'])
            ->assertOk()
            ->assertSee('50.0%')
            ->assertSee('bookmaker-implied chance of the full slip landing')
            ->assertSee('Unseen United vs Unknown City')
            ->assertSee('No leg is in the current model dataset');
    }

    public function test_analyzer_still_shows_the_model_pick_for_a_fixture_whose_market_is_not_modelled(): void
    {
        $fixture = $this->fixtureWithPrediction();

        $this->post('/analyzer', [
            'slip_text' => $fixture->homeTeam->name.' vs '.$fixture->awayTeam->name.' | To Happen | Yes',
        ])
            ->assertOk()
            ->assertSee('odds only')
            ->assertSee('1 games')
            ->assertSee('Home Win')
            ->assertSee($fixture->kickoff_at->format('D j M, H:i'));
    }

    public function test_analyzer_explains_that_betbuilder_legs_need_component_selections(): void
    {
        $fixture = $this->fixtureWithPrediction();

        $this->post('/analyzer', [
            'slip_text' => $fixture->homeTeam->name.' vs '.$fixture->awayTeam->name.' | BetBuilder | BetBuilder',
        ])
            ->assertOk()
            ->assertSee('components needed')
            ->assertSee('individual selections inside the builder')
            ->assertSee('1 games');
    }

    public function test_analyzer_prefers_the_exact_club_when_a_short_name_is_a_prefix(): void
    {
        $dundee = Team::factory()->create(['name' => 'Dundee']);
        $dundeeUnited = Team::factory()->create(['name' => 'Dundee United']);
        $kilmarnock = Team::factory()->create(['name' => 'Kilmarnock']);

        $market = PredictionMarket::factory()->create([
            'name' => 'Match Result',
            'code' => 'match_result',
            'is_active' => true,
        ]);

        $dundeeFixture = Fixture::factory()->create([
            'home_team_id' => $dundee->id,
            'away_team_id' => $kilmarnock->id,
            'kickoff_at' => now()->addDay(),
        ]);
        $unitedFixture = Fixture::factory()->create([
            'home_team_id' => $dundeeUnited->id,
            'away_team_id' => $kilmarnock->id,
            'kickoff_at' => now()->addDay(),
        ]);

        foreach ([[$dundeeFixture, 33.0], [$unitedFixture, 77.0]] as [$fixture, $probability]) {
            Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'home',
                'outcome_label' => 'Home Win',
                'probability' => $probability,
            ]);
        }

        $this->post('/analyzer', ['slip_text' => 'Dundee vs Kilmarnock | Match Result | Home Win'])
            ->assertOk()
            ->assertSee('33.0%')
            ->assertDontSee('77.0%');
    }

    public function test_analyzer_resolves_a_bookmaker_short_name_to_our_longer_club_name(): void
    {
        $hearts = Team::factory()->create(['name' => 'Heart of Midlothian']);
        $motherwell = Team::factory()->create(['name' => 'Motherwell']);
        $fixture = Fixture::factory()->create([
            'home_team_id' => $hearts->id,
            'away_team_id' => $motherwell->id,
            'kickoff_at' => now()->addDay(),
        ]);

        $market = PredictionMarket::factory()->create([
            'name' => 'Match Result',
            'code' => 'match_result',
            'is_active' => true,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.5,
        ]);

        // Bookmakers call them "Hearts"; Betly stores "Heart of Midlothian".
        $this->post('/analyzer', ['slip_text' => 'Hearts vs Motherwell | Match Result | Home Win'])
            ->assertOk()
            ->assertSee('61.5%')
            ->assertSee('Model legs');
    }

    private function fixtureWithPrediction(): Fixture
    {
        $market = PredictionMarket::factory()->create(['name' => 'Match Result', 'code' => 'match_result', 'is_active' => true]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Home Win',
            'probability' => 70,
        ]);

        return $fixture->load(['homeTeam', 'awayTeam']);
    }

    public function test_analyzer_resolves_a_bookmaker_club_alias_to_the_official_name(): void
    {
        $zamalek = Team::factory()->create(['name' => 'Zamalek']);
        $geish = Team::factory()->create(['name' => 'El Geish']);
        $fixture = Fixture::factory()->create([
            'home_team_id' => $zamalek->id,
            'away_team_id' => $geish->id,
            'kickoff_at' => now()->addDay(),
        ]);

        $market = PredictionMarket::factory()->create([
            'name' => 'Match Result',
            'code' => 'match_result',
            'is_active' => true,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 57.5,
        ]);

        // Bookmakers use "Zamalek SC" and "Talaea El Gaish"; Betly stores
        // "Zamalek" and "El Geish". The alias map must resolve the leg.
        $this->post('/analyzer', [
            'slip_text' => 'Zamalek SC vs Talaea El Gaish | 1X2 | Home',
        ])
            ->assertOk()
            ->assertSee('57.5%')
            ->assertDontSee('Not covered');
    }

    public function test_analyzer_maps_whole_number_goal_lines_onto_the_modelled_line(): void
    {
        $market = PredictionMarket::factory()->create([
            'name' => 'Over/Under 2.5',
            'code' => 'over_under_2_5',
            'is_active' => true,
        ]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'under_2_5',
            'outcome_label' => 'Under 2.5 Goals',
            'probability' => 61.5,
        ]);

        $bookmaker = $this->bookmaker();
        $bookmaker->update(['configuration' => [
            'lookup_url' => 'https://lookup.test/slips/{code}',
            'lookup_selections_path' => 'data.selections',
        ]]);

        Http::fake([
            'lookup.test/*' => Http::response([
                'data' => [
                    'selections' => [[
                        'home' => $fixture->homeTeam->name,
                        'away' => $fixture->awayTeam->name,
                        'market' => 'Over/Under',
                        'outcome' => 'Under 3',
                        'odds' => 1.8,
                    ]],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'LINE3', 'bookmaker' => $bookmaker->slug])
            ->assertOk()
            ->assertSee('Under 3')
            ->assertSee('61.5%');
    }

    public function test_pasted_slip_text_maps_whole_number_goal_lines_onto_the_modelled_line(): void
    {
        $market = PredictionMarket::factory()->create([
            'name' => 'Over/Under 2.5',
            'code' => 'over_under_2_5',
            'is_active' => true,
        ]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'under_2_5',
            'outcome_label' => 'Under 2.5 Goals',
            'probability' => 61.5,
        ]);

        $slipText = $fixture->homeTeam->name.' vs '.$fixture->awayTeam->name.' | Over/Under | Under 3';

        $this->post('/analyzer', ['slip_text' => $slipText])
            ->assertOk()
            ->assertSee('Under 3')
            ->assertSee('61.5%');
    }

    public function test_analyzer_suggests_the_models_best_market_for_each_game(): void
    {
        $resultMarket = PredictionMarket::factory()->create([
            'name' => 'Match Result',
            'code' => 'match_result',
            'is_active' => true,
        ]);
        $doubleChance = PredictionMarket::factory()->create([
            'name' => 'Double Chance',
            'code' => 'double_chance',
            'is_active' => true,
        ]);

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $resultMarket->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 55,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $doubleChance->id,
            'outcome_code' => 'home_or_draw',
            'outcome_label' => 'Home or Draw',
            'probability' => 72,
        ]);

        $bookmaker = $this->bookmaker();
        $bookmaker->update(['configuration' => [
            'lookup_url' => 'https://lookup.test/slips/{code}',
            'lookup_selections_path' => 'data.selections',
        ]]);

        Http::fake([
            'lookup.test/*' => Http::response([
                'data' => [
                    'selections' => [[
                        'home' => $fixture->homeTeam->name,
                        'away' => $fixture->awayTeam->name,
                        'market' => 'Match Result',
                        'outcome' => 'Home Win',
                        'odds' => 2.0,
                    ]],
                ],
            ]),
        ]);

        $this->post('/analyzer', ['code' => 'PICK1', 'bookmaker' => $bookmaker->slug])
            ->assertOk()
            ->assertSee("Model's pick for each game", false)
            ->assertSee('Double Chance')
            ->assertSee('Home or Draw')
            ->assertSee('72.0%')
            ->assertSee('Fair odds')
            ->assertSee('Your leg')
            ->assertSee('Solid');
    }

    public function test_mobile_analyzer_returns_an_addable_suggestion(): void
    {
        $resultMarket = PredictionMarket::factory()->create([
            'name' => 'Match Result',
            'code' => 'match_result',
            'is_active' => true,
        ]);
        $doubleChance = PredictionMarket::factory()->create([
            'name' => 'Double Chance',
            'code' => 'double_chance',
            'is_active' => true,
        ]);

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $resultMarket->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 55,
        ]);
        $suggestion = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $doubleChance->id,
            'outcome_code' => 'home_or_draw',
            'outcome_label' => 'Home or Draw',
            'probability' => 72,
        ]);

        $bookmaker = $this->bookmaker();
        $bookmaker->update(['configuration' => [
            'lookup_url' => 'https://lookup.test/slips/{code}',
            'lookup_selections_path' => 'data.selections',
        ]]);

        Http::fake([
            'lookup.test/*' => Http::response([
                'data' => [
                    'selections' => [[
                        'home' => $fixture->homeTeam->name,
                        'away' => $fixture->awayTeam->name,
                        'market' => 'Match Result',
                        'outcome' => 'Home Win',
                    ]],
                ],
            ]),
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $plainToken = 'predit_'.Str::random(40);
        $user->mobileAccessTokens()->create([
            'token_hash' => hash('sha256', $plainToken),
            'name' => 'Test device',
            'expires_at' => now()->addDay(),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->postJson('/api/v1/mobile/analyzer', [
                'code' => 'PICK1',
                'bookmaker' => $bookmaker->slug,
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.suggestions.0.prediction_id', $suggestion->id)
            ->assertJsonPath('data.suggestions.0.can_add', true)
            ->assertJsonPath('data.suggestions.0.outcome_label', 'Home or Draw')
            ->assertJsonPath('data.suggestions.0.prediction.id', $suggestion->id)
            ->assertJsonPath('data.suggestions.0.fixture.id', $fixture->id);
    }

    public function test_analyzer_shows_a_partial_model_combo_when_some_legs_are_unmatched(): void
    {
        $market = PredictionMarket::factory()->create([
            'name' => 'Match Result',
            'code' => 'match_result',
            'is_active' => true,
        ]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 60,
        ]);

        $slipText = implode("\n", [
            $fixture->homeTeam->name.' vs '.$fixture->awayTeam->name.' | Match Result | Home Win',
            'Unknown FC vs Nowhere United | Match Result | Home Win',
        ]);

        $this->post('/analyzer', ['slip_text' => $slipText])
            ->assertOk()
            ->assertSee('1 of 2 legs');
    }

    private function bookmaker(string $slug = 'sportybet', string $name = 'SportyBet'): BookmakerIntegration
    {
        return BookmakerIntegration::create([
            'name' => $name,
            'slug' => $slug,
            'driver' => $slug,
            'website_url' => 'https://www.'.$slug.'.com',
            'is_enabled' => true,
            'supports_direct_booking' => false,
        ]);
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string, 3: string, 4: int}>  $selections
     */
    private function slip(BookmakerIntegration $bookmaker, array $selections): BettingSlip
    {
        $slip = BettingSlip::create([
            'uuid' => (string) Str::uuid(),
            'bookmaker_integration_id' => $bookmaker->id,
            'status' => BettingSlipStatus::Draft,
            'code_status' => BookingCodeStatus::Unavailable,
            'selections_count' => count($selections),
            'share_token' => Str::random(48),
        ]);

        foreach ($selections as $index => [$home, $away, $market, $outcome, $probability]) {
            $slip->selections()->create([
                'home_team_name' => $home,
                'away_team_name' => $away,
                'league_name' => 'Premier League',
                'market_name' => $market,
                'outcome_label' => $outcome,
                'probability' => $probability,
                'kickoff_at' => now()->addDay(),
                'sort_order' => $index,
            ]);
        }

        return $slip;
    }
}
