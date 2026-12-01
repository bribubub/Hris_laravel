<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LoginLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Security\PiiCipher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly PiiCipher $piiCipher,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canViewAudit = $user->hasPermission('audit.view');

        $companies = Company::query()
            ->withCount('branches')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Company $company) => [
                'public_id' => $company->public_id,
                'code' => $company->code,
                'name' => $company->name,
                'legal_name' => $company->legal_name,
                'npwp_masked' => $this->piiCipher->mask($company->npwp_last4),
                'default_jkk_risk_level' => $company->default_jkk_risk_level,
                'default_tax_method' => $company->default_tax_method,
                'branches_count' => $company->branches_count,
            ]);

        $recentLoginsQuery = LoginLog::query()
            ->orderByDesc('created_at')
            ->limit(8);

        if (! $canViewAudit) {
            $recentLoginsQuery->where('user_id', $user->id);
        }

        $recentLogins = $recentLoginsQuery->get()->map(fn (LoginLog $log) => [
            'id' => $log->id,
            'email_attempted' => $log->email_attempted,
            'event_type' => $log->event_type,
            'ip_address' => $log->ip_address,
            'failure_reason' => $log->failure_reason,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Dashboard', [
            'stats' => [
                'companies' => Company::query()->where('is_active', true)->count(),
                'branches' => Branch::query()->where('is_active', true)->count(),
                'employees' => Employee::query()->count(),
                'activeUsers' => User::query()->where('status', 'active')->count(),
                'roles' => Role::query()->where('is_active', true)->count(),
                'permissions' => Permission::query()->count(),
                'bpjsRates' => DB::table('bpjs_rates')->count(),
                'ptkpValues' => DB::table('ptkp_values')->count(),
            ],
            'companies' => $companies,
            'recentLogins' => $recentLogins,
            'securityStatus' => [
                'hashDriver' => config('hashing.driver'),
                'sessionEncrypted' => (bool) config('session.encrypt'),
                'httpOnlyCookies' => (bool) config('session.http_only'),
                'piiCipher' => 'AES-256-GCM + HMAC-SHA256',
                'database' => DB::connection()->getDatabaseName(),
            ],
        ]);
    }
}
