<?php

namespace App\Http\Middleware;

use App\Models\ExternalLink;
use App\Models\Fitur;
use App\Models\Pengajuan;
use App\Models\Product;
use App\Models\ProdukUnggulan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            // Flash messages from back()->with('success', ...) / with('error', ...)
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            // Active feature keys drive menu visibility (see lib/roles.js +
            // DashboardLayout/CustomerTabs filtering). Missing table (fresh
            // install) yields null = show everything.
            'active_fitur' => Schema::hasTable('fitur')
                ? Fitur::where('aktif', true)->pluck('key')->all()
                : null,
            'fitur' => Schema::hasTable('fitur')
                ? Fitur::where('aktif', true)->pluck('key')->all()
                : null,
            // External links for public navigation (LMS, main site, etc.)
            'external_links' => Schema::hasTable('external_links')
                ? ExternalLink::where('is_active', true)->orderBy('sort_order')->get(['id', 'label', 'url', 'open_new_tab'])
                : [],
            // Pending counts for staff badges (only computed when staff is authenticated)
            'pending_counts' => fn () => ($request->user() && $request->user()->isStaff() && Schema::hasTable('pengajuan'))
                ? [
                    'menunggu_verifikasi' => Pengajuan::whereIn('status', ['Diajukan', 'Menunggu Invoice'])->count(),
                    'verifikasi_bayar' => Pengajuan::where('status', 'Menunggu Verifikasi Pembayaran')->count(),
                    'menunggu_pimpinan' => Schema::hasTable('produk_unggulan') ? ProdukUnggulan::where('status', 'Diajukan')->count() : 0,
                    'menunggu_rtpu_produk' => (Schema::hasTable('produk_unggulan') ? ProdukUnggulan::where('status', 'Diajukan')->count() : 0)
                        + (Schema::hasTable('products') ? Product::whereIn('curation_status', ['pending', 'verified'])->whereIn('creator_role_snapshot', ['admin_pengelola', 'admin_p3m', 'admin_jurusan'])->count() : 0),
                    'persetujuan_final_produk' => Schema::hasTable('products')
                        ? Product::whereIn('curation_status', ['pending', 'verified'])->where('creator_role_snapshot', 'admin_rtpu')->count()
                        : 0,
                ]
                : null,
            // SSO PNJ is off unless explicitly enabled; the SSO PNJ login button reads this.
            'sso_enabled' => (bool) config('services.sso.enabled'),
            // Google OAuth 2.0 ("Continue with Google") for external customers.
            'google_oauth_enabled' => (bool) (config('services.google.client_id') && config('services.google.client_secret')),
        ];
    }
}
