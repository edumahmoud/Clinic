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

    /**
     * What this centre is called.
     *
     * The centre's own row is the authority: the platform settings write it, and every
     * screen that names the centre reads it here. A deployment that publishes a name
     * outside the door may configure one, and a centre with neither says "the centre"
     * rather than a name the code invented.
     */
    public static function displayName(): string
    {
        $id = self::providerId() ?? DB::table('providers')->orderBy('created_at')->value('id');
        $name = is_string($id) ? DB::table('providers')->where('id', $id)->value('display_name') : null;

        if (is_string($name) && trim($name) !== '') {
            return trim($name);
        }

        $configured = config('clinic.name');

        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        return (string) __('app.centre.unnamed');
    }

    /** What this person's dashboard is, inside the configured centre. */
    public static function homeFor(string $userId, string $providerId): string
    {
        $access = new ProviderAccess($userId);

        if (! $access->isMember($providerId)) {
            // A patient, and anyone else, starts on their own visits: this deployment
            // has no clinic for them to choose.
            return route('patient.app');
        }

        if ($access->hasRole($providerId, 'provider_supervisor')) {
            return route('team');
        }

        if ($access->hasCapabilityOnAnyBranch($providerId, 'operations')) {
            $branch = DB::table('branches')
                ->where('provider_id', $providerId)
                ->where('status', 'active')
                ->orderBy('code')
                ->value('id');

            return route('desk', ['provider' => ProviderSlug::of($providerId), 'branch' => $branch]);
        }

        $isDoctor = DB::table('doctor_profiles')->where('user_id', $userId)->exists();

        return $isDoctor
            ? route('doctor.panel', ['provider' => $providerId])
            : route('desk', ['provider' => ProviderSlug::of($providerId)]);
    }
}
