<?php

namespace Tests\Feature;

use App\Models\BookmakerIntegration;
use App\Models\League;
use App\Models\PredictionMarket;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed();

        return User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);
    }

    public function test_admin_can_create_leagues_teams_and_fixtures(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.leagues.store'), [
            'name' => 'Test Premier Division',
            'short_name' => 'Test Premier',
            'country' => 'Testland',
            'priority' => 3,
            'season' => 2026,
            'is_active' => 1,
        ])->assertRedirect(route('admin.leagues.index'));

        $league = League::where('name', 'Test Premier Division')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.teams.store'), [
            'name' => 'Test Athletic',
            'short_name' => 'Test Ath',
            'country' => 'Testland',
            'is_active' => 1,
        ])->assertRedirect(route('admin.teams.index'));

        $home = Team::where('name', 'Test Athletic')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.teams.store'), [
            'name' => 'Test Rovers',
            'short_name' => 'Test Rov',
            'country' => 'Testland',
            'is_active' => 1,
        ])->assertRedirect(route('admin.teams.index'));

        $away = Team::where('name', 'Test Rovers')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.fixtures.store'), [
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'status' => 'scheduled',
            'venue' => 'Test Ground',
            'is_featured' => 1,
        ])->assertRedirect(route('admin.fixtures.index'));

        $this->assertDatabaseHas('fixtures', [
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
        ]);
    }

    public function test_admin_can_update_market_settings_and_bookmaker_configuration(): void
    {
        $admin = $this->admin();

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.markets.update', $market), [
            'name' => 'Full-time Result',
            'code' => 'match_result',
            'category' => 'result',
            'description' => 'Updated description',
            'sort_order' => 1,
            'is_active' => 1,
            'supports_direct_booking' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('prediction_markets', ['id' => $market->id, 'name' => 'Full-time Result']);

        $this->actingAs($admin)->patch(route('admin.ai.update'), [
            'minimum_probability' => 42,
            'high_confidence' => 72,
            'medium_confidence' => 48,
            'experimental_notice' => 'Experimental while calibration is limited.',
        ])->assertRedirect();

        $this->assertSame('42', SystemSetting::get('ai.minimum_probability'));

        $bookmaker = BookmakerIntegration::where('slug', 'sportybet')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.integrations.bookmakers.update', $bookmaker), [
            'name' => 'SportyBet',
            'slug' => 'sportybet',
            'website_url' => 'https://www.sportybet.com',
            'betting_url' => 'https://www.sportybet.com/ng/sport/football',
            'booking_path' => '/booking-codes',
            'code_path' => 'data.booking_code',
            'manual_instructions' => 'Copy the selections manually.',
            'is_enabled' => 1,
        ])->assertRedirect();

        $bookmaker->refresh();
        $this->assertSame('/booking-codes', $bookmaker->configuration['booking_path']);

        $this->actingAs($admin)->post(route('admin.integrations.bookmakers.validate', $bookmaker))->assertRedirect();
        $this->assertSame('manual_only', $bookmaker->fresh()->last_test_status);
    }

    public function test_admin_can_update_platform_settings(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.settings.update'), [
            'settings' => [
                'platform.tagline' => 'Serious football analytics.',
            ],
        ])->assertRedirect();

        $this->assertSame('Serious football analytics.', SystemSetting::get('platform.tagline'));
    }
}
