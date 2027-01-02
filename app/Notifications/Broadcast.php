<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A message the centre writes itself, to an audience it chooses.
 *
 * The audience is resolved to people at the moment of sending and never stored as a
 * rule, so a message sent to "the doctors" reaches the doctors who exist now. The count
 * is written with the message: the log has to be a fact, not a reconstruction.
 */
final class Broadcast
{
    public const AUDIENCES = ['all', 'patients', 'doctors', 'staff', 'appointments'];

    /**
     * Who would hear this message, without sending it.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, string>
     */
    public function audience(string $providerId, string $audience, array $filters = []): array
    {
        return array_values(array_unique(match ($audience) {
            'patients' => $this->patients($providerId, $filters),
            'doctors' => $this->membersWithRole($providerId, ['doctor']),
            'staff' => $this->membersWithRole($providerId, ['booking_employee', 'provider_supervisor']),
            'appointments' => $this->patients($providerId, $filters),
            'all' => array_merge(
                $this->membersWithRole($providerId, ['provider_supervisor', 'doctor', 'booking_employee', 'accountant']),
                $this->patients($providerId, $filters),
            ),
            default => [],
        }));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{broadcast_id: string, recipients: int}
     */
    public function send(
        string $providerId,
        ?string $actorUserId,
        string $title,
        string $body,
        string $audience,
        array $filters = [],
        ?int $expectedCount = null,
    ): array {
        if (! in_array($audience, self::AUDIENCES, true)) {
            throw new \InvalidArgumentException('Unknown audience: '.$audience);
        }

        // The centre's switch, the same one that hides its banners: with outreach off,
        // nothing of this kind goes out at all. The send is refused out loud rather than
        // quietly dropped, so the sender knows why nothing arrived.
        $outreach = DB::table('providers')->where('id', $providerId)->value('banners_enabled');

        if ($outreach !== null && (bool) $outreach === false) {
            abort(409, 'outreach_disabled');
        }

        $recipients = $this->audience($providerId, $audience, $filters);
        abort_if($expectedCount !== null && count($recipients) !== $expectedCount, 409, 'audience_changed');

        $id = (string) Str::uuid();

        DB::table('notification_broadcasts')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'actor_user_id' => $actorUserId,
            'title' => $title,
            'body' => $body,
            'audience' => $audience,
            'filters' => $filters === [] ? null : json_encode($filters, JSON_THROW_ON_ERROR),
            'recipient_count' => count($recipients),
            'created_at' => now(),
        ]);

        Outbox::record(
            'message.broadcast',
            'provider',
            $providerId,
            ['title' => $title, 'body' => $body, 'audience' => $audience, 'broadcast_id' => $id],
            $recipients,
            $providerId,
        );

        return ['broadcast_id' => $id, 'recipients' => count($recipients)];
    }

    /**
     * @param  array<int, string>  $roles
     * @return array<int, string>
     */
    private function membersWithRole(string $providerId, array $roles): array
    {
        $now = now();

        return DB::table('provider_role_assignments as r')
            ->join('provider_memberships as m', function ($join): void {
                $join->on('m.id', '=', 'r.membership_id')->on('m.provider_id', '=', 'r.provider_id');
            })
            ->where('r.provider_id', $providerId)
            ->whereIn('r.role', $roles)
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
            ->map(static fn ($id): string => (string) $id)
            ->all();
    }

    /**
     * The patients of this centre: everyone with a visit here, narrowed by the filters
     * the manager chose.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, string>
     */
    private function patients(string $providerId, array $filters): array
    {
        $query = DB::table('appointments as a')
            ->join('patients as p', 'p.id', '=', 'a.patient_id')
            ->where('a.provider_id', $providerId)
            ->whereNotNull('p.user_id');

        if (isset($filters['branch_id']) && is_string($filters['branch_id']) && $filters['branch_id'] !== '') {
            $query->where('a.branch_id', $filters['branch_id']);
        }

        if (isset($filters['doctor_profile_id']) && is_string($filters['doctor_profile_id']) && $filters['doctor_profile_id'] !== '') {
            $query->where('a.doctor_profile_id', $filters['doctor_profile_id']);
        }

        if (isset($filters['from']) && is_string($filters['from']) && $filters['from'] !== '') {
            $query->where('a.starts_at', '>=', $filters['from'].' 00:00:00');
        }

        if (isset($filters['to']) && is_string($filters['to']) && $filters['to'] !== '') {
            $query->where('a.starts_at', '<=', $filters['to'].' 23:59:59');
        }

        return $query->distinct()
            ->pluck('p.user_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();
    }
}
