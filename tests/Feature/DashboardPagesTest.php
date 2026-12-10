<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPagesTest extends TestCase
{
    use RefreshDatabase;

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
}
