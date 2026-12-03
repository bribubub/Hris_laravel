<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invalidates any active session (across both file and database session drivers)
 * as soon as the authenticated user's password hash changes in the database.
 */
class VerifySessionPasswordHash
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->user()) {
            return $next($request);
        }

        $user = $request->user();
        $session = $request->session();
        $hashKey = 'password_hash_'.Auth::getDefaultDriver();
        $uidKey = 'password_hash_user_id_'.Auth::getDefaultDriver();

        $storedUserId = $session->get($uidKey);
        $storedHash = $session->get($hashKey);

        if ($storedUserId === $user->getAuthIdentifier() && is_string($storedHash)) {
            if (! hash_equals($storedHash, (string) $user->getAuthPassword())) {
                $this->securityLogger->logLogin(
                    emailAttempted: $user->email ?? 'unknown',
                    eventType: 'session_revoked',
                    userId: $user->id,
                    failureReason: 'password_changed_other_session',
                    request: $request,
                );

                Auth::logout();
                $session->invalidate();
                $session->regenerateToken();

                return redirect()
                    ->route('login')
                    ->with('error', 'Sesi Anda telah berakhir karena kata sandi akun diperbarui. Silakan masuk kembali.');
            }
        } else {
            $session->put([
                $uidKey => $user->getAuthIdentifier(),
                $hashKey => (string) $user->getAuthPassword(),
            ]);
        }

        return $next($request);
    }
}
