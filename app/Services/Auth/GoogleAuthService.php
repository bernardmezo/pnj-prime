<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Sso\SsoException;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;

class GoogleAuthService
{
    public function __construct() {}

    /**
     * Get the Socialite redirect URL for Google OAuth.
     */
    public function getRedirectUrl(): string
    {
        return Socialite::driver('google')->redirect()->getTargetUrl();
    }

    /**
     * Handle the Google OAuth callback and return authenticated user.
     *
     * @throws InvalidStateException
     * @throws ClientException
     */
    public function handleCallback(): User
    {
        /** @var GoogleUser $googleUser */
        $googleUser = Socialite::driver('google')->stateless()->user();

        $googleId = $googleUser->getId();
        $email = Str::lower(trim((string) $googleUser->getEmail()));
        $name = trim((string) $googleUser->getName()) ?: 'Pengguna Google';
        $avatarUrl = $googleUser->getAvatar();
        // Check both raw user array (real Google response) and attributes (fake/mock)
        $emailVerified = (bool) ($googleUser->user['email_verified'] ?? $googleUser->email_verified ?? false);

        // Debug logging for tests
        if (app()->environment('testing')) {
            logger()->debug('GoogleAuthService emailVerified check', [
                'user_array_email_verified' => $googleUser->user['email_verified'] ?? 'not set',
                'email_verified_attr' => $googleUser->email_verified ?? 'not set',
                'emailVerified_result' => $emailVerified,
            ]);
        }

        if ($email === '') {
            throw new SsoException('Google tidak mengembalikan alamat email.');
        }

        // 1. Cari berdasarkan google_id terlebih dahulu
        $existingByGoogleId = User::where('google_id', $googleId)->first();

        if ($existingByGoogleId) {
            $this->guardStaffOrInactive($existingByGoogleId);
            $this->updateGoogleProfile($existingByGoogleId, $avatarUrl, $emailVerified);

            return $existingByGoogleId;
        }

        // 2. Cari berdasarkan email (lowercase)
        $existingByEmail = User::where('email', $email)->first();

        if ($existingByEmail) {
            $this->guardStaffOrInactive($existingByEmail);

            // 3. Account Linking: akun customer sudah ada, tautkan google_id
            if ($existingByEmail->role === 'customer') {
                $this->linkGoogleAccount($existingByEmail, $googleId, $avatarUrl, $emailVerified);

                return $existingByEmail;
            }

            // Jika bukan customer (staf), sudah di-handle guardStaffOrInactive
        }

        // 4. Auto-register: buat user customer baru via Google
        return $this->createGoogleCustomer($googleId, $email, $name, $avatarUrl, $emailVerified);
    }

    /**
     * Guard: tolak login jika akun staf atau non-aktif.
     */
    private function guardStaffOrInactive(User $user): void
    {
        if ($user->role !== 'customer') {
            throw new SsoException('Akun staf tidak dapat masuk melalui Google OAuth. Silakan gunakan login standar.');
        }

        if (! $user->is_active) {
            throw new SsoException('Akun Anda dinonaktifkan. Hubungi administrator.');
        }
    }

    /**
     * Update Google profile fields for existing Google-linked account.
     */
    private function updateGoogleProfile(User $user, ?string $avatarUrl, bool $emailVerified): void
    {
        $updates = [];

        if ($avatarUrl && $user->avatar_url !== $avatarUrl) {
            $updates['avatar_url'] = $avatarUrl;
        }

        if ($emailVerified) {
            $updates['email_verified_at'] = Carbon::now();
        }

        if (! empty($updates)) {
            $user->forceFill($updates)->save();
        }
    }

    /**
     * Link Google account to existing customer account.
     */
    private function linkGoogleAccount(User $user, string $googleId, ?string $avatarUrl, bool $emailVerified): void
    {
        $updates = [
            'google_id' => $googleId,
            'google_connected_at' => Carbon::now(),
            'email_verified_at' => $emailVerified ? Carbon::now() : null,
        ];

        if ($avatarUrl) {
            $updates['avatar_url'] = $avatarUrl;
        }

        $user->forceFill($updates)->save();
    }

    /**
     * Create new customer account from Google OAuth.
     */
    private function createGoogleCustomer(string $googleId, string $email, string $name, ?string $avatarUrl, bool $emailVerified): User
    {
        $now = Carbon::now();

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Str::random(40), // random strong password, user never uses it for Google login
            'role' => 'customer',
            'is_active' => true,
            'account_status' => 'active',
            'account_origin' => 'google',
            'user_type' => 'Masyarakat umum',
            'google_id' => $googleId,
            'avatar_url' => $avatarUrl,
            'google_connected_at' => $now,
            'email_verified_at' => $emailVerified ? $now : null,
        ]);

        if (app()->environment('testing')) {
            logger()->debug('GoogleAuthService createGoogleCustomer', [
                'emailVerified' => $emailVerified,
                'email_verified_at_set' => $user->email_verified_at,
            ]);
        }

        return $user;
    }
}
