<?php

namespace Tests\Feature;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_recommended_pick_shows_when_it_has_been_added(): void
    {
        $this->seed();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Roma', 'short_name' => 'Roma'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Lazio', 'short_name' => 'Lazio'])->id,
            'kickoff_at' => now()->addHours(5),
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Recommended for you')
            ->assertSee('Add');

        $this->actingAs($user)
            ->withSession(['builder.selections' => [$prediction->id]])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Added')
            ->assertDontSee('Add Home Win to builder');
    }

    public function test_notifications_filters_and_watchlist_pages_render_for_members(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Watchlist next')
            ->assertSee('Notifications');

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notifications')
            ->assertSee('All notification types');

        $this->actingAs($user)
            ->get(route('notifications.index', ['status' => 'unread']))
            ->assertOk()
            ->assertSee('Unread');

        $this->actingAs($user)
            ->get(route('saved-filters.index'))
            ->assertOk()
            ->assertSee('Save a filter set')
            ->assertSee('Your filter sets');

        $this->actingAs($user)
            ->post(route('saved-filters.store'), [
                'name' => 'High confidence',
                'filters' => ['confidence' => 'high', 'date' => 'weekend'],
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('saved-filters.index'))
            ->assertOk()
            ->assertSee('High confidence');

        $this->actingAs($user)
            ->get(route('watchlist.index'))
            ->assertOk()
            ->assertSee('Watched fixtures');

        $this->actingAs($user)
            ->post(route('watchlist.toggle', $fixture))
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('watchlist.index'))
            ->assertOk()
            ->assertSee($fixture->homeTeam->name)
            ->assertSee('Remove');
    }

    public function test_profile_settings_page_shows_each_account_section_once(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertOk();

        $html = $response->getContent();

        $this->assertSame(1, substr_count($html, 'Responsible play</h2>'));
        $this->assertSame(1, substr_count($html, 'Two-factor authentication</h2>'));
    }
}
