<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * One line at each administrative write, so the audit entry sits next to the change it
 * describes rather than in a listener that has to guess what happened.
 */
trait RecordsAudit
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    protected function audit(
        Request $request,
        string $providerId,
        string $action,
        string $entityType,
        ?string $entityId = null,
        array $before = [],
        array $after = [],
        ?string $branchId = null,
        ?string $actorRole = null,
    ): void {
        $user = $request->user();

        app(AuditLog::class)->record(
            $providerId,
            $user instanceof User ? (string) $user->id : null,
            $actorRole,
            $action,
            $entityType,
            $entityId,
            $before,
            $after,
            $branchId,
            $request->ip(),
        );
    }
}
