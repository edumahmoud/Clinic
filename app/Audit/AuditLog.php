<?php

declare(strict_types=1);

namespace App\Audit;

use App\Authorization\ProviderAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The one writer of `provider_audit_log`.
 *
 * Callers pass the action in `entity.verb` form (`branch.updated`), the entity it touched,
 * and the fields that changed before and after. Nothing clinical and no free text from a
 * patient goes in here: the log answers who did what, not what was in the record.
 */
final class AuditLog
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        string $providerId,
        ?string $actorUserId,
        ?string $actorRole,
        string $action,
        string $entityType,
        ?string $entityId = null,
        array $before = [],
        array $after = [],
        ?string $branchId = null,
        ?string $ipAddress = null,
    ): string {
        $id = (string) Str::uuid();

        DB::table('provider_audit_log')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'actor_user_id' => $actorUserId,
            'actor_role' => $actorRole ?? $this->roleOf($actorUserId, $providerId),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'branch_id' => $branchId,
            'before_state' => $before === [] ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_state' => $after === [] ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip_address' => $ipAddress,
            'occurred_at' => now(),
        ]);

        return $id;
    }

    /**
     * The strongest role the actor holds in the provider, which is what the log records.
     *
     * An actor with no membership is `system`: the highest authority in the product is
     * the centre's own manager, so there is no role above a membership to name.
     */
    public function roleOf(?string $actorUserId, string $providerId): string
    {
        if ($actorUserId === null) {
            return 'system';
        }

        $access = new ProviderAccess($actorUserId);

        if ($access->hasRole($providerId, 'provider_supervisor')) {
            return 'provider_supervisor';
        }

        if ($access->hasRole($providerId, 'doctor')) {
            return 'doctor';
        }

        if ($access->isMember($providerId)) {
            return 'staff';
        }

        return 'system';
    }
}
