<?php

namespace App\Services\Security;

use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\LoginLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class SecurityLogger
{
    public function logLogin(
        string $emailAttempted,
        string $eventType,
        ?int $userId = null,
        ?string $failureReason = null,
        ?Request $request = null,
    ): void {
        $req = $request ?? request();

        LoginLog::query()->create([
            'user_id' => $userId,
            'email_attempted' => Str::limit($emailAttempted, 255, ''),
            'event_type' => Str::limit($eventType, 30, ''),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent() ? Str::limit($req->userAgent(), 255, '') : null,
            'failure_reason' => $failureReason ? Str::limit($failureReason, 120, '') : null,
            'created_at' => now(),
        ]);
    }

    public function logAccess(
        int $userId,
        string $resourceType,
        int $resourceId,
        string $action,
        ?int $companyId = null,
        ?Request $request = null,
    ): void {
        $req = $request ?? request();

        AccessLog::query()->create([
            'company_id' => $companyId,
            'user_id' => $userId,
            'resource_type' => Str::limit($resourceType, 50, ''),
            'resource_id' => $resourceId,
            'action' => Str::limit($action, 30, ''),
            'ip_address' => $req?->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function logAudit(
        ?int $actorUserId,
        string $action,
        string $entityTable,
        int $entityId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $companyId = null,
        ?Request $request = null,
    ): void {
        $req = $request ?? request();

        AuditLog::query()->create([
            'company_id' => $companyId,
            'actor_user_id' => $actorUserId,
            'action' => Str::limit($action, 30, ''),
            'entity_table' => Str::limit($entityTable, 64, ''),
            'entity_id' => $entityId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent() ? Str::limit($req->userAgent(), 255, '') : null,
            'created_at' => now(),
        ]);
    }
}
