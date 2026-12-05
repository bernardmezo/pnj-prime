<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Auth\AuthServiceInterface;
use App\Services\Auth\LocalAuthService;
use App\Services\SettingService;
use App\Sso\GoogleSsoProvider;
use App\Sso\NullSsoProvider;
use App\Sso\SsoProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * Binds AuthServiceInterface to LocalAuthService (simulation mode).
     * To enable SSO PNJ, replace LocalAuthService with SsoAuthService here —
     * no changes required elsewhere in the codebase.
     */
    public function register(): void
    {
        $this->app->singleton(
            AuthServiceInterface::class,
            LocalAuthService::class,
        );

        // SSO adapter. Until PNJ supplies a real provider, this is the
        // fail-loud placeholder (see docs/SSO.md). Tests override it.
        $this->app->bind(SsoProvider::class, NullSsoProvider::class);

        // Google OAuth provider — bind when SSO is enabled.
        if (config('services.sso.enabled')) {
            $this->app->bind('sso_provider_google', function () {
                return new GoogleSsoProvider(
                    config('services.sso.client_id'),
                    config('services.sso.client_secret'),
                    config('services.sso.redirect_uri', '${APP_URL}/sso/callback')
                );
            });
        }

        $this->app->singleton(SettingService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        \Illuminate\Support\Facades\RateLimiter::for('otp-request', function (\Illuminate\Http\Request $request) {
            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by('request-ip:'.$request->ip()),
                \Illuminate\Cache\RateLimiting\Limit::perHour(5)->by('request-email:'.hash('sha256', strtolower((string) $request->input('email')))),
            ];
        });
        \Illuminate\Support\Facades\RateLimiter::for('otp-verify', function (\Illuminate\Http\Request $request) {
            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('verify-ip:'.$request->ip()),
                \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 5)->by('verify-email:'.hash('sha256', strtolower((string) $request->input('email')))),
            ];
        });

        Route::pattern('pengajuan', '[0-9]+');
        Route::pattern('invoice', '[0-9]+');
        Route::pattern('proof', '[0-9]+');
        Route::pattern('metode', '[0-9]+');
        Route::pattern('opsi', '[0-9]+');

        // Super Admin bypasses all policy checks
        \Illuminate\Support\Facades\Gate::before(function (User $user, string $ability) {
            return $user->role === 'super_admin' ? true : null;
        });
    }
}
