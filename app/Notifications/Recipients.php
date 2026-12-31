<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Support\Facades\DB;

/**
 * Who hears about an event, resolved from the database at the moment it happens.
 *
 * The patient on the appointment hears about their own visit. The front desk — the
 * provider's supervisors and the members holding the `staff` capability — hears
 * about what the patient did, because someone has to see a new booking or a
 * cancellation land.
 */
final class Recipients
{
    public static function patientUser(string $patientId): ?string
    {
        $userId = DB::table('patients')->where('id', $patientId)->value('user_id');

        return $userId === null ? null : (string) $userId;
    }

    /**
     * @return array<int, string>
     */
    public static function desk(string $providerId): array
    {
        $now = now();

        $supervisors = DB::table('provider_role_assignments as r')
            ->join('provider_memberships as m', function ($join): void {
                $join->on('m.id', '=', 'r.membership_id')->on('m.provider_id', '=', 'r.provider_id');
            })
            ->where('r.provider_id', $providerId)
            ->where('r.role', 'provider_supervisor')
            ->where('r.status', 'active')
            ->whereNull('r.revoked_at')
            ->where('m.status', 'active')
            ->where(function ($query) use ($now): void {
                $query->whereNull('r.starts_at')->orWhere('r.starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('r.ends_at')->orWhere('r.ends_at', '>', $now);
            })
            ->pluck('m.user_id')
            ->all();

        $delegates = DB::table('provider_capability_assignments as c')
            ->join('provider_memberships as m', function ($join): void {
                $join->on('m.id', '=', 'c.membership_id')->on('m.provider_id', '=', 'c.provider_id');
            })
            ->where('c.provider_id', $providerId)
            ->where('c.capability', 'staff')
            ->where('c.status', 'active')
            ->whereNull('c.revoked_at')
            ->where('m.status', 'active')
            // The grant's own window decides, exactly as it does for the supervisor: a
            // delegate whose window has not opened yet is not a recipient, and one
            // whose window closed has stopped being one.
            ->where(function ($query) use ($now): void {
                $query->whereNull('c.starts_at')->orWhere('c.starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('c.ends_at')->orWhere('c.ends_at', '>', $now);
            })
            ->pluck('m.user_id')
            ->all();

        return array_values(array_unique(array_map(
            static fn ($id): string => (string) $id,
            array_merge($supervisors, $delegates)
        )));
    }

    /**
     * The people one visit concerns: its own doctor, and the employee holding its call.
     *
     * Not the desk, and not the centre's owner. A person is told about the visits they
     * answer for - the one whose diary moved, the one whose call this is - because a
     * notification is about work somebody has to do, not about the centre's activity.
     *
     * @return array<int, string>
     */
    public static function visit(string $providerId, string $appointmentId): array
    {
        $row = DB::table('appointments as a')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->where('a.provider_id', $providerId)
            ->where('a.id', $appointmentId)
            ->first(['d.user_id as doctor_user_id', 'a.confirmation_owner_user_id']);

        return array_values(array_unique(array_filter(
            [
                $row->doctor_user_id ?? null,
                $row->confirmation_owner_user_id ?? null,
            ],
            static fn ($id): bool => is_string($id) && $id !== '',
        )));
    }
}
