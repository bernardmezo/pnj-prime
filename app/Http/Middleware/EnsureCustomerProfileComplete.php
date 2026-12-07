<?php

namespace App\Http\Middleware;

use App\Models\TenantProfile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensure customer has completed their tenant profile.
 *
 * If a customer (role: customer) accesses any page except the tenant-profile
 * page and they don't have a tenant profile, redirect them to the tenant
 * profile page to complete their data.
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

        // Only apply to authenticated customers
        if (! $user || ! $user->isCustomer()) {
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
                ->with('info', 'Silakan lengkapi profil usaha Anda terlebih dahulu untuk mengakses fitur ini.');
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
