<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The team, and who of it is on the system right now.
 *
 * There is no shift roster and no clock-in, so a person's state is read from the three
 * things the system does hold: the week they are published to work (doctor_schedule_rules
 * on a published schedule), the days they said they are away (schedule_exceptions of type
 * leave, closure or holiday), and whether they are signed in (the session row Laravel
 * already writes, whose last_activity moves on every request).
 *
 * A doctor inside their hours who is signed in is active, inside their hours and away is
 * an apology, inside their hours and neither is absent, and outside their hours is off
 * duty. A booking employee has no published week, so they are active while signed in and
 * unavailable when not. Nothing here decides who may look.
 */
final class StaffPresence
{
    /** The roles that work the clinic's day. */
    private const TEAM_ROLES = ['doctor', 'booking_employee'];

    /** How long a session stamp still counts as being on the system. */
    private const WINDOW_MINUTES = 15;

    /**
     * Everyone on the team with the state they are in now.
     *
     * @return list<array{id: string, name: string, role: string, job_title: ?string, specialty: ?string, status: string, badge: string, last_seen: ?string}>
     */
    public static function available(
        string $providerId,
        string $timezone = 'Africa/Cairo',
        int $minutes = self::WINDOW_MINUTES,
    ): array {
        $now = CarbonImmutable::now($timezone);
        $weekday = (int) $now->dayOfWeek;
        $clock = $now->format('H:i:s');
        $since = CarbonImmutable::now()->subMinutes($minutes)->getTimestamp();

        $people = self::team($providerId);

        if ($people === []) {
            return [];
        }

        $userIds = array_values(array_unique(array_map(static fn (array $p): string => $p['id'], $people)));
        $profiles = array_values(array_filter(array_map(static fn (array $p): ?string => $p['profile'], $people)));

        $signedIn = self::signedIn($userIds, $since);
        $windows = $profiles === [] ? [] : self::windows($providerId, $profiles, $weekday);
        $away = $profiles === [] ? [] : self::away($providerId, $profiles, $now);

        $rows = [];

        foreach ($people as $person) {
            $present = $signedIn[$person['id']] ?? null;
            $profile = $person['profile'];
            $workingNow = $profile !== null && self::insideHours($windows[$profile] ?? [], $clock);
            $awayToday = $profile !== null && isset($away[$profile]);

            if ($person['role'] === 'doctor') {
                [$status, $badge] = $awayToday
                    ? ['apology', 'badge-warn']
                    : ($workingNow
                        ? ($present === null ? ['absent', 'badge-danger'] : ['active', 'badge-ok'])
                        : ['off_duty', 'badge-neutral']);
            } else {
                [$status, $badge] = $present === null ? ['unavailable', 'badge-neutral'] : ['active', 'badge-ok'];
            }

            $rows[] = [
                'id' => $person['id'],
                'name' => $person['name'],
                'role' => $person['role'],
                'job_title' => $person['job_title'],
                'specialty' => $person['specialty'],
                'status' => $status,
                'badge' => $badge,
                'last_seen' => $present === null
                    ? null
                    : Display::time(CarbonImmutable::createFromTimestamp($present)->toDateTimeString(), $timezone),
                'sort' => (int) array_search($status, ['active', 'apology', 'absent', 'off_duty', 'unavailable'], true),
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['sort'] !== $b['sort']) {
                return (int) $a['sort'] <=> (int) $b['sort'];
            }

            return (string) $a['name'] <=> (string) $b['name'];
        });

        return array_map(static function (array $row): array {
            unset($row['sort']);

            return $row;
        }, $rows);
    }

    /**
     * The clinic's own team: the doctors and the people who book for it.
     *
     * @return list<array{id: string, name: string, role: string, profile: ?string, job_title: ?string, specialty: ?string}>
     */
    private static function team(string $providerId): array
    {
        $rows = DB::table('provider_memberships as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('provider_role_assignments as r', function ($join) use ($providerId): void {
                $join->on('r.membership_id', '=', 'm.id')
                    ->where('r.provider_id', '=', $providerId)
                    ->whereIn('r.role', self::TEAM_ROLES)
                    ->where('r.status', '=', 'active');
            })
            ->leftJoin('doctor_profiles as d', 'd.user_id', '=', 'm.user_id')
            ->leftJoin('doctor_affiliations as a', function ($join) use ($providerId): void {
                $join->on('a.doctor_profile_id', '=', 'd.id')
                    ->where('a.provider_id', '=', $providerId);
            })
            ->leftJoin('specialties as sp', 'sp.id', '=', 'a.specialty_id')
            ->where('m.provider_id', '=', $providerId)
            ->where('m.status', '=', 'active')
            // A suspended account is not on the team, whatever its membership still says:
            // the desk must never offer a name nobody can reach.
            ->where('u.account_status', '=', 'active')
            ->groupBy('m.user_id', 'u.name', 'r.role', 'd.id', 'sp.name', 'm.job_title')
            ->orderBy('u.name')
            ->get([
                'm.user_id as user_id',
                'u.name as name',
                'r.role as role',
                'd.id as profile_id',
                'sp.name as specialty',
                'm.job_title as job_title',
            ]);

        $team = [];
        $seen = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $userId = (string) $data['user_id'];

            // One person, one line. Somebody who both consults and books is a doctor
            // here: that is the state the desk needs, and the role it sorts by.
            if (isset($seen[$userId]) && $data['role'] !== 'doctor') {
                continue;
            }

            $seen[$userId] = true;

            $team = array_values(array_filter($team, static fn (array $person): bool => $person['id'] !== $userId));

            $team[] = [
                'id' => (string) $data['user_id'],
                'name' => (string) $data['name'],
                'role' => (string) $data['role'],
                'profile' => $data['profile_id'] === null ? null : (string) $data['profile_id'],
                'job_title' => $data['job_title'] === null ? null : (string) $data['job_title'],
                'specialty' => $data['specialty'] === null ? null : (string) $data['specialty'],
            ];
        }

        return $team;
    }

    /**
     * When each of these people last touched the system, inside the window.
     *
     * @param  list<string>  $userIds
     * @return array<string, int>
     */
    private static function signedIn(array $userIds, int $since): array
    {
        $rows = DB::table('sessions')
            ->whereIn('user_id', $userIds)
            ->where('last_activity', '>=', $since)
            ->groupBy('user_id')
            ->get(['user_id', DB::raw('max(last_activity) as last_activity')]);

        $stamps = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $stamps[(string) $data['user_id']] = (int) $data['last_activity'];
        }

        return $stamps;
    }

    /**
     * The published hours of each doctor on this weekday.
     *
     * @param  list<string>  $profiles
     * @return array<string, list<array{start: string, end: string, break_start: ?string, break_end: ?string}>>
     */
    private static function windows(string $providerId, array $profiles, int $weekday): array
    {
        // The week names its doctor now, and only reaches an offering when it was published
        // through one, so both are read: a doctor's hours here are his in the branch he
        // works, whichever way the week was written.
        $rows = DB::table('doctor_schedules as s')
            ->leftJoin('doctor_service_branches as o', function ($join): void {
                $join->on('o.id', '=', 's.offering_id')
                    ->on('o.provider_id', '=', 's.provider_id');
            })
            ->join('doctor_schedule_rules as r', 'r.schedule_id', '=', 's.id')
            ->where('s.provider_id', '=', $providerId)
            ->where('s.status', '=', 'published')
            ->where('r.weekday', '=', $weekday)
            ->where(function ($doctor) use ($profiles): void {
                $doctor->whereIn('s.doctor_profile_id', $profiles)
                    ->orWhereIn('o.doctor_profile_id', $profiles);
            })
            ->get([
                DB::raw('coalesce(s.doctor_profile_id, o.doctor_profile_id) as profile_id'),
                'r.local_start as local_start',
                'r.local_end as local_end',
                'r.break_start as break_start',
                'r.break_end as break_end',
            ]);

        $windows = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;

            $windows[(string) $data['profile_id']][] = [
                'start' => (string) $data['local_start'],
                'end' => (string) $data['local_end'],
                'break_start' => $data['break_start'] === null ? null : (string) $data['break_start'],
                'break_end' => $data['break_end'] === null ? null : (string) $data['break_end'],
            ];
        }

        return $windows;
    }

    /**
     * Who is away right now.
     *
     * @param  list<string>  $profiles
     * @return array<string, true>
     */
    private static function away(string $providerId, array $profiles, CarbonImmutable $now): array
    {
        $rows = DB::table('schedule_exceptions as e')
            ->join('doctor_schedules as s', 's.id', '=', 'e.schedule_id')
            ->join('doctor_service_branches as o', function ($join): void {
                $join->on('o.id', '=', 's.offering_id')->on('o.provider_id', '=', 's.provider_id');
            })
            ->where('e.provider_id', '=', $providerId)
            ->whereIn('o.doctor_profile_id', $profiles)
            ->whereIn('e.exception_type', ['leave', 'closure', 'holiday'])
            ->where('e.approval_state', '=', 'approved')
            // The apology that counts is the one in force now: a leave that starts at
            // two turns the card at two, not at midnight.
            ->where('e.starts_at', '<=', $now->utc()->toDateTimeString())
            ->where('e.ends_at', '>', $now->utc()->toDateTimeString())
            ->distinct()
            ->get(['o.doctor_profile_id as profile_id']);

        $away = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $away[(string) $data['profile_id']] = true;
        }

        return $away;
    }

    /**
     * Is the clock inside one of these windows, and outside the break each one carries?
     *
     * @param  list<array{start: string, end: string, break_start: ?string, break_end: ?string}>  $windows
     */
    private static function insideHours(array $windows, string $clock): bool
    {
        foreach ($windows as $window) {
            if ($clock < $window['start'] || $clock > $window['end']) {
                continue;
            }

            $onBreak = $window['break_start'] !== null
                && $window['break_end'] !== null
                && $clock > $window['break_start']
                && $clock < $window['break_end'];

            if (! $onBreak) {
                return true;
            }
        }

        return false;
    }
}
