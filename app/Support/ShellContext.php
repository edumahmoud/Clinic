<?php

declare(strict_types=1);

namespace App\Support;

use App\Membership\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * The names the shell shows: the clinic and the branch a screen belongs to.
 *
 * This is presentation only. It reads the same rows the screens already read and
 * decides nothing; every link the shell offers is authorised again by the route.
 */
final class ShellContext
{
    /**
     * @return array{clinic: ?string, branch: ?string}
     */
    public static function names(?string $providerId, ?string $branchId): array
    {
        $clinic = $providerId === null
            ? null
            : DB::table('providers')->where('id', $providerId)->value('display_name');

        $branch = $branchId === null
            ? null
            : DB::table('branches')->where('id', $branchId)->value('name');

        return [
            'clinic' => $clinic === null ? null : (string) $clinic,
            'branch' => $branch === null ? null : (string) $branch,
        ];
    }

    /** The person's role in this clinic, for the header. Null when they hold none. */
    public static function roleLabel(string $userId, ?string $providerId): ?string
    {
        if ($providerId === null) {
            return null;
        }

        foreach ((new Workspace)->forUser($userId) as $entry) {
            if ((string) $entry['provider_id'] !== $providerId) {
                continue;
            }

            $role = $entry['roles'][0] ?? null;

            return $role === null ? null : __('app.roles.'.$role);
        }

        return null;
    }
}
