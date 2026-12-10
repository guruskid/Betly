<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SportsApiLog;
use App\Models\SystemSetting;
use App\Services\Football\FootballDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    private function baseUrl(): string
    {
        return match (config('football.provider')) {
            'api-football' => (string) config('football.base_url'),
            'thesportsdb' => (string) config('football.sportsdb_base_url'),
            default => (string) config('football.data_org_base_url'),
        };
    }

    private function credentialEnv(): string
    {
        return match (config('football.provider')) {
            'api-football' => 'API_FOOTBALL_KEY',
            'thesportsdb' => 'THESPORTSDB_API_KEY',
            default => 'FOOTBALL_DATA_ORG_KEY',
        };
    }
}
