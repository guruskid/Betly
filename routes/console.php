<?php

use App\Jobs\GeneratePredictionsJob;
use App\Jobs\SettlePredictionsJob;
use App\Jobs\SyncFootballDataJob;
use App\Jobs\SyncLiveScoresJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new SyncLiveScoresJob)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('live-score-sync');

Schedule::job(new SyncFootballDataJob)
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('football-sync');

// Run ten minutes after the odds and line-up sync jobs at :00/:30 so the model
// picks up late team news and bookmaker lines before kick-off.
Schedule::job(new GeneratePredictionsJob)
    ->cron('10,40 * * * *')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('prediction-generation');

Schedule::command('betly:expire-booking-codes')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('booking-code-expiry');

Schedule::command('betly:sync-market-odds --days=14 --limit=120')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('market-odds-sync');

// Football-Data.co.uk publishes finished results for the top five European
// leagues. A daily refresh keeps recent form current for the fixtures the
// primary live feed only lists a few days ahead.
Schedule::command('football:import-free')
    ->dailyAt('03:20')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('top-league-history');

$sportApiConfigured = fn (): bool => filled(config('football.sportapi_key'));
$apiFootballConfigured = fn (): bool => filled(config('football.api_key'));

Schedule::command('betly:sync-sportapi --lineups --days=1 --window=120 --limit=30')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->when($sportApiConfigured)
    ->name('sportapi-lineups');

Schedule::command('betly:sync-sportapi --stats --finished-days=2 --limit=30')
    ->everyThreeHours()
    ->withoutOverlapping()
    ->onOneServer()
    ->when($sportApiConfigured)
    ->name('sportapi-statistics');

Schedule::command('betly:sync-sportapi --backfill-lineups --history-days=14 --limit=60')
    ->dailyAt('04:15')
    ->withoutOverlapping()
    ->onOneServer()
    ->when($sportApiConfigured)
    ->name('sportapi-lineup-backfill');

// API-Football runs alongside SportAPI: it fills competitions the primary feed
// does not publish and keeps their live scores fresh.
Schedule::command('betly:sync-api-football --no-live')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->when($apiFootballConfigured)
    ->name('api-football-fixtures');

// SportAPI is the primary live feed, so API-Football only backs up the
// competitions it supplements. Polling it every five minutes duplicated work
// and burned a second quota.
Schedule::command('betly:sync-api-football --live-only')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->when($apiFootballConfigured)
    ->name('api-football-live');

// Basketball, tennis, rugby, ice hockey and cricket fixtures/results.
Schedule::command('betly:sync-sports --days-back=1 --days-forward=3 --sleep=100')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('multi-sport-sync');

Schedule::command('betly:import-sportybet-football --timeline=24')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('sportybet-football-gap-sync');

Schedule::command('betly:import-boxing-fixtures')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('boxing-fixture-sync');

Schedule::command('betly:import-darts-fixtures')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('darts-fixture-sync');

Schedule::command('betly:import-tennis-fixtures')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('tennis-fixture-sync');

Schedule::command('betly:import-ice-hockey-fixtures --timeline=168')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('ice-hockey-fixture-sync');

Schedule::command('betly:import-ice-hockey-history --days=3 --sleep=500')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('ice-hockey-history-sync');

// Update recent table-tennis results and settlement inputs from the public
// results archive; existing fixture rows are refreshed rather than duplicated.
Schedule::command('betly:import-table-tennis-history --pages=20 --active --active-limit=50 --sleep=50')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('table-tennis-history-sync');

Schedule::command('betly:backfill-sport-markets --sport=table_tennis --days=2 --limit=300')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('table-tennis-market-backfill');

Schedule::command('betly:enrich-basketball-stats --days=3 --limit=12 --sleep=1500')
    ->everyTwoHours()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('basketball-free-throw-stats');

// Backfill newly supported basketball markets for finished games that were
// predicted before the market expansion; existing market rows are preserved.
Schedule::command('betly:backfill-sport-markets --sport=basketball --days=2 --limit=200')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('basketball-market-backfill');

Schedule::command('betly:repair-settlements --days=14 --limit=100')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('settlement-repair');

Schedule::command('betly:delete-past-slips')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('past-slip-deletion');

Schedule::command('betking:warm-feeds --days=5')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->name('betking-feed-warmer');

Schedule::command('sportybet:warm-feeds --days=3')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->name('sportybet-feed-warmer');

Schedule::job(new SettlePredictionsJob)
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('prediction-settlement');

Schedule::command('notifications:send-daily-prediction-digest')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('daily-prediction-digest');

Schedule::command('betly:train-ai --real-only --sport=all')
    ->dailyAt('04:30')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->runInBackground()
    ->name('ai-model-training');

Schedule::command('betly:backtest-ai --real-only --folds=4')
    ->weeklyOn(1, '05:00')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->runInBackground()
    ->name('ai-model-backtest');

// Model Intelligence: mirror registry/comparisons/deployments, refresh
// monitoring and push settled live feedback. Challenger retraining never
// overwrites production models; promotion always needs admin approval.
Schedule::command('betly:model-intelligence-sync --monitoring')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('model-intelligence-sync');

Schedule::command('betly:model-intelligence-retrain --sports=all --market=match_result --algorithms=xgboost,logistic_regression')
    ->weeklyOn(1, '04:45')
    ->withoutOverlapping(180)
    ->onOneServer()
    ->runInBackground()
    ->name('model-intelligence-retrain');

// Dedicated Qwen review queue. It only inspects fixtures that already have
// predictions; the job itself never touches the prediction pipeline. Closest
// kick-offs are queued first and the batch size matches the CPU budget (about
// 45-50 reviews per hour), so every upcoming match gets reviewed automatically
// before it starts without building a multi-day queue.
Schedule::command('betly:queue-prediction-analyses --limit=4')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('ai-analysis-queue');

Schedule::command('betly:prune-sports-logs --days=30')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('sports-log-pruning');

Schedule::command('betly:sync-team-logos --limit=60 --sleep=4')
    ->hourlyAt(20)
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground()
    ->name('team-logo-sync');

Schedule::command('betly:sync-payment-plans')
    ->dailyAt('02:45')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('payment-plan-sync');

Schedule::command('betly:reconcile-payments --minutes=15')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('payment-reconciliation');

Schedule::command('betly:reconcile-reliability --apply')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('reliability-reconciliation');

Schedule::command('betly:repair-recommendations')
    ->dailyAt('03:05')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('recommendation-repair');
