<?php

namespace App\Services\Prediction;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PredictionAnalyticsService
{
    /**
     * @return array<string, float|int>
     */
    public function overview(): array
    {
        return Cache::remember('analytics.overview', now()->addMinutes(5), function (): array {
            $settled = PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                ->first();

            $total = (int) ($settled->total ?? 0);
            $wins = (int) ($settled->wins ?? 0);

            $pending = PredictionHistory::where('status', 'pending')->where('is_backtest', false)->count();
            $void = PredictionHistory::where('status', 'void')->where('is_backtest', false)->count();

            $backtest = PredictionHistory::query()->where('is_backtest', true)
                ->whereIn('status', ['won', 'lost'])
                ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                ->first();

            $backtestTotal = (int) ($backtest->total ?? 0);
            $backtestWins = (int) ($backtest->wins ?? 0);

            return [
                'total' => $total,
                'wins' => $wins,
                'losses' => $total - $wins,
                'pending' => $pending,
                'void' => $void,
                'accuracy' => $total > 0 ? round(($wins / $total) * 100, 1) : 0.0,
                'backtest_total' => $backtestTotal,
                'backtest_wins' => $backtestWins,
                'backtest_losses' => $backtestTotal - $backtestWins,
                'backtest_void' => PredictionHistory::where('status', 'void')->where('is_backtest', true)->count(),
                'backtest_accuracy' => $backtestTotal > 0 ? round(($backtestWins / $backtestTotal) * 100, 1) : 0.0,
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function byMarket(): Collection
    {
        $rows = Cache::remember('analytics.by_market', now()->addMinutes(5), function (): array {
            return PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->selectRaw("market_category, market_name, COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                ->groupBy('market_category', 'market_name')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row): array => [
                    'category' => $row->market_category,
                    'market' => $row->market_name,
                    'total' => (int) $row->total,
                    'wins' => (int) $row->wins,
                    'accuracy' => (int) $row->total > 0 ? round(((int) $row->wins / (int) $row->total) * 100, 1) : 0.0,
                ])->all();
        });

        return collect($rows);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function byLeague(): Collection
    {
        $rows = Cache::remember('analytics.by_league', now()->addMinutes(5), function (): array {
            return PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->selectRaw("league_id, league_name, COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                ->groupBy('league_id', 'league_name')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row): array => [
                    'league_id' => $row->league_id,
                    'league' => $row->league_name ?? 'Unknown',
                    'total' => (int) $row->total,
                    'wins' => (int) $row->wins,
                    'accuracy' => (int) $row->total > 0 ? round(((int) $row->wins / (int) $row->total) * 100, 1) : 0.0,
                ])->all();
        });

        return collect($rows);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function timeline(string $period = 'daily'): Collection
    {
        $rows = Cache::remember('analytics.timeline.'.$period, now()->addMinutes(5), function () use ($period): array {
            $query = PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->whereNotNull('settled_at');

            match ($period) {
                'weekly' => $query->where('settled_at', '>=', now()->subWeeks(12))
                    ->selectRaw("DATE_FORMAT(settled_at, '%x-W%v') as bucket, MIN(settled_at) as period_start, COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                    ->groupBy('bucket'),
                'monthly' => $query->where('settled_at', '>=', now()->subMonths(12))
                    ->selectRaw("DATE_FORMAT(settled_at, '%Y-%m') as bucket, MIN(settled_at) as period_start, COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                    ->groupBy('bucket'),
                default => $query->where('settled_at', '>=', now()->subDays(30))
                    ->selectRaw('DATE(settled_at) as bucket, MIN(settled_at) as period_start, COUNT(*) as total, SUM(CASE WHEN status = \'won\' THEN 1 ELSE 0 END) as wins')
                    ->groupBy('bucket'),
            };

            return $query->orderBy('bucket')->get()->map(fn ($row): array => [
                'bucket' => (string) $row->bucket,
                'label' => $this->bucketLabel((string) $row->bucket, $period),
                'total' => (int) $row->total,
                'wins' => (int) $row->wins,
                'accuracy' => (int) $row->total > 0 ? round(((int) $row->wins / (int) $row->total) * 100, 1) : 0.0,
            ])->all();
        });

        return collect($rows);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function byConfidence(): Collection
    {
        $rows = Cache::remember('analytics.by_confidence', now()->addMinutes(5), function (): array {
            return PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->selectRaw("confidence, COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                ->groupBy('confidence')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row): array => [
                    'confidence' => $row->confidence,
                    'total' => (int) $row->total,
                    'wins' => (int) $row->wins,
                    'accuracy' => (int) $row->total > 0 ? round(((int) $row->wins / (int) $row->total) * 100, 1) : 0.0,
                ])->all();
        });

        return collect($rows);
    }

    /**
     * @return array<string, int|float>
     */
    public function platformStats(): array
    {
        return Cache::remember('analytics.platform', now()->addMinutes(5), function (): array {
            $overview = $this->overview();

            return [
                'fixtures' => Fixture::count(),
                'upcoming' => Fixture::upcoming()->count(),
                'predictions' => Prediction::count(),
                'leagues' => League::where('is_active', true)->count(),
                'members' => User::count(),
                'accuracy' => $overview['accuracy'],
                'wins' => $overview['wins'],
                'settled' => $overview['total'],
                'backtest_accuracy' => $overview['backtest_accuracy'],
                'backtest_settled' => $overview['backtest_total'],
                'backtest_wins' => $overview['backtest_wins'],
            ];
        });
    }

    /**
     * Brier score and log loss for settled binary goal markets.
     *
     * 1X2 rows are excluded because a single outcome row carries only the
     * probability assigned to that pick, not a full three-way distribution;
     * scoring it as binary would misrepresent the model. Goal markets (BTTS,
     * over/under, half-time goals) are genuine binary events.
     *
     * @return array{samples: int, brier_score: float|null, log_loss: float|null}
     */
    public function scoring(): array
    {
        return Cache::remember('analytics.scoring', now()->addMinutes(5), function (): array {
            $rows = PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->where(function ($query): void {
                    $query->where('market_name', 'like', 'Total Goals%')
                        ->orWhere('market_name', 'like', 'Both Teams%')
                        ->orWhere('market_name', 'like', 'Half-time Goals%');
                })
                ->get(['probability', 'status']);

            $brier = $logLoss = 0.0;
            $samples = $rows->count();

            foreach ($rows as $row) {
                $probability = min(0.999, max(0.001, (float) $row->probability / 100));
                $won = $row->status === 'won' ? 1.0 : 0.0;
                $brier += ($probability - $won) ** 2;
                $logLoss -= ($won * log($probability)) + ((1 - $won) * log(1 - $probability));
            }

            return [
                'samples' => $samples,
                'brier_score' => $samples > 0 ? round($brier / $samples, 4) : null,
                'log_loss' => $samples > 0 ? round($logLoss / $samples, 4) : null,
            ];
        });
    }

    /**
     * Reliability buckets: what the model promised versus what happened.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function calibration(): Collection
    {
        $rows = Cache::remember('analytics.calibration', now()->addMinutes(5), function (): array {
            return PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->selectRaw("FLOOR(probability / 10) * 10 as bucket, COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins, AVG(probability) as predicted")
                ->groupBy('bucket')
                ->orderBy('bucket')
                ->get()
                ->map(function ($row): array {
                    $total = (int) $row->total;
                    $wins = (int) $row->wins;
                    $predicted = round((float) $row->predicted, 1);
                    $observed = $total > 0 ? round(($wins / $total) * 100, 1) : 0.0;

                    return [
                        'bucket' => (string) ((int) $row->bucket).'–'.(((int) $row->bucket) + 9).'%',
                        'total' => $total,
                        'wins' => $wins,
                        'predicted' => $predicted,
                        'observed' => $observed,
                        'gap' => round($observed - $predicted, 1),
                    ];
                })->all();
        });

        return collect($rows);
    }

    /**
     * Settled performance grouped by the model version that produced the call.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function byModelVersion(): Collection
    {
        $rows = Cache::remember('analytics.by_model_version', now()->addMinutes(5), function (): array {
            return PredictionHistory::query()->where('is_backtest', false)
                ->whereIn('status', ['won', 'lost'])
                ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.model_version')) as model_version, COUNT(*) as total, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as wins")
                ->groupBy('model_version')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row): array => [
                    'model_version' => $row->model_version ?: 'unknown',
                    'total' => (int) $row->total,
                    'wins' => (int) $row->wins,
                    'accuracy' => (int) $row->total > 0 ? round(((int) $row->wins / (int) $row->total) * 100, 1) : 0.0,
                ])->all();
        });

        return collect($rows);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function unmatchedSettlements(): Collection
    {
        return PredictionHistory::query()->where('is_backtest', false)
            ->selectRaw('status, COUNT(*) as total')
            ->whereIn('status', ['won', 'lost', 'void', 'pending'])
            ->groupBy('status')
            ->get()
            ->map(fn ($row): array => ['status' => $row->status, 'total' => (int) $row->total]);
    }

    private function bucketLabel(string $bucket, string $period): string
    {
        try {
            return match ($period) {
                'monthly' => Carbon::createFromFormat('Y-m', $bucket)->format('M Y'),
                'weekly' => $bucket,
                default => Carbon::parse($bucket)->format('d M'),
            };
        } catch (\Throwable) {
            return $bucket;
        }
    }

    public function clearCache(): void
    {
        foreach (['overview', 'by_market', 'by_league', 'by_confidence', 'platform', 'timeline.daily', 'timeline.weekly', 'timeline.monthly', 'scoring', 'calibration', 'by_model_version'] as $key) {
            Cache::forget('analytics.'.$key);
        }
    }
}
