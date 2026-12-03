<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses fitur ini.');
        }

        $allowed = collect(explode('|', $permission))
            ->map(fn (string $code) => trim($code))
            ->filter()
            ->contains(fn (string $code) => $user->hasPermission($code));

        if (! $allowed) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses fitur ini.');
        }

        return $next($request);
    }
}
