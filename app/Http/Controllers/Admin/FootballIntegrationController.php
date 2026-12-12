<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Models\SportsApiLog;
use App\Models\SystemSetting;
use App\Services\Football\ApiFootballSupplementImporter;
use App\Services\Football\FootballDataService;
use App\Services\Football\SportApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

class FootballIntegrationController extends Controller
{
    public function index(FootballDataService $football): View
    {
        return view('admin.integrations.football', [
            'configured' => $football->isConfigured(),
            'provider' => $football->provider()->name(),
            'mode' => $football->mode(),
            'baseUrl' => $this->baseUrl(),
            'credentialEnv' => $this->credentialEnv(),
            'settings' => [
                'data_mode' => SystemSetting::get('football.data_mode', $football->mode()),
                'refresh_minutes' => SystemSetting::get('football.refresh_minutes', 15),
            ],
            'logs' => SportsApiLog::where('provider', $football->provider()->name())->latest('created_at')->limit(10)->get(),
            'sportApiConfigured' => filled(config('football.sportapi_key')),
            'sportApiLastSync' => SystemSetting::get('football.sportapi_last_sync_at'),
            'sportApiLineupRows' => FixtureLineup::query()->count(),
            'sportApiFixtures' => FixtureLineup::query()->distinct()->count('fixture_id'),
            'apiFootballConfigured' => filled(config('football.api_key')),
            'apiFootballLastSync' => SystemSetting::get('football.api_football_last_sync_at'),
            'apiFootballLeagues' => count((array) config('football.api_football_leagues', [])),
            'apiFootballFixtures' => Fixture::query()->where('provider_id', 'like', 'api-football:%')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'data_mode' => ['required', 'in:live,demo'],
            'refresh_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
        ]);

        SystemSetting::put('football.data_mode', $validated['data_mode'], 'string', 'football', 'live or demo display/source mode.');
        SystemSetting::put('football.refresh_minutes', (string) $validated['refresh_minutes'], 'integer', 'football');

        return back()->with('success', 'Football integration settings updated.');
    }

    public function test(FootballDataService $football): RedirectResponse
    {
        if (! $football->isConfigured()) {
            return back()->with('warning', "No API key is configured. Add {$this->credentialEnv()} to .env and clear the config cache.");
        }

        try {
            $leagues = $football->provider()->leagues();
        } catch (Throwable $exception) {
            return back()->with('error', 'Provider test failed: '.$exception->getMessage());
        }

        return back()->with('success', 'Provider responded successfully. '.count($leagues).' league records received.');
    }

    public function sync(Request $request, FootballDataService $football): RedirectResponse
    {
        if (! $football->isConfigured()) {
            return back()->with('warning', "Demo mode is active. Add {$this->credentialEnv()} to sync live data.");
        }

        try {
            $upcoming = $football->syncFixtures(1, 7);
            $live = $football->syncLiveFixtures();
        } catch (Throwable $exception) {
            return back()->with('error', 'Sync failed: '.$exception->getMessage());
        }

        return back()->with('success', "Sync complete. {$upcoming['fixtures']} fixtures created, {$upcoming['updated']} updated, {$live['updated']} live fixtures refreshed.");
    }

    public function syncSportApi(SportApiService $sportApi): RedirectResponse
    {
        if (! $sportApi->isConfigured()) {
            return back()->with('warning', 'Add SPORTAPI_KEY to .env and clear the config cache before syncing lineups.');
        }

        try {
            $lineups = $sportApi->syncLineups(1, 30, 120);
            $statistics = $sportApi->syncStatistics(2, 60);
        } catch (Throwable $exception) {
            return back()->with('error', 'SportAPI sync failed: '.$exception->getMessage());
        }

        SystemSetting::put('football.sportapi_last_sync_at', now()->toIso8601String(), 'datetime', 'football');

        return back()->with(
            'success',
            "SportAPI sync complete. {$lineups['lineups']} lineups and {$statistics['updated']} stat sets saved.",
        );
    }

    public function syncApiFootball(ApiFootballSupplementImporter $importer): RedirectResponse
    {
        if (! $importer->isConfigured()) {
            return back()->with('warning', 'Add API_FOOTBALL_KEY to .env and clear the config cache before syncing the supplement feed.');
        }

        try {
            $fixtures = $importer->importDateRange(
                Carbon::today()->subDays((int) config('football.api_football_days_back', 1)),
                Carbon::today()->addDays((int) config('football.api_football_days_forward', 14)),
            );
            $live = $importer->importLive();
        } catch (Throwable $exception) {
            return back()->with('error', 'API-Football sync failed: '.$exception->getMessage());
        }

        SystemSetting::put('football.api_football_last_sync_at', now()->toIso8601String(), 'datetime', 'football');

        return back()->with(
            'success',
            "API-Football supplement sync complete. {$fixtures['created']} fixtures created, {$fixtures['updated']} updated, {$live['updated']} live refreshed.",
        );
    }

    private function baseUrl(): string
    {
        return match (config('football.provider')) {
            'api-football' => (string) config('football.base_url'),
            'thesportsdb' => (string) config('football.sportsdb_base_url'),
            'sportapi' => (string) config('football.sportapi_base_url'),
            default => (string) config('football.data_org_base_url'),
        };
    }

    private function credentialEnv(): string
    {
        return match (config('football.provider')) {
            'api-football' => 'API_FOOTBALL_KEY',
            'thesportsdb' => 'THESPORTSDB_API_KEY',
            'sportapi' => 'SPORTAPI_KEY',
            default => 'FOOTBALL_DATA_ORG_KEY',
        };
    }
}
