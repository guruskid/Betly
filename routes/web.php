<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\Admin\AccuracyController;
use App\Http\Controllers\Admin\AiSettingsController;
use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BookmakerIntegrationController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FixtureController as AdminFixtureController;
use App\Http\Controllers\Admin\FootballIntegrationController;
use App\Http\Controllers\Admin\LeagueController as AdminLeagueController;
use App\Http\Controllers\Admin\MarketController as AdminMarketController;
use App\Http\Controllers\Admin\ModelIntelligenceController;
use App\Http\Controllers\Admin\OperationalHealthController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\PredictionController as AdminPredictionController;
use App\Http\Controllers\Admin\ResultController as AdminResultController;
use App\Http\Controllers\Admin\RevenueController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\SystemLogController;
use App\Http\Controllers\Admin\TeamController as AdminTeamController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\BetAnalyzerController;
use App\Http\Controllers\BettingSlipController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingWebhookController;
use App\Http\Controllers\BookmakerController;
use App\Http\Controllers\BuilderController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeagueController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PredictionController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\SafetyController;
use App\Http\Controllers\SavedFilterController;
use App\Http\Controllers\SavedPredictionController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserSlipController;
use App\Http\Controllers\WatchlistController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/how-it-works', [PageController::class, 'howItWorks'])->name('how-it-works');
Route::get('/responsible-gambling', [PageController::class, 'responsibleGambling'])->name('responsible-gambling');
Route::get('/privacy', [PageController::class, 'privacy'])->name('privacy');
Route::get('/terms', [PageController::class, 'terms'])->name('terms');
Route::get('/support', [PageController::class, 'support'])->name('support');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::get('/predictions', [PredictionController::class, 'index'])->name('predictions.index');
Route::get('/live', [PredictionController::class, 'live'])->name('live.index');
Route::get('/predictions/{fixture}', [PredictionController::class, 'show'])->name('predictions.show');
Route::get('/teams/{team:slug}', [TeamController::class, 'show'])->name('teams.show');
Route::get('/leagues/{league}', [LeagueController::class, 'show'])->name('leagues.show');
Route::get('/analyzer', [BetAnalyzerController::class, 'index'])->name('analyzer.index');
Route::post('/analyzer', [BetAnalyzerController::class, 'analyze'])->name('analyzer.analyze')->middleware('throttle:20,1');
Route::get('/results', [ResultController::class, 'index'])->name('results.index');
Route::get('/results/{fixture}', [ResultController::class, 'show'])->name('results.show');
Route::get('/bookmakers', [BookmakerController::class, 'index'])->name('bookmakers.index');
Route::get('/pricing', PricingController::class)->name('pricing');

Route::post('/webhooks/paystack', [BillingWebhookController::class, 'paystack'])
    ->middleware('throttle:300,1')
    ->name('webhooks.paystack');
Route::post('/webhooks/bachs', [BillingWebhookController::class, 'bachs'])
    ->middleware('throttle:300,1')
    ->name('webhooks.bachs');

Route::view('/billing/mobile/success', 'billing.mobile-result', ['successful' => true])
    ->name('billing.mobile.success');
Route::view('/billing/mobile/cancel', 'billing.mobile-result', ['successful' => false])
    ->name('billing.mobile.cancel');

Route::get('/builder', [BuilderController::class, 'index'])->name('builder.index');
Route::post('/builder/add/{prediction}', [BuilderController::class, 'add'])->name('builder.add')->middleware(['throttle:prediction-builder', 'not-self-excluded']);

Route::post('/builder/remove/{prediction}', [BuilderController::class, 'remove'])->name('builder.remove')->middleware('not-self-excluded');
Route::post('/builder/clear', [BuilderController::class, 'clear'])->name('builder.clear')->middleware('not-self-excluded');
Route::post('/builder/create-slip', [BuilderController::class, 'store'])->name('builder.store')->middleware(['throttle:prediction-builder', 'not-self-excluded']);
Route::post('/builder/auto-pick', [BuilderController::class, 'autoPick'])->name('builder.auto-pick')->middleware(['throttle:prediction-builder', 'not-self-excluded']);

Route::get('/slip/{bettingSlip:share_token}', [BettingSlipController::class, 'show'])->name('slips.show');
Route::post('/slip/{bettingSlip:share_token}/generate-code', [BettingSlipController::class, 'generateCode'])->name('slips.generate')->middleware(['throttle:10,1', 'not-self-excluded']);
Route::post('/slip/{bettingSlip:share_token}/keep', [BettingSlipController::class, 'keep'])->name('slips.keep')->middleware(['throttle:20,1', 'not-self-excluded']);
Route::post('/slip/{bettingSlip:share_token}/celebrate', [BettingSlipController::class, 'celebrate'])->name('slips.celebrate')->middleware(['throttle:30,1', 'not-self-excluded']);
Route::delete('/slip/{bettingSlip:share_token}', [BettingSlipController::class, 'destroy'])->name('slips.destroy')->middleware(['throttle:20,1', 'not-self-excluded']);
Route::post('/slip/{bettingSlip:share_token}/bookmaker', [BettingSlipController::class, 'changeBookmaker'])->name('slips.bookmaker')->middleware(['throttle:10,1', 'not-self-excluded']);
Route::delete('/slip/{bettingSlip:share_token}/selection/{selection}', [BettingSlipController::class, 'removeSelection'])->name('slips.remove-selection')->middleware(['throttle:10,1', 'not-self-excluded']);
Route::get('/slip/{bettingSlip:share_token}/selections.txt', [BettingSlipController::class, 'selections'])->name('slips.selections');
Route::get('/slip/{bettingSlip:share_token}/copy.json', [BettingSlipController::class, 'copyPayload'])->name('slips.copy');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:6,1');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->name('two-factor.challenge.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/billing/checkout/{plan}', [BillingController::class, 'checkout'])->name('billing.checkout')->middleware('not-self-excluded');
    Route::get('/billing/switch/{plan}', [BillingController::class, 'confirm'])->name('billing.confirm');
    Route::get('/billing/callback', [BillingController::class, 'callback'])->name('billing.callback');
    Route::post('/billing/subscription/cancel', [BillingController::class, 'cancelSubscription'])->name('billing.subscription.cancel');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/history', [DashboardController::class, 'history'])->name('dashboard.history');
    Route::get('/dashboard/saved', [SavedPredictionController::class, 'index'])->name('dashboard.saved');
    Route::post('/dashboard/saved/{prediction}', [SavedPredictionController::class, 'store'])->name('dashboard.saved.store');
    Route::delete('/dashboard/saved/{prediction}', [SavedPredictionController::class, 'destroy'])->name('dashboard.saved.destroy');
    Route::get('/dashboard/slips', [UserSlipController::class, 'index'])->name('dashboard.slips');
    Route::get('/dashboard/watchlist', [WatchlistController::class, 'index'])->name('watchlist.index');
    Route::post('/dashboard/watchlist/{fixture}', [WatchlistController::class, 'toggle'])->name('watchlist.toggle');
    Route::get('/dashboard/filters', [SavedFilterController::class, 'index'])->name('saved-filters.index');
    Route::post('/dashboard/filters', [SavedFilterController::class, 'store'])->name('saved-filters.store');
    Route::delete('/dashboard/filters/{savedFilter}', [SavedFilterController::class, 'destroy'])->name('saved-filters.destroy');
    Route::post('/follows/{type}/{id}', [FollowController::class, 'toggle'])->name('follows.toggle');

    Route::get('/dashboard/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/dashboard/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::patch('/dashboard/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::delete('/dashboard/notifications/read', [NotificationController::class, 'destroyRead'])->name('notifications.destroy-read');
    Route::delete('/dashboard/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard/transactions', [TransactionController::class, 'index'])->name('dashboard.transactions');
    Route::get('/dashboard/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/dashboard/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/dashboard/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::get('/dashboard/preferences', [PreferenceController::class, 'edit'])->name('notification-preferences.edit');
    Route::patch('/dashboard/preferences', [PreferenceController::class, 'update'])->name('notification-preferences.update');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::delete('/push-subscriptions/{pushSubscription}', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
    Route::get('/dashboard/account-security', [AccountSecurityController::class, 'index'])->name('account-security.index');
    Route::get('/two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
    Route::post('/two-factor/disable', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
    Route::patch('/dashboard/safety', [SafetyController::class, 'update'])->name('safety.update');
    Route::post('/dashboard/safety/self-exclusion', [SafetyController::class, 'selfExclude'])->name('safety.self-exclude');
    Route::post('/dashboard/safety/self-exclusion/end', [SafetyController::class, 'deactivateSelfExclusion'])->name('safety.self-exclusion-end');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function (): void {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    Route::resource('users', AdminUserController::class)->only(['index', 'edit', 'update', 'destroy']);
    Route::resource('announcements', AdminAnnouncementController::class)->except(['show']);
    Route::resource('leagues', AdminLeagueController::class)->except(['show']);
    Route::resource('teams', AdminTeamController::class)->except(['show']);
    Route::resource('fixtures', AdminFixtureController::class)->except(['show']);
    Route::post('/fixtures/{fixture}/generate', [AdminFixtureController::class, 'generate'])->name('fixtures.generate');

    Route::get('/markets', [AdminMarketController::class, 'index'])->name('markets.index');
    Route::patch('/markets/{market}', [AdminMarketController::class, 'update'])->name('markets.update');

    Route::get('/predictions', [AdminPredictionController::class, 'index'])->name('predictions.index');
    Route::delete('/predictions/{prediction}', [AdminPredictionController::class, 'destroy'])->name('predictions.destroy');
    Route::post('/predictions/generate', [AdminPredictionController::class, 'generateAll'])->name('predictions.generate');

    Route::get('/results', [AdminResultController::class, 'index'])->name('results.index');
    Route::post('/results/{fixture}/settle', [AdminResultController::class, 'settle'])->name('results.settle');
    Route::get('/accuracy', AccuracyController::class)->name('accuracy');

    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
    Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
    Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
    Route::patch('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::get('/revenue', RevenueController::class)->name('revenue');
    Route::post('/subscriptions/grant', [SubscriptionController::class, 'grant'])->name('subscriptions.grant');
    Route::post('/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');

    Route::get('/ai', [AiSettingsController::class, 'index'])->name('ai.index');
    Route::patch('/ai', [AiSettingsController::class, 'update'])->name('ai.update');
    Route::post('/ai/train', [AiSettingsController::class, 'train'])->name('ai.train');
    Route::post('/ai/generate', [AiSettingsController::class, 'generate'])->name('ai.generate');
    Route::post('/ai/analysis', [AiSettingsController::class, 'queueAnalysis'])->name('ai.analysis.queue');

    Route::prefix('intelligence')->name('intelligence.')->group(function (): void {
        Route::get('/', [ModelIntelligenceController::class, 'index'])->name('index');
        Route::get('/monitoring', [ModelIntelligenceController::class, 'monitor'])->name('monitor');
        Route::post('/sync', [ModelIntelligenceController::class, 'sync'])->name('sync');
        Route::post('/train', [ModelIntelligenceController::class, 'train'])->name('train');
        Route::post('/compare', [ModelIntelligenceController::class, 'compare'])->name('compare');
        Route::post('/ensembles', [ModelIntelligenceController::class, 'ensemble'])->name('ensembles');
        Route::post('/promote', [ModelIntelligenceController::class, 'promote'])->name('promote');
        Route::post('/reject', [ModelIntelligenceController::class, 'reject'])->name('reject');
        Route::post('/rollback', [ModelIntelligenceController::class, 'rollback'])->name('rollback');
        Route::post('/jobs/{job}/cancel', [ModelIntelligenceController::class, 'cancelJob'])->name('jobs.cancel');
    });

    Route::get('/integrations/football', [FootballIntegrationController::class, 'index'])->name('integrations.football');
    Route::patch('/integrations/football', [FootballIntegrationController::class, 'update'])->name('integrations.football.update');
    Route::post('/integrations/football/test', [FootballIntegrationController::class, 'test'])->name('integrations.football.test');
    Route::post('/integrations/football/sync', [FootballIntegrationController::class, 'sync'])->name('integrations.football.sync');
    Route::post('/integrations/football/sportapi-sync', [FootballIntegrationController::class, 'syncSportApi'])->name('integrations.football.sportapi-sync');
    Route::post('/integrations/football/api-football-sync', [FootballIntegrationController::class, 'syncApiFootball'])->name('integrations.football.api-football-sync');

    Route::get('/integrations/bookmakers', [BookmakerIntegrationController::class, 'index'])->name('integrations.bookmakers');
    Route::get('/integrations/bookmakers/{bookmaker}/edit', [BookmakerIntegrationController::class, 'edit'])->name('integrations.bookmakers.edit');
    Route::patch('/integrations/bookmakers/{bookmaker}', [BookmakerIntegrationController::class, 'update'])->name('integrations.bookmakers.update');
    Route::post('/integrations/bookmakers/{bookmaker}/validate', [BookmakerIntegrationController::class, 'validateConfiguration'])->name('integrations.bookmakers.validate');

    Route::get('/logs', [SystemLogController::class, 'index'])->name('logs.index');
    Route::get('/health', OperationalHealthController::class)->name('health');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');

    Route::get('/settings', [AdminSettingController::class, 'index'])->name('settings.index');
    Route::patch('/settings', [AdminSettingController::class, 'update'])->name('settings.update');
    Route::post('/settings', [AdminSettingController::class, 'store'])->name('settings.store');
    Route::delete('/settings/{setting}', [AdminSettingController::class, 'destroy'])->name('settings.destroy');
});
