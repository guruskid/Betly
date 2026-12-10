<?php

use App\Jobs\GeneratePredictionsJob;
use App\Jobs\SettlePredictionsJob;
use App\Jobs\SyncFootballDataJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new SyncFootballDataJob)
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('football-sync');

Schedule::job(new GeneratePredictionsJob)
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('prediction-generation');

Schedule::command('betly:expire-booking-codes')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('booking-code-expiry');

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

Schedule::command('betly:reconcile-reliability --apply')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->name('reliability-reconciliation');
