<?php

namespace App\Providers;

use App\Enums\BettingSlipStatus;
use App\Models\Announcement;
use App\Models\BettingSlip;
use App\Models\User;
use App\Services\Billing\BachsGateway;
use App\Services\Billing\PaymentGatewayManager;
use App\Services\Billing\PaystackService;
use App\Services\Billing\PlanAccessService;
use App\Services\Football\ApiFootballProvider;
use App\Services\Football\FootballDataOrgProvider;
use App\Services\Football\FootballProvider;
use App\Services\Football\SportApiClient;
use App\Services\Football\SportApiProvider;
use App\Services\Football\TheSportsDbProvider;
use App\Services\MultiSport\ApiBasketballClient;
use App\Services\MultiSport\ApiRugbyClient;
use App\Services\MultiSport\EspnMultiSportClient;
use App\Services\MultiSport\SportyBetBasketballClient;
use App\Services\MultiSport\SportyBetTableTennisClient;
use App\Services\MultiSport\SportyBetTennisClient;
use App\Services\MultiSport\TheSportsDbMultiSportClient;
use App\Services\Prediction\PredictionEngineClient;
use App\Services\ProviderCircuitBreaker;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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

            if (config('football.provider') === 'sportapi') {
                return new SportApiProvider($this->app->make(SportApiClient::class));
            }

            if (config('football.provider') === 'football-data-org') {
                return new FootballDataOrgProvider(
                    apiKey: config('football.data_org_key'),
                    baseUrl: (string) config('football.data_org_base_url'),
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

        $this->app->singleton(ApiFootballProvider::class, fn (): ApiFootballProvider => new ApiFootballProvider(
            apiKey: config('football.api_key'),
            baseUrl: (string) config('football.base_url'),
            timeout: (int) config('football.timeout'),
            retryTimes: (int) config('football.retry_times'),
            cacheTtl: (int) config('football.cache_ttl'),
        ));

        $this->app->singleton(SportApiClient::class, fn (): SportApiClient => new SportApiClient(
            apiKey: config('football.sportapi_key'),
            baseUrl: (string) config('football.sportapi_base_url'),
            timeout: (int) config('football.sportapi_timeout'),
            cacheTtl: (int) config('football.sportapi_cache_ttl'),
            circuitBreaker: $this->app->make(ProviderCircuitBreaker::class),
        ));

        $this->app->singleton(PredictionEngineClient::class, fn (): PredictionEngineClient => new PredictionEngineClient(
            baseUrl: (string) config('betly.engine_url'),
            timeout: (int) config('betly.engine_timeout'),
            enabled: (bool) config('betly.enabled'),
            circuitBreaker: $this->app->make(ProviderCircuitBreaker::class),
        ));

        $this->app->singleton(EspnMultiSportClient::class, fn (): EspnMultiSportClient => new EspnMultiSportClient(
            baseUrl: (string) config('betly.multi_sport.espn.base_url'),
        ));

        $this->app->singleton(TheSportsDbMultiSportClient::class, fn (): TheSportsDbMultiSportClient => new TheSportsDbMultiSportClient(
            apiKey: config('betly.multi_sport.thesportsdb.key'),
            baseUrl: (string) config('betly.multi_sport.thesportsdb.base_url'),
        ));

        $this->app->singleton(ApiRugbyClient::class, fn (): ApiRugbyClient => new ApiRugbyClient(
            apiKey: config('betly.multi_sport.api_rugby.key'),
            baseUrl: (string) config('betly.multi_sport.api_rugby.base_url'),
        ));

        $this->app->singleton(ApiBasketballClient::class, fn (): ApiBasketballClient => new ApiBasketballClient(
            apiKey: config('betly.multi_sport.api_basketball.key'),
            baseUrl: (string) config('betly.multi_sport.api_basketball.base_url'),
        ));

        $this->app->singleton(SportyBetTennisClient::class, fn (): SportyBetTennisClient => new SportyBetTennisClient);

        $this->app->singleton(SportyBetBasketballClient::class, fn (): SportyBetBasketballClient => new SportyBetBasketballClient);

        $this->app->singleton(SportyBetTableTennisClient::class, fn (): SportyBetTableTennisClient => new SportyBetTableTennisClient);

        $this->app->singleton(PaystackService::class, fn (): PaystackService => new PaystackService(
            secretKey: config('plans.paystack.secret_key'),
            baseUrl: (string) config('plans.paystack.base_url'),
        ));

        $this->app->singleton(BachsGateway::class, function (): BachsGateway {
            $secretKey = config('plans.bachs.secret_key');
            $baseUrl = (string) config('plans.bachs.base_url');

            if (is_string($secretKey) && str_starts_with($secretKey, 'sk_sandbox_') && $baseUrl === 'https://api.bachs.io') {
                $baseUrl = 'https://sandbox-api.bachs.io';
            }

            return new BachsGateway(
                secretKey: $secretKey,
                baseUrl: $baseUrl,
                sandboxEmail: config('plans.bachs.sandbox_email'),
            );
        });

        $this->app->singleton(PaymentGatewayManager::class, fn (): PaymentGatewayManager => new PaymentGatewayManager([
            $this->app->make(PaystackService::class),
            $this->app->make(BachsGateway::class),
        ]));
    }

    public function boot(): void
    {
        Gate::define('viewLogViewer', fn (?User $user): bool => $user?->isAdmin() ?? false);

        VerifyEmail::toMailUsing(function (object $notifiable, string $url): MailMessage {
            $expires = (int) config('auth.verification.expire', 60);

            return (new MailMessage)
                ->subject('Verify your Betly email address')
                ->greeting("Welcome to Betly, {$notifiable->name}.")
                ->line('Confirm this email address to unlock saved predictions, daily digests and payment receipts.')
                ->action('Verify email address', $url)
                ->line("This link expires in {$expires} minutes.")
                ->line("If you didn't create a Betly account, you can safely ignore this email.")
                ->salutation('— The Betly team');
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));
            $expires = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject('Reset your Betly password')
                ->greeting("Hello {$notifiable->name},")
                ->line('We received a request to reset the password for your Betly account.')
                ->action('Choose a new password', $url)
                ->line("This link expires in {$expires} minutes.")
                ->line("If you didn't request this, no action is needed. Your password stays unchanged.")
                ->salutation('— The Betly team');
        });

        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $celebrationSlip = null;

            if ($user !== null) {
                $celebrationSlip = BettingSlip::query()
                    ->with(['bookmaker', 'selections'])
                    ->where('user_id', $user->id)
                    ->where('status', BettingSlipStatus::Won->value)
                    ->latest('settled_at')
                    ->limit(20)
                    ->get()
                    ->first(fn (BettingSlip $slip): bool => $slip->needsCelebration());
            }

            $view->with('siteAnnouncement', Announcement::query()->active()->forUser($user)->latest()->first());
            $view->with('celebrationSlip', $celebrationSlip);
        });

        Paginator::defaultView('vendor.pagination.betly');
        Paginator::defaultSimpleView('vendor.pagination.betly');

        RateLimiter::for('prediction-builder', function (Request $request): Limit {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('mobile-login', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower((string) $request->input('email')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('mobile-two-factor', function (Request $request): Limit {
            return Limit::perMinute(10)->by(
                hash('sha256', (string) $request->input('challenge_id')).'|'.$request->ip(),
            );
        });

        RateLimiter::for('mobile-public', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // A review is CPU-bound on the shared VPS, so on-demand analysis gets a
        // much tighter budget than the read-only fixture endpoints.
        RateLimiter::for('mobile-analysis', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('mobile-sensitive', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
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
