<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Auth\AuthServiceInterface;
use App\Services\Auth\LocalAuthService;
use App\Services\SettingService;
use App\Sso\NullSsoProvider;
use App\Sso\SsoProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Facades\Socialite;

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

        // SSO PNJ adapter. Until PNJ supplies a real provider, this is the
        // fail-loud placeholder (see docs/SSO.md). Tests override it.
        $this->app->bind(SsoProvider::class, NullSsoProvider::class);

        // Google OAuth provider — bind when Google credentials are configured
        // (separate from PNJ SSO flag so both can coexist independently).
        if (config('services.google.client_id') && config('services.google.client_secret')) {
            $this->app->bind('google_oauth_provider', function () {
                return new Socialite;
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

        RateLimiter::for('otp-request', function (Request $request) {
            return [
                Limit::perMinute(5)->by('request-ip:'.$request->ip()),
                Limit::perHour(5)->by('request-email:'.hash('sha256', strtolower((string) $request->input('email')))),
            ];
        });
        RateLimiter::for('otp-verify', function (Request $request) {
            return [
                Limit::perMinute(10)->by('verify-ip:'.$request->ip()),
                Limit::perMinutes(10, 5)->by('verify-email:'.hash('sha256', strtolower((string) $request->input('email')))),
            ];
        });

        Route::pattern('pengajuan', '[0-9]+');
        Route::pattern('invoice', '[0-9]+');
        Route::pattern('proof', '[0-9]+');
        Route::pattern('metode', '[0-9]+');
        Route::pattern('opsi', '[0-9]+');

        // Super Admin bypasses all policy checks
        Gate::before(function (User $user, string $ability) {
            return $user->role === 'super_admin' ? true : null;
        });
    }
}
