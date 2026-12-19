<?php

declare(strict_types=1);

namespace App\Support;

use App\Authorization\ProviderAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The one centre this deployment serves.
 *
 * The product is a single clinic's system, so the centre is configuration rather than
 * something a person chooses: the dashboard opens on it, and the web surface carries no
 * platform layer - no clinic list, no activation screen, no provider picker. When the
 * setting is empty (a development database with no seed), the workspace falls back to
 * the list it always had, and nothing else in the application changes.
 */
final class CurrentClinic
{
    /** The configured centre, or null when this deployment names none. */
    public static function providerId(): ?string
    {
        $configured = config('clinic.provider_id');

        if (! is_string($configured) || ! Str::isUuid($configured)) {
            return null;
        }

        // A configured centre that this database does not hold is a deployment mistake,
        // not a reason to show a picker: the screens behind it refuse on their own.
        return DB::table('providers')->where('id', $configured)->exists() ? $configured : null;
    }

    /** What this person's dashboard is, inside the configured centre. */
    public static function homeFor(string $userId, string $providerId): string
    {
        $access = new ProviderAccess($userId);

        if (! $access->isMember($providerId)) {
            // A patient, and anyone else, starts on their own visits: this deployment
            // has no clinic for them to choose.
            return route('patient.appointments');
        }

        if ($access->hasRole($providerId, 'provider_supervisor')) {
            return route('admin', ['provider' => $providerId]);
        }

        if ($access->hasCapabilityOnAnyBranch($providerId, 'operations')) {
            $branch = DB::table('branches')
                ->where('provider_id', $providerId)
                ->where('status', 'active')
                ->orderBy('code')
                ->value('id');

            return route('desk', ['provider' => $providerId, 'branch' => $branch]);
        }

        $isDoctor = DB::table('doctor_profiles')->where('user_id', $userId)->exists();

        return $isDoctor
            ? route('doctor.panel', ['provider' => $providerId])
            : route('desk', ['provider' => $providerId]);
    }
}
