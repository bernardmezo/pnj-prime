<?php

namespace App\Http\Middleware;

use App\Models\TenantProfile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensure external customers have completed their tenant profile.
 *
 * PNJ SSO customers are internal civitas accounts and do not need a tenant
 * profile. Other customers must complete one before accessing customer pages.
 */
class EnsureCustomerProfileComplete
{
    /**
     * Routes that should be accessible even without tenant profile.
     *
     * @var array<string>
     */
    protected array $exceptRoutes = [
        'customer.tenant.show',
        'customer.tenant.store',
        'customer.pdp.consent',
        'profile.edit',
        'profile.update',
        'logout',
        'dashboard',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || ! $user->isExternalCustomer()) {
            return $next($request);
        }

        // Allow access to excepted routes
        $routeName = $request->route()?->getName();
        if ($routeName && in_array($routeName, $this->exceptRoutes, true)) {
            return $next($request);
        }

        // Check if tenant profile exists and has basic required data
        $tenantProfile = $user->tenantProfile;

        if (! $tenantProfile || ! $this->isProfileComplete($tenantProfile)) {
            // Store intended URL to redirect back after completion
            if (! $request->is('tenant-profile') && ! $request->is('tenant-profile/*')) {
                $request->session()->put('profile_completion_intended_url', $request->fullUrl());
            }

            return redirect()
                ->route('customer.tenant.show')
                ->with('info', 'Silakan lengkapi profil customer eksternal terlebih dahulu untuk mengakses fitur ini.');
        }

        return $next($request);
    }

    /**
     * Check if tenant profile has minimum required data.
     */
    protected function isProfileComplete(TenantProfile $tenantProfile): bool
    {
        // At minimum, company_name is required
        return ! empty($tenantProfile->company_name);
    }
}
