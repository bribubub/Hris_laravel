<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = Str::lower(trim($credentials['email']));
        $throttleKey = 'login:'.sha1($email.'|'.($request->ip() ?? 'unknown'));
        $maxAttempts = (int) config('hris.security.max_login_attempts', 5);
        $decaySeconds = (int) config('hris.security.login_decay_seconds', 300);

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            $this->securityLogger->logLogin(
                emailAttempted: $email,
                eventType: 'login_throttled',
                failureReason: "rate_limited_{$seconds}s",
                request: $request,
            );

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        $user = User::query()
            ->where('email', $email)
            ->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password_hash)) {
            RateLimiter::hit($throttleKey, $decaySeconds);

            $this->securityLogger->logLogin(
                emailAttempted: $email,
                eventType: 'login_failed',
                userId: $user?->id,
                failureReason: $user === null ? 'user_not_found' : 'invalid_password',
                request: $request,
            );

            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi tidak valid.',
            ]);
        }

        if (! $user->isActive()) {
            RateLimiter::hit($throttleKey, $decaySeconds);

            $this->securityLogger->logLogin(
                emailAttempted: $email,
                eventType: 'account_blocked',
                userId: $user->id,
                failureReason: 'status_'.$user->status,
                request: $request,
            );

            throw ValidationException::withMessages([
                'email' => 'Akun Anda tidak aktif. Silakan hubungi HR Administrator.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        // Transparently upgrade password hash to Argon2id if stored with older parameters
        if (Hash::needsRehash($user->password_hash)) {
            $user->password_hash = Hash::make($credentials['password']);
        }

        $user->last_login_at = now();
        $user->save();

        Auth::login($user);
        $request->session()->regenerate();

        $this->securityLogger->logLogin(
            emailAttempted: $email,
            eventType: 'login_success',
            userId: $user->id,
            request: $request,
        );

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            $this->securityLogger->logLogin(
                emailAttempted: $user->email,
                eventType: 'logout',
                userId: $user->id,
                request: $request,
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
