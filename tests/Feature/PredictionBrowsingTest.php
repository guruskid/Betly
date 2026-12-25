<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\TeamForm;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Support\EventStructuredData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PredictionBrowsingTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_can_browse_and_filter_predictions(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Arsenal'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Chelsea'])->id,
        ]);

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.2,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $this->get('/predictions')->assertOk()->assertSee('Arsenal')->assertSee('Chelsea');
        $this->get('/predictions?confidence=high')->assertOk()->assertSee('Arsenal');
        $this->get('/predictions?confidence=low')->assertOk()->assertDontSee('Arsenal');
        $this->get('/predictions?market=match_result')->assertOk()->assertSee('Home Win');

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Arsenal')
            ->assertSee('Chelsea')
            ->assertSee('Market probabilities')
            ->assertSee('Home Win')
            ->assertSee('<link rel="canonical" href="'.route('predictions.show', $fixture).'">', false)
            ->assertSee('<meta name="robots" content="index, follow">', false);
    }

    public function test_match_page_falls_back_to_computed_positions_when_standings_are_not_synced(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Table Leaders'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Table Chasers'])->id,
            'kickoff_at' => now()->addDay(),
        ]);

        Fixture::factory()->finished(2, 0)->create([
            'league_id' => $fixture->league_id,
            'home_team_id' => $fixture->home_team_id,
            'away_team_id' => $fixture->away_team_id,
            'kickoff_at' => now()->subDay(),
        ]);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('1st in league')
            ->assertSee('2nd in league');
    }

    public function test_finished_fixture_pages_without_predictions_are_noindexed(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'kickoff_at' => now()->subYear(),
        ]);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_paginated_league_filter_renders_and_out_of_range_pages_are_not_found(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHour()]);
        $this->predict($fixture, $market, 'home', 'Home Win', 61.0);

        $this->get('/predictions?league='.$fixture->league_id)
            ->assertOk()
            ->assertSee('<meta name="robots" content="index, follow">', false);

        $this->get('/predictions?league='.$fixture->league_id.'&page=3')
            ->assertNotFound();
    }

    public function test_empty_prediction_filters_are_noindexed(): void
    {
        $this->seed();

        $this->get('/predictions?league=999999')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_the_market_filter_shows_that_market_and_ranks_by_its_probability(): void
    {
        $this->seed();

        $result = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $btts = PredictionMarket::where('code', 'btts')->firstOrFail();

        $quiet = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Quiet Rovers'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Quiet Town'])->id,
            'kickoff_at' => now()->addHour(),
        ]);
        $lively = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Lively United'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Lively City'])->id,
            'kickoff_at' => now()->addHours(4),
        ]);

        $this->predict($quiet, $result, 'home', 'Home Win', 71.4);
        $this->predict($quiet, $btts, 'yes', 'Both Teams To Score', 41.2);
        $this->predict($lively, $result, 'away', 'Away Win', 55.0);
        $this->predict($lively, $btts, 'no', 'Both Teams To Score', 88.6);

        $this->get('/predictions?market=btts')
            ->assertOk()
            ->assertSeeInOrder(['Lively United', 'Quiet Rovers'])
            ->assertDontSee('Away Win')
            ->assertDontSee('Home Win');

        $this->get('/predictions?market=match_result')
            ->assertOk()
            ->assertSeeInOrder(['Quiet Rovers', 'Home Win', 'Lively United', 'Away Win']);
    }

    public function test_fixtures_kicking_off_within_five_minutes_drop_off_the_board(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $starting = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Kickoff Soon'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Soon Rovers'])->id,
            'kickoff_at' => now()->addMinutes(3),
        ]);
        $later = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Kickoff Later'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Later Rovers'])->id,
            'kickoff_at' => now()->addMinutes(20),
        ]);

        $this->predict($starting, $market, 'home', 'Home Win', 61.0);
        $this->predict($later, $market, 'home', 'Home Win', 61.0);

        // A slip takes time to build, so a match about to start is not offered.
        $this->get('/predictions')
            ->assertOk()
            ->assertSee('Kickoff Later')
            ->assertDontSee('Kickoff Soon');

        $startingPick = $starting->predictions()->firstOrFail();

        $this->postJson(route('builder.add', $startingPick))
            ->assertStatus(422)
            ->assertJson(['ok' => false]);
    }

    private function predict(Fixture $fixture, PredictionMarket $market, string $code, string $label, float $probability): Prediction
    {
        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => $code,
            'outcome_label' => $label,
            'probability' => $probability,
            'confidence' => PredictionConfidence::Medium,
            'is_recommended' => true,
        ]);
    }

    public function test_a_pick_added_from_the_predictions_page_is_marked_as_added(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Slip Town'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Slip City'])->id,
            'kickoff_at' => now()->addHours(2),
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = $this->predict($fixture, $market, 'home', 'Home Win', 62.5);

        $this->get('/predictions')->assertOk()->assertDontSee('Added');

        $this->postJson(route('builder.add', $prediction))
            ->assertOk()
            ->assertJson(['ok' => true, 'count' => 1]);

        $this->get('/predictions')
            ->assertOk()
            ->assertSee('Added')
            ->assertDontSee('Add Home Win to slip');
    }

    public function test_analysis_page_marks_unbookable_markets_as_manual_only_without_an_add_action(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'ht_over_under_3_5')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'under_3_5',
            'outcome_label' => 'Under 3.5 First-Half Goals',
            'probability' => 88,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->actingAs($user)->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Half-time Goals 3.5')
            ->assertSee('Manual only')
            ->assertDontSee(route('builder.add', $prediction), false);
    }

    public function test_the_head_to_head_panel_shows_each_clubs_previous_match(): void
    {
        $this->seed();

        $arsenal = Team::factory()->create(['name' => 'Arsenal', 'short_name' => 'Arsenal']);
        $chelsea = Team::factory()->create(['name' => 'Chelsea', 'short_name' => 'Chelsea']);

        $upcoming = Fixture::factory()->create([
            'home_team_id' => $arsenal->id,
            'away_team_id' => $chelsea->id,
            'kickoff_at' => now()->addDays(2),
        ]);

        // Arsenal's last match: a 3-1 away win at Everton.
        Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Everton', 'short_name' => 'Everton'])->id,
            'away_team_id' => $arsenal->id,
            'home_score' => 1,
            'away_score' => 3,
            'status' => 'finished',
            'kickoff_at' => now()->subDays(4),
        ]);

        // Chelsea's last match: a 0-0 at home to Fulham.
        Fixture::factory()->create([
            'home_team_id' => $chelsea->id,
            'away_team_id' => Team::factory()->create(['name' => 'Fulham', 'short_name' => 'Fulham'])->id,
            'home_score' => 0,
            'away_score' => 0,
            'status' => 'finished',
            'kickoff_at' => now()->subDays(6),
        ]);

        $this->get(route('predictions.show', $upcoming))
            ->assertOk()
            ->assertSee('Last match played')
            ->assertSee('Everton')
            ->assertSee('1–3')
            ->assertSee('Fulham')
            ->assertSee('0–0');
    }

    public function test_the_match_page_publishes_complete_event_structured_data(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Napoli', 'short_name' => 'Napoli'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'AC Milan', 'short_name' => 'Milan'])->id,
            'kickoff_at' => now()->addDay(),
            'venue' => 'Stadio Diego Armando Maradona',
        ]);
        $fixture->load('league');

        $html = $this->get(route('predictions.show', $fixture))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/application\/ld\+json">(.*?)<\/script>/s', $html);

        preg_match('/application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $data = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('SportsEvent', $data['@type']);
        $this->assertSame('Napoli vs AC Milan', $data['name']);
        $this->assertNotEmpty($data['startDate']);

        // Google marks an event invalid without a location.
        $this->assertArrayHasKey('location', $data);
        $this->assertSame('Stadio Diego Armando Maradona', $data['location']['name']);

        foreach (['endDate', 'eventStatus', 'image', 'description', 'performer', 'organizer', 'homeTeam', 'awayTeam'] as $field) {
            $this->assertArrayHasKey($field, $data, "Missing {$field} in the event structured data.");
        }

        $this->assertCount(2, $data['performer']);
        $this->assertSame($fixture->league->name, $data['organizer']['name']);
    }

    public function test_the_event_location_falls_back_to_the_home_ground(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Torino', 'short_name' => 'Torino'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Lazio', 'short_name' => 'Lazio'])->id,
            'kickoff_at' => now()->addDay(),
            'venue' => null,
        ]);

        $data = EventStructuredData::forFixture($fixture->load(['homeTeam', 'awayTeam', 'league']));

        $this->assertSame('Torino home ground', $data['location']['name']);
    }

    public function test_previous_match_finds_a_duplicate_team_record_for_the_same_club(): void
    {
        $this->seed();

        // A re-sync can leave two records for the same club. The latest
        // fixture points at the new record while the history sits on the old.
        $old = Team::factory()->create([
            'name' => 'Real Sociedad',
            'short_name' => 'Sociedad',
            'country' => 'Spain',
        ]);
        $current = Team::factory()->create([
            'name' => 'Real Sociedad',
            'short_name' => 'Real Sociedad',
            'country' => 'Spain',
        ]);
        $getafe = Team::factory()->create([
            'name' => 'Getafe',
            'short_name' => 'Getafe',
            'country' => 'Spain',
        ]);

        $upcoming = Fixture::factory()->create([
            'home_team_id' => $current->id,
            'away_team_id' => $getafe->id,
            'kickoff_at' => now()->addDays(2),
        ]);

        Fixture::factory()->create([
            'home_team_id' => $old->id,
            'away_team_id' => $getafe->id,
            'home_score' => 0,
            'away_score' => 1,
            'status' => 'finished',
            'kickoff_at' => now()->subDays(4),
        ]);

        $this->get(route('predictions.show', $upcoming))
            ->assertOk()
            ->assertSee('Last match played')
            ->assertSee('0–1')
            ->assertDontSee('No completed match in the dataset');

        $previous = Fixture::query()->where('home_team_id', $old->id)->firstOrFail();
        $this->assertSame('L', $previous->resultFor($current->id));
    }

    public function test_previous_match_ignores_an_ambiguous_short_club_name(): void
    {
        $this->seed();

        // "Verona" alone could be Hellas Verona or Virtus Verona, so an
        // ambiguous short name must not borrow either club's history.
        $current = Team::factory()->create(['name' => 'Verona', 'country' => 'Italy']);
        $hellas = Team::factory()->create(['name' => 'Hellas Verona', 'country' => 'Italy']);
        $virtus = Team::factory()->create(['name' => 'Virtus Verona', 'country' => 'Italy']);
        $rival = Team::factory()->create(['name' => 'Roma', 'country' => 'Italy']);

        $upcoming = Fixture::factory()->create([
            'home_team_id' => $current->id,
            'away_team_id' => $rival->id,
            'kickoff_at' => now()->addDays(2),
        ]);

        Fixture::factory()->create([
            'home_team_id' => $hellas->id,
            'away_team_id' => $rival->id,
            'home_score' => 1,
            'away_score' => 0,
            'status' => 'finished',
            'kickoff_at' => now()->subDays(2),
        ]);

        Fixture::factory()->create([
            'home_team_id' => $virtus->id,
            'away_team_id' => $rival->id,
            'home_score' => 2,
            'away_score' => 0,
            'status' => 'finished',
            'kickoff_at' => now()->subDay(),
        ]);

        $exact = Fixture::factory()->create([
            'home_team_id' => $current->id,
            'away_team_id' => $rival->id,
            'home_score' => 3,
            'away_score' => 0,
            'status' => 'finished',
            'kickoff_at' => now()->subDays(5),
        ]);

        $this->assertSame($exact->id, $upcoming->previousMatchFor($current->id)?->id);
    }

    public function test_recent_form_excludes_the_fixture_being_predicted(): void
    {
        $this->seed();

        $home = Team::factory()->create(['name' => 'Arsenal']);
        $away = Team::factory()->create(['name' => 'Chelsea']);
        $fixture = Fixture::factory()->create([
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
        ]);

        // A settled duplicate record can point the form row at this very
        // fixture; it must not be read back as form going into the match.
        TeamForm::query()->create([
            'team_id' => $home->id,
            'league_id' => $fixture->league_id,
            'fixture_id' => $fixture->id,
            'played_at' => now()->subHour(),
            'result' => 'W',
        ]);
        TeamForm::query()->create([
            'team_id' => $home->id,
            'league_id' => $fixture->league_id,
            'played_at' => now()->subDays(2),
            'result' => 'L',
        ]);
        TeamForm::query()->create([
            'team_id' => $home->id,
            'league_id' => $fixture->league_id,
            'played_at' => now()->addDays(2),
            'result' => 'D',
        ]);

        $this->assertSame(['L'], $fixture->recentFormFor($home)->pluck('result')->all());

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Recent form');
    }

    public function test_recent_form_falls_back_to_completed_fixtures_for_a_duplicate_team_record(): void
    {
        $this->seed();

        // A provider re-sync can leave the upcoming fixture pointing at "Hull
        // City" while the completed matches sit on the older "Hull" record.
        $old = Team::factory()->create(['name' => 'Hull', 'country' => 'England']);
        $current = Team::factory()->create(['name' => 'Hull City', 'country' => 'England']);
        $rival = Team::factory()->create(['name' => 'Leeds', 'country' => 'England']);

        $fixture = Fixture::factory()->create([
            'home_team_id' => $current->id,
            'away_team_id' => $rival->id,
            'kickoff_at' => now()->addDay(),
        ]);

        Fixture::factory()->create([
            'home_team_id' => $old->id,
            'away_team_id' => $rival->id,
            'home_score' => 2,
            'away_score' => 0,
            'status' => 'finished',
            'kickoff_at' => now()->subDays(2),
        ]);
        Fixture::factory()->create([
            'home_team_id' => $rival->id,
            'away_team_id' => $old->id,
            'home_score' => 1,
            'away_score' => 1,
            'status' => 'finished',
            'kickoff_at' => now()->subDays(4),
        ]);

        $this->assertSame(['W', 'D'], $fixture->recentFormFor($current)->pluck('result')->all());

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Recent form')
            ->assertDontSee('No recent results');
    }

    public function test_a_fixture_without_predictions_has_an_honest_pending_state(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create();

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Predictions are being prepared');
    }

    public function test_followed_team_fixtures_are_prioritized_for_authenticated_visitors(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $followedTeam = Team::factory()->create(['name' => 'Followed United']);
        $ordinaryTeam = Team::factory()->create(['name' => 'Earlier FC']);
        $ordinary = Fixture::factory()->create([
            'home_team_id' => $ordinaryTeam->id,
            'kickoff_at' => now()->addHour(),
        ]);
        $followed = Fixture::factory()->create([
            'home_team_id' => $followedTeam->id,
            'kickoff_at' => now()->addDays(2),
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        foreach ([$ordinary, $followed] as $fixture) {
            Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'data_quality' => 0.9,
                'is_recommended' => true,
            ]);
        }
        $user->follows()->create([
            'followable_type' => Team::class,
            'followable_id' => $followedTeam->id,
        ]);

        $this->actingAs($user)
            ->get('/predictions')
            ->assertOk()
            ->assertSeeInOrder([$followed->homeTeam->name, $ordinary->homeTeam->name]);
    }
}
