<?php

namespace App\Http\Middleware;

use App\Models\Notification;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Only expose safe, non-PII user attributes to the client.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'appName' => config('app.name', 'HRIS Enterprise'),
            'auth' => [
                'user' => $user ? [
                    'public_id' => $user->public_id,
                    'email' => $user->email,
                    'status' => $user->status,
                    'must_change_password' => $user->must_change_password,
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                    'employee_name' => $user->employee?->full_name,
                    'roles' => $user->roleCodes(),
                    'permissions' => $user->permissionCodes(),
                    'unread_notifications' => Notification::query()
                        ->where('user_id', $user->id)
                        ->whereNull('read_at')
                        ->count(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
        ];
    }
}
