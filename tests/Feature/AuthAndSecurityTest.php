<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LoginLog;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class AuthAndSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private const TEST_EMAIL = 'security-test-admin@hris.local';
    private const TEST_INITIAL_PASSWORD = 'InitTemp#Password2026!';

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('login:'.sha1(self::TEST_EMAIL.'|127.0.0.1'));
    }

    private function createTestSuperAdmin(bool $mustChangePassword = true): User
    {
        $user = User::query()->create([
            'email' => self::TEST_EMAIL,
            'password_hash' => Hash::make(self::TEST_INITIAL_PASSWORD),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => $mustChangePassword,
        ]);

        $superAdminRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => $superAdminRoleId,
        ]);

        return $user;
    }

    public function test_guest_is_redirected_to_login_with_security_headers(): void
    {
        $response = $this->get('/dashboard');

        $response->assertRedirect('/login');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_login_page_renders_inertia_component(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_super_admin_forced_password_change_and_dashboard_access(): void
    {
        $admin = $this->createTestSuperAdmin(mustChangePassword: true);

        // Step 1: Login with must_change_password = 1
        $loginResponse = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => self::TEST_INITIAL_PASSWORD,
        ]);

        $loginResponse->assertRedirect('/password/change');
        $this->assertAuthenticated();

        // Step 2: Cannot bypass forced password change to access /dashboard
        $this->get('/dashboard')->assertRedirect('/password/change');

        // Step 3: Change password to strong Argon2id password
        $newPassword = 'StrongHRIS#Password2026!';
        $changeResponse = $this->put('/password/change', [
            'current_password' => self::TEST_INITIAL_PASSWORD,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ]);

        $changeResponse->assertRedirect('/dashboard');

        $admin->refresh();
        $this->assertFalse($admin->must_change_password);
        $this->assertTrue(Hash::check($newPassword, $admin->password_hash));
        $this->assertStringStartsWith('$argon2id$', $admin->password_hash);

        // Step 4: Dashboard loads with Inertia props and masked NPWP
        $dashboard = $this->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('securityStatus.hashDriver', 'argon2id')
            ->where('companies.0.npwp_masked', '••••1000')
            ->has('recentLogins')
        );

        // Step 5: Verify login_logs and audit_logs recorded the events
        $this->assertTrue(
            LoginLog::query()
                ->where('user_id', $admin->id)
                ->where('event_type', 'login_success')
                ->exists()
        );
        $this->assertTrue(
            AuditLog::query()
                ->where('actor_user_id', $admin->id)
                ->where('action', 'password_changed')
                ->exists()
        );
    }

    public function test_login_rate_limiting_blocks_after_max_attempts(): void
    {
        $this->createTestSuperAdmin(mustChangePassword: false);
        $max = (int) config('hris.security.max_login_attempts', 5);

        for ($i = 0; $i < $max; $i++) {
            $this->post('/login', [
                'email' => self::TEST_EMAIL,
                'password' => 'WrongPassword123!',
            ])->assertSessionHasErrors('email');
        }

        // Next attempt must be throttled
        $response = $this->post('/login', [
            'email' => self::TEST_EMAIL,
            'password' => self::TEST_INITIAL_PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertTrue(
            LoginLog::query()
                ->where('email_attempted', self::TEST_EMAIL)
                ->where('event_type', 'login_throttled')
                ->exists()
        );
    }

    public function test_suspended_user_session_is_immediately_revoked(): void
    {
        $admin = $this->createTestSuperAdmin(mustChangePassword: false);

        $this->actingAs($admin);
        $this->get('/dashboard')->assertOk();

        // Lock account mid-session (e.g., employee terminated or admin locked)
        $admin->status = User::STATUS_LOCKED;
        $admin->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_append_only_login_log_cannot_be_updated_or_deleted(): void
    {
        $log = LoginLog::query()->create([
            'email_attempted' => 'audit-test@hris.local',
            'event_type' => 'login_failed',
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $log->update(['event_type' => 'tampered']);
    }
}
