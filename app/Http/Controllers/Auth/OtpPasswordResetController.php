<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use App\Rules\PasswordDifferentFromCurrent;
use App\Rules\StrongPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OtpPasswordResetController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => 'required|email|exists:users,email']);

        $request->session()->forget('password_reset_otp');
        $user = User::where('email', $request->email)->firstOrFail();
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        // Composite transports can silently fall back to the log mailer, exposing the code.
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        abort_if(in_array($transport, ['log', 'failover', 'roundrobin'], true), 503);

        DB::transaction(function () use ($user, $otp) {
            PasswordResetOtp::where('email', $user->email)->whereNull('used_at')->delete();
            PasswordResetOtp::create([
                'email' => $user->email,
                'otp' => hash_hmac('sha256', $otp, config('app.key')),
                'expires_at' => now()->addMinutes(10),
            ]);
        });

        Notification::sendNow($user, new PasswordResetOtpNotification($otp));

        return back()->with('status', 'otp-sent');
    }

    public function verify(Request $request): Response
    {
        return Inertia::render('Auth/VerifyOtp', [
            'email' => $request->email,
            'status' => session('status'),
        ]);
    }

    public function confirmOtp(Request $request): RedirectResponse
    {
        $request->session()->forget('password_reset_otp');
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|digits:6',
        ]);

        $record = PasswordResetOtp::where('email', $request->email)
            ->where('otp', hash_hmac('sha256', $request->otp, config('app.key')))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $record) {
            return back()->withErrors(['otp' => 'Kode OTP tidak valid atau sudah kadaluarsa.']);
        }

        $request->session()->regenerate();
        $request->session()->put('password_reset_otp', ['id' => $record->id, 'email' => $record->email]);

        return redirect()->route('password.reset.otp');
    }

    public function reset(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('password_reset_otp')) {
            return redirect()->route('password.request');
        }

        return Inertia::render('Auth/ResetPasswordOtp');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'confirmed', new StrongPassword]]);
        $grant = $request->session()->get('password_reset_otp');
        if (! is_array($grant) || ! isset($grant['id'], $grant['email'])) {
            return redirect()->route('password.request');
        }

        $updated = DB::transaction(function () use ($grant, $request) {
            $user = User::where('email', $grant['email'])->lockForUpdate()->firstOrFail();
            $request->validate([
                'password' => [new PasswordDifferentFromCurrent($user->password)],
            ]);

            $consumed = PasswordResetOtp::whereKey($grant['id'])->where('email', $grant['email'])
                ->whereNull('used_at')->where('expires_at', '>', now())->update(['used_at' => now()]);
            if ($consumed !== 1) {
                return false;
            }
            $user->update(['password' => Hash::make($request->password), 'remember_token' => Str::random(60)]);

            return true;
        });
        $request->session()->forget('password_reset_otp');
        if (! $updated) {
            return redirect()->route('password.request')->withErrors(['email' => 'Kode OTP tidak valid atau sudah kadaluarsa.']);
        }

        return redirect()->route('login')->with('status', 'Password berhasil diubah. Silakan masuk.');
    }
}
