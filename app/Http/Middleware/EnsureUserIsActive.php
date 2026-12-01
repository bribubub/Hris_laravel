<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Instantly invalidates sessions of deactivated or soft-deleted users
 * (e.g., immediately upon employee termination or admin suspension).
 */
class EnsureUserIsActive
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            $this->securityLogger->logLogin(
                emailAttempted: $user->email,
                eventType: 'session_revoked',
                userId: $user->id,
                failureReason: 'status_'.$user->status,
                request: $request,
            );

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('error', 'Akun Anda tidak aktif. Hubungi HR Administrator.');
        }

        return $next($request);
    }
}
