<?php

namespace Tests\Feature;

use App\Http\Controllers\SavedFilterController;
use App\Http\Controllers\WatchlistController;
use App\Models\Fixture;
use App\Models\SavedFilter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class EngagementOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::delete('/testing/saved-filters/{savedFilter}', [SavedFilterController::class, 'destroy'])
            ->middleware('web');
        Route::post('/testing/watchlist/{fixture}', [WatchlistController::class, 'toggle'])
            ->middleware('web')
            ->name('watchlist.toggle');
        Route::get('/testing/watchlist', [WatchlistController::class, 'index'])->middleware('web');
    }

    public function test_user_cannot_delete_another_users_saved_filter(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $savedFilter = SavedFilter::create([
            'user_id' => $owner->id,
            'name' => 'High confidence',
            'filters' => ['confidence' => 'high'],
        ]);

        $response = $this->actingAs($otherUser)
            ->delete("/testing/saved-filters/{$savedFilter->id}");

        $response->assertNotFound();
        $this->assertModelExists($savedFilter);
    }

    public function test_watchlist_toggle_and_listing_are_scoped_to_the_current_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $owner->watchedFixtures()->attach($fixture);

        $this->actingAs($otherUser)
            ->get('/testing/watchlist')
            ->assertOk()
            ->assertViewHas('fixtures', fn ($fixtures): bool => $fixtures->isEmpty());

        $this->actingAs($otherUser)
            ->post("/testing/watchlist/{$fixture->id}")
            ->assertRedirect();

        $this->assertDatabaseHas('watched_fixtures', [
            'user_id' => $owner->id,
            'fixture_id' => $fixture->id,
        ]);
        $this->assertDatabaseHas('watched_fixtures', [
            'user_id' => $otherUser->id,
            'fixture_id' => $fixture->id,
        ]);
    }
}
