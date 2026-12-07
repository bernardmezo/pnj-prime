<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\GoogleAuthService;
use App\Sso\SsoException;
use App\Sso\SsoService;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth as AuthFacade;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * SSO entry points.
 *
 * - /sso/redirect + /sso/callback  -> PNJ SSO (internal staff via config 'services.sso.enabled')
 * - /auth/google/redirect + /auth/google/callback  -> Google OAuth 2.0 (external customers via config 'services.google.client_id')
 *
 * Both can coexist independently.
 */
class SsoController extends Controller
{
    public function __construct(
        private SsoService $sso,
        private GoogleAuthService $googleAuth
    ) {}

    // ─── PNJ SSO (internal) ────────────────────────────────────────

    public function redirect(Request $request, string $provider = 'google')
    {
        $state = Str::random(40);
        $request->session()->put('sso_state', $state);

        $providerObj = $this->sso->provider($provider);

        return redirect()->away($providerObj->redirectUrl($state));
    }

    public function callback(Request $request, string $provider = 'google')
    {
        $expected = $request->session()->pull('sso_state');

        if (! $expected || ! hash_equals($expected, (string) $request->query('state', ''))) {
            abort(419, 'State SSO tidak valid.');
        }

        try {
            $user = $this->sso->findOrCreateCustomer(
                $this->sso->provider($provider)->resolveIdentity($request)
            );
        } catch (SsoException $e) {
            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        }

        AuthFacade::login($user, true);
        $request->session()->regenerate();

        return $this->redirectToIntended($request);
    }

    // ─── Google OAuth 2.0 (external customers) ─────────────────────

    public function googleRedirect(Request $request)
    {
        if (! config('services.google.client_id') || ! config('services.google.client_secret')) {
            abort(404);
        }

        return redirect()->away($this->googleAuth->getRedirectUrl());
    }

    public function googleCallback(Request $request)
    {
        if (! config('services.google.client_id') || ! config('services.google.client_secret')) {
            abort(404);
        }

        // Handle user cancellation: ?error=access_denied
        if ($request->has('error')) {
            $error = $request->query('error');
            $message = match ($error) {
                'access_denied' => 'Anda membatalkan izin akses ke akun Google.',
                default => 'Terjadi kesalahan saat login dengan Google: '.$error,
            };

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        try {
            $user = $this->googleAuth->handleCallback();
        } catch (InvalidStateException $e) {
            return redirect()->route('login')->withErrors(['email' => 'Sesi login Google tidak valid atau sudah kedaluwarsa. Silakan coba lagi.']);
        } catch (ClientException $e) {
            return redirect()->route('login')->withErrors(['email' => 'Gagal menghubungi server Google. Silakan coba lagi nanti.']);
        } catch (SsoException $e) {
            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // Log unexpected errors but don't expose stack trace
            logger()->error('Google OAuth callback error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'class' => get_class($e),
            ]);

            return redirect()->route('login')->withErrors(['email' => 'Terjadi kesalahan tidak terduga. Silakan coba lagi atau hubungi dukungan.']);
        }

        AuthFacade::login($user, true);

        return $this->redirectToIntended($request);
    }

    // ─── Shared redirect logic ─────────────────────────────────────

    private function redirectToIntended(Request $request)
    {
        // Kembali ke halaman checkout yang tersimpan sebelum login, bila ada dan same-host.
        $intendedUrl = $request->session()->get('_intended_url');
        if ($intendedUrl) {
            $host = parse_url($intendedUrl, PHP_URL_HOST);
            if (! $host || $host === $request->getHost()) {
                return redirect($intendedUrl);
            }
        }

        return redirect('/dashboard');
    }
}
