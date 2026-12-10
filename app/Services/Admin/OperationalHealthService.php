<?php

namespace App\Services\Admin;

use App\Enums\FixtureStatus;
use App\Enums\PredictionStatus;
use App\Models\AuditLog;
use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\SportsApiLog;
use App\Models\SystemSetting;
use App\Services\Football\FootballDataService;
use App\Services\Prediction\PredictionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class OperationalHealthService
{
    public function __construct(
        private readonly PredictionService $predictions,
        private readonly FootballDataService $football,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return [
            'database' => $this->databaseStatus(),
            'cache' => $this->cacheStatus(),
            'queue' => $this->queueStatus(),
            'ai_engine' => $this->aiStatus(),
            'football_provider' => [
                'provider' => $this->football->provider()->name(),
                'configured' => $this->football->isConfigured(),
                'mode' => $this->football->mode(),
            ],
            'sportapi' => [
                'configured' => filled(config('football.sportapi_key')),
                'lineup_rows' => FixtureLineup::query()->count(),
                'fixtures_with_lineups' => FixtureLineup::query()->distinct()->count('fixture_id'),
                'last_sync_at' => SystemSetting::get('football.sportapi_last_sync_at'),
            ],
            'latest_sync' => [
                'fixture_at' => Fixture::query()->max('last_synced_at'),
                'api_log' => SportsApiLog::query()
                    ->latest('created_at')
                    ->latest('id')
                    ->first(['id', 'provider', 'endpoint', 'success', 'status_code', 'duration_ms', 'created_at']),
            ],
            'predictions' => $this->predictionStatus(),
            'recent_audit' => AuditLog::query()
                ->with('user:id,name,email')
                ->latest('created_at')
                ->latest('id')
                ->limit(8)
                ->get(['id', 'user_id', 'action', 'auditable_type', 'auditable_id', 'created_at']),
        ];
    }

    /**
     * @return array{ok: bool, connection: string}
     */
    private function databaseStatus(): array
    {
        try {
            DB::select('select 1');

            return ['ok' => true, 'connection' => (string) DB::getDefaultConnection()];
        } catch (Throwable) {
            return ['ok' => false, 'connection' => (string) DB::getDefaultConnection()];
        }
    }

    /**
     * @return array{ok: bool, store: string}
     */
    private function cacheStatus(): array
    {
        $key = 'operational-health:'.bin2hex(random_bytes(8));

        try {
            Cache::put($key, true, 10);
            $connected = Cache::pull($key, false) === true;

            return ['ok' => $connected, 'store' => (string) config('cache.default')];
        } catch (Throwable) {
            return ['ok' => false, 'store' => (string) config('cache.default')];
        }
    }

    /**
     * @return array{queued: int, failed: int, oldest_at: mixed}
     */
    private function queueStatus(): array
    {
        if (! Schema::hasTable('jobs') || ! Schema::hasTable('failed_jobs')) {
            return ['queued' => 0, 'failed' => 0, 'oldest_at' => null];
        }

        $oldest = DB::table('jobs')->min('available_at');

        return [
            'queued' => DB::table('jobs')->count(),
            'failed' => DB::table('failed_jobs')->count(),
            'oldest_at' => $oldest ? now()->createFromTimestamp((int) $oldest) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function aiStatus(): array
    {
        $health = $this->predictions->engineHealth();
        unset($health['error']);

        return $health;
    }

    /**
     * @return array<string, int>
     */
    private function predictionStatus(): array
    {
        return [
            'upcoming' => Fixture::upcoming()->count(),
            'upcoming_without_predictions' => Fixture::upcoming()
                ->whereDoesntHave('predictions')
                ->count(),
            'finished_with_pending' => Fixture::query()
                ->where('status', FixtureStatus::Finished->value)
                ->whereHas('predictions', fn ($query) => $query
                    ->whereDoesntHave('result')
                    ->orWhereHas('result', fn ($result) => $result->where('status', PredictionStatus::Pending->value)))
                ->count(),
            'prediction_rows' => Prediction::count(),
            'pending_history' => PredictionHistory::query()
                ->where('status', PredictionStatus::Pending->value)
                ->count(),
        ];
    }
}
