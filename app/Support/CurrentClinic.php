<?php

declare(strict_types=1);

namespace App\Support;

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

    /**
     * Where a person starts, as a URL the API can hand a client.
     *
     * The clinic screens are the Next app's now, so the only start this deployment owns
     * is the patient pointer: a clinic member's own dashboard is the client's business.
     */
    public static function homeFor(string $userId, string $providerId): string
    {
        return route('patient.app');
    }
}
