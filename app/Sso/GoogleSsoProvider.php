<?php

namespace App\Sso;

use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;

/**
 * Google OAuth 2.0 provider implementation for PNJ SSO.
 *
 * Maps the Google callback to a normalized identity array:
 *   - name: from Google profile
 *   - email: from Google email (primary)
 *   - external_id: Google's sub identifier
 *   - nim_nip: null (not applicable for Google)
 */
class GoogleSsoProvider implements SsoProvider
{
    public function redirectUrl(string $state): string
    {
        return Socialite::driver('google')
            ->stateless()
            ->with(['state' => $state])
            ->redirectUrl();
    }

    public function resolveIdentity(Request $request): array
    {
        $user = Socialite::driver('google')->stateless()->user();

        return [
            'name' => $user->getName(),
            'email' => $user->getEmail(),
            'external_id' => $user->getId(),
            'nim_nip' => null,
        ];
    }
}
