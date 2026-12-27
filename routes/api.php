<?php

use App\Http\Controllers\Api\Mobile\AnalysisController;
use App\Http\Controllers\Api\Mobile\AnalyzerController;
use App\Http\Controllers\Api\Mobile\AuthController;
use App\Http\Controllers\Api\Mobile\AutoPickController;
use App\Http\Controllers\Api\Mobile\BillingController;
use App\Http\Controllers\Api\Mobile\BookmakerController;
use App\Http\Controllers\Api\Mobile\BootstrapController;
use App\Http\Controllers\Api\Mobile\DeviceController;
use App\Http\Controllers\Api\Mobile\FixtureController;
use App\Http\Controllers\Api\Mobile\HistoryController;
use App\Http\Controllers\Api\Mobile\KeystoneController;
use App\Http\Controllers\Api\Mobile\NotificationController;
use App\Http\Controllers\Api\Mobile\PlanController;
use App\Http\Controllers\Api\Mobile\ProfileController;
use App\Http\Controllers\Api\Mobile\SavedPredictionController;
use App\Http\Controllers\Api\Mobile\SlipController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/mobile')->name('api.mobile.')->group(function (): void {
    Route::middleware(['mobile-auth:optional', 'throttle:mobile-public'])->group(function (): void {
        Route::get('bootstrap', BootstrapController::class)->name('bootstrap');
        Route::get('fixtures', [FixtureController::class, 'index'])->name('fixtures.index');
        Route::get('fixtures/live', [FixtureController::class, 'live'])->name('fixtures.live');
        Route::get('fixtures/{fixture}', [FixtureController::class, 'show'])->name('fixtures.show');
        Route::get('fixtures/{fixture}/analysis', AnalysisController::class)
            ->middleware('throttle:mobile-analysis')
            ->name('fixtures.analysis');
        Route::get('history', HistoryController::class)->name('history');
        Route::get('keystone', KeystoneController::class)->name('keystone');
        Route::get('bookmakers', BookmakerController::class)->name('bookmakers');
        Route::get('plans', PlanController::class)->name('plans');
        Route::post('auto-pick', AutoPickController::class)
            ->middleware('throttle:mobile-analysis')
            ->name('auto-pick');
        Route::post('analyzer', AnalyzerController::class)->name('analyzer');
    });

    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:mobile-login')
            ->name('register');
        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:mobile-login')
            ->name('login');
        Route::post('two-factor', [AuthController::class, 'twoFactor'])
            ->middleware('throttle:mobile-two-factor')
            ->name('two-factor');
    });

    Route::middleware(['mobile-auth', 'throttle:mobile-sensitive'])->group(function (): void {
        Route::get('auth/me', ProfileController::class)->name('auth.me');
        Route::patch('auth/me', [ProfileController::class, 'update'])->name('auth.me.update');
        Route::put('auth/password', [ProfileController::class, 'updatePassword'])->name('auth.password');
        Route::delete('auth/account', [ProfileController::class, 'destroy'])->name('auth.account.destroy');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
        Route::post('devices/unregister', [DeviceController::class, 'destroy'])->name('devices.destroy');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::patch('notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences');
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        Route::get('saved-predictions', [SavedPredictionController::class, 'index'])->name('saved-predictions.index');
        Route::post('saved-predictions/{prediction}/toggle', [SavedPredictionController::class, 'toggle'])->name('saved-predictions.toggle');
        Route::delete('saved-predictions/{prediction}', [SavedPredictionController::class, 'destroy'])->name('saved-predictions.destroy');

        Route::get('slips', [SlipController::class, 'index'])->name('slips.index');
        Route::get('slips/{bettingSlip:share_token}', [SlipController::class, 'show'])->name('slips.show');
        Route::post('slips', [SlipController::class, 'store'])->name('slips.store');
        Route::post('slips/{bettingSlip:share_token}/code', [SlipController::class, 'generateCode'])->name('slips.code');
        Route::post('slips/{bettingSlip:share_token}/keep', [SlipController::class, 'keep'])->name('slips.keep');
        Route::post('slips/{bettingSlip:share_token}/celebrate', [SlipController::class, 'celebrate'])->name('slips.celebrate');
        Route::delete('slips/{bettingSlip:share_token}', [SlipController::class, 'destroy'])->name('slips.destroy');

        Route::post('billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
        Route::get('billing/transactions', [BillingController::class, 'transactions'])->name('billing.transactions');
        Route::post('billing/checkout/{reference}/verify', [BillingController::class, 'verify'])->name('billing.verify');
        Route::post('billing/subscription/cancel', [BillingController::class, 'cancelSubscription'])->name('billing.subscription.cancel');
    });
});
