<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Security\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordChangeController extends Controller
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('Auth/ChangePassword', [
            'isForced' => (bool) $request->user()?->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'confirmed',
                'different:current_password',
                Password::min(10)->mixedCase()->numbers()->symbols(),
            ],
        ], [
            'password.different' => 'Kata sandi baru tidak boleh sama dengan kata sandi saat ini.',
        ]);

        if (! Hash::check($validated['current_password'], $user->password_hash)) {
            throw ValidationException::withMessages([
                'current_password' => 'Kata sandi saat ini tidak sesuai.',
            ]);
        }

        $wasForced = (bool) $user->must_change_password;

        $user->password_hash = Hash::make($validated['password']);
        $user->must_change_password = false;
        $user->save();

        // Rotate session ID and refresh password hash in current session so VerifySessionPasswordHash
        // immediately invalidates all other active sessions on any driver (file or database).
        $request->session()->regenerate();
        $driver = Auth::getDefaultDriver();
        $request->session()->put([
            'password_hash_user_id_'.$driver => $user->getAuthIdentifier(),
            'password_hash_'.$driver => $user->password_hash,
        ]);

        // Also purge other database sessions immediately when using the database session driver
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $this->securityLogger->logLogin(
            emailAttempted: $user->email,
            eventType: 'password_changed',
            userId: $user->id,
            request: $request,
        );

        $this->securityLogger->logAudit(
            actorUserId: $user->id,
            action: 'password_changed',
            entityTable: 'users',
            entityId: $user->id,
            oldValues: ['must_change_password' => $wasForced],
            newValues: ['must_change_password' => false],
            request: $request,
        );

        return redirect()
            ->route('dashboard')
            ->with('success', 'Kata sandi berhasil diperbarui.');
    }
}
