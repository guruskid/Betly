<?php

namespace App\Providers;

use App\Services\Billing\PaystackService;
use App\Services\Billing\PlanAccessService;
use App\Services\Football\ApiFootballProvider;
use App\Services\Football\FootballProvider;
use App\Services\Football\TheSportsDbProvider;
use App\Services\Prediction\PredictionEngineClient;
use App\Services\ProviderCircuitBreaker;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FootballProvider::class, function (): FootballProvider {
            if (config('football.provider') === 'api-football') {
                return new ApiFootballProvider(
                    apiKey: config('football.api_key'),
                    baseUrl: (string) config('football.base_url'),
                    timeout: (int) config('football.timeout'),
                    retryTimes: (int) config('football.retry_times'),
                    cacheTtl: (int) config('football.cache_ttl'),
                );
            }

            return new TheSportsDbProvider(
                apiKey: config('football.sportsdb_key'),
                baseUrl: (string) config('football.sportsdb_base_url'),
                timeout: (int) config('football.timeout'),
                retryTimes: (int) config('football.retry_times'),
                cacheTtl: (int) config('football.cache_ttl'),
            );
        });

        $this->app->singleton(PredictionEngineClient::class, fn (): PredictionEngineClient => new PredictionEngineClient(
            baseUrl: (string) config('betly.engine_url'),
            timeout: (int) config('betly.engine_timeout'),
            enabled: (bool) config('betly.enabled'),
            circuitBreaker: $this->app->make(ProviderCircuitBreaker::class),
        ));

        $this->app->singleton(PaystackService::class, fn (): PaystackService => new PaystackService(
            secretKey: config('plans.paystack.secret_key'),
            baseUrl: (string) config('plans.paystack.base_url'),
        ));
    }

    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.betly');
        Paginator::defaultSimpleView('vendor.pagination.betly');

        RateLimiter::for('prediction-builder', function (Request $request): Limit {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        View::composer('*', function ($view): void {
            $user = auth()->user();
            $access = app(PlanAccessService::class);
            $user?->loadMissing('notificationPreferences');

            $view->with('accountPlan', $access->currentPlan($user));
            $view->with('accountHasPremium', $access->hasPremium($user));
            $view->with('accountMaxSelections', $access->maxBuilderSelections($user));
            $view->with('accountUnreadNotifications', $user?->unreadNotifications()->count() ?? 0);
            $view->with('accountRemindersEnabled', $user
                ? ($user->notificationPreferences?->responsible_play_reminders ?? true)
                : false);
        });
    }
}
