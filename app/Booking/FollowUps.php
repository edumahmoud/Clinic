<?php

declare(strict_types=1);

namespace App\Booking;

use App\Authorization\ClinicalAccess;
use App\Medical\MedicalRefused;
use App\Scheduling\BranchTime;
use App\Scheduling\DoctorWeekScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The day a doctor asks a patient to come back, as the call centre's queue.
 *
 * The doctor decides the day; a person on the phone turns it into a visit. Those are two
 * acts by two people, so this is not a booking: nothing here holds a slot, a price or the
 * doctor's calendar, and the doctor needs no booking grant to ask.
 *
 * The state is the queue: منتظرة (the doctor asked, nobody has rung yet), اتكلمنا
 * (somebody spoke to the patient and the day may still move), اتحجزت (it became a real
 * appointment, named in booked_appointment_id), and ملغاة. Every step keeps who did it
 * and when, because the queue is worked by reception, the call centre and the manager
 * alike.
 */
final class FollowUps
{
    public const PENDING = 'pending';

    /**
     * Where a row sat after somebody rang the patient, before the desk booked it.
     *
     * The call centre works one queue, so this is no longer a stage of its own: a
     * follow-up enters the same list a booking does and leaves it as a visit. Rows
     * written before that change are still waiting to be booked, so they stay open.
     */
    public const CONTACTED = 'contacted';

    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    /** The rows the queue is worked from: everything not yet booked or dropped. */
    public const OPEN = [self::PENDING, self::CONTACTED];

    /** A visit that is over is a record: nobody adds a follow-up to it. */
    private const CLOSED = ['completed', 'no_show', 'cancelled_by_patient', 'cancelled_by_provider', 'rescheduled'];

    /**
     * The visit's doctor asks the patient to come back on a day.
     *
     * A second ask on the same visit replaces the first instead of stacking: the doctor
     * correcting his own day is one row in the queue, not two for the desk to choose
     * between. A day that moves after somebody rang the patient goes back to منتظرة,
     * because the call agreed a day that is no longer the day.
     *
     * @return array<string, mixed>
     */
    public function request(string $providerId, string $appointmentId, string $dueOn, ?string $note, string $actorId): array
    {
        return DB::transaction(function () use ($providerId, $appointmentId, $dueOn, $note, $actorId): array {
            $visit = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('id', $appointmentId)
                ->lockForUpdate()
                ->first(['id', 'patient_id', 'doctor_profile_id', 'status']);

            abort_if($visit === null, 404, 'appointment_not_found');

            /** @var array<string, mixed> $row */
            $row = (array) $visit;

            // The same rule as the note: the visit's own doctor, and only him. Asking for
            // a follow-up is part of the visit's clinical record, not a booking.
            if (! app(ClinicalAccess::class)->mayWrite($providerId, $appointmentId, $actorId)) {
                throw new MedicalRefused('not_the_appointment_doctor', 403);
            }

            if (in_array((string) $row['status'], self::CLOSED, true)) {
                throw new MedicalRefused('visit_closed', 403);
            }

            $existing = DB::table('follow_ups')
                ->where('provider_id', $providerId)
                ->where('appointment_id', $appointmentId)
                ->lockForUpdate()
                ->first(['id', 'state']);

            $now = now();

            if ($existing !== null) {
                /** @var array<string, mixed> $current */
                $current = (array) $existing;

                // Once it is booked, the day is a real appointment: changing it here
                // would leave the request and the booking telling two stories.
                if ((string) $current['state'] === self::BOOKED) {
                    throw new MedicalRefused('follow_up_already_booked', 409);
                }

                if ((string) $current['state'] === self::CANCELLED) {
                    throw new MedicalRefused('follow_up_cancelled', 409);
                }

                DB::table('follow_ups')->where('id', (string) $current['id'])->update([
                    'due_on' => $dueOn,
                    'note' => $note,
                    'state' => self::PENDING,
                    'contacted_at' => null,
                    'contacted_by_user_id' => null,
                    // The doctor moved the day: whoever held the row agreed a day that
                    // is no longer the day, so the row goes back to the pool.
                    'claimed_by_user_id' => null,
                    'claimed_at' => null,
                    'updated_at' => $now,
                ]);

                return $this->row($providerId, (string) $current['id']);
            }

            $id = (string) Str::uuid();

            DB::table('follow_ups')->insert([
                'id' => $id,
                'provider_id' => $providerId,
                'patient_id' => (string) $row['patient_id'],
                'appointment_id' => $appointmentId,
                'doctor_profile_id' => (string) $row['doctor_profile_id'],
                'requested_by_user_id' => $actorId,
                'due_on' => $dueOn,
                'note' => $note,
                'state' => self::PENDING,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $this->row($providerId, $id);
        });
    }

    /**
     * The follow-up this visit asked for, or null when it asked for none.
     *
     * Read by the visit's doctor and by the patient the visit belongs to - the same rule
     * the note is read by. The queue itself is the centre's, so a doctor cannot read it;
     * this is how the doctor's own screen shows the day he set.
     *
     * @return array<string, mixed>|null
     */
    public function forVisit(string $providerId, string $appointmentId, string $actorId): ?array
    {
        $visit = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->first(['id']);

        abort_if($visit === null, 404, 'appointment_not_found');

        if (! app(ClinicalAccess::class)->mayRead($providerId, $appointmentId, $actorId)) {
            throw new MedicalRefused('clinical_access_refused', 403);
        }

        $row = DB::table('follow_ups')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * The queue the call centre works through: soonest day first, with the patient, the
     * number to ring, the doctor who asked, and the visit it came from.
     *
     * @return array<int, array<string, mixed>>
     */
    public function queue(string $providerId, ?string $state = null, ?string $branchId = null, ?string $viewerId = null): array
    {
        $states = $state === null ? self::OPEN : [$state];

        $rows = DB::table('follow_ups as f')
            ->join('appointments as a', function ($join): void {
                $join->on('a.id', '=', 'f.appointment_id')->on('a.provider_id', '=', 'f.provider_id');
            })
            ->leftJoin('patients as p', 'p.id', '=', 'f.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'p.user_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'f.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'f.claimed_by_user_id')
            ->where('f.provider_id', $providerId)
            ->whereIn('f.state', $states)
            ->when($branchId !== null, static fn ($query) => $query->where('a.branch_id', $branchId))
            ->orderBy('f.due_on')
            ->orderBy('f.created_at')
            ->get([
                'f.id',
                'f.patient_id',
                'f.doctor_profile_id',
                'f.appointment_id',
                'f.due_on',
                'f.note',
                'f.state',
                'f.cancel_reason',
                'f.contacted_at',
                'f.claimed_by_user_id',
                'f.claimed_at',
                'f.booked_appointment_id',
                'f.booked_at',
                'f.created_at',
                'a.branch_id',
                'a.offering_id',
                'a.booking_reference',
                'a.starts_at as visit_starts_at',
                'a.status as visit_status',
                'p.display_name as patient_name',
                'p.phone as patient_phone',
                'pu.phone as account_phone',
                'du.name as doctor_name',
                'cu.name as claimed_by_name',
            ]);

        return $rows->map(static function (object $row) use ($viewerId): array {
            /** @var array<string, mixed> $out */
            $out = (array) $row;

            // The number the centre rings: the patient's own, and the account's when the
            // patient row carries none - a row with no number is a row nobody can work.
            $out['patient_phone'] = $out['patient_phone'] ?: $out['account_phone'];
            unset($out['account_phone']);

            // The row says whether this reader holds it, so the screen does not have to
            // guess who it is looking at.
            $out['claimed_by_me'] = $out['claimed_by_user_id'] !== null
                && $viewerId !== null
                && (string) $out['claimed_by_user_id'] === $viewerId;

            return $out;
        })->values()->all();
    }

    /**
     * The follow-ups this patient has at the centre, the newest day first.
     *
     * The record answers «who is coming back, and when», which the queue answers only for
     * the ones still open: a follow-up that became a visit is part of the patient's own
     * story, and the desk reads it next to the visit it became.
     *
     * @return list<array<string, mixed>>
     */
    public function forPatient(string $providerId, string $patientId, ?string $viewerId = null): array
    {
        $rows = DB::table('follow_ups as f')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'f.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'f.claimed_by_user_id')
            ->leftJoin('appointments as booked', function ($join): void {
                $join->on('booked.id', '=', 'f.booked_appointment_id')->on('booked.provider_id', '=', 'f.provider_id');
            })
            ->where('f.provider_id', $providerId)
            ->where('f.patient_id', $patientId)
            ->orderByDesc('f.due_on')
            ->orderByDesc('f.created_at')
            ->get([
                'f.id',
                'f.appointment_id',
                'f.doctor_profile_id',
                'f.due_on',
                'f.note',
                'f.state',
                'f.cancel_reason',
                'f.contacted_at',
                'f.claimed_by_user_id',
                'f.claimed_at',
                'f.booked_appointment_id',
                'f.booked_at',
                'f.created_at',
                'du.name as doctor_name',
                'cu.name as claimed_by_name',
                'booked.booking_reference as booked_reference',
                'booked.starts_at as booked_starts_at',
            ]);

        return $rows->map(static function (object $row) use ($viewerId): array {
            /** @var array<string, mixed> $out */
            $out = (array) $row;
            $out['claimed_by_me'] = $out['claimed_by_user_id'] !== null
                && $viewerId !== null
                && (string) $out['claimed_by_user_id'] === $viewerId;

            return $out;
        })->values()->all();
    }

    /**
     * The patient is not coming: the row leaves the queue without becoming a visit.
     *
     * The reason is the desk's own words about why, and it is what the row keeps after
     * it leaves the queue: «مش عايز» and «مسافر» look the same in the state alone.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $providerId, string $followUpId, string $reason, string $actorId): array
    {
        return DB::transaction(function () use ($providerId, $followUpId, $reason, $actorId): array {
            $row = $this->lock($providerId, $followUpId);

            if ((string) $row['state'] === self::CANCELLED) {
                return $row;
            }

            if ((string) $row['state'] === self::BOOKED) {
                throw new MedicalRefused('follow_up_already_booked', 409);
            }

            DB::table('follow_ups')->where('id', $followUpId)->update([
                'state' => self::CANCELLED,
                'cancel_reason' => mb_substr(trim($reason), 0, 500),
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $actorId,
                'updated_at' => now(),
            ]);

            return $this->row($providerId, $followUpId);
        });
    }

    /**
     * The follow-up became a visit: the appointment the queue produced is named here.
     *
     * The booking itself is the ordinary booking flow - this only records which visit
     * answered the request, and refuses one that belongs to another centre or another
     * patient.
     *
     * @return array<string, mixed>
     */
    public function book(string $providerId, string $followUpId, string $appointmentId, string $actorId): array
    {
        return DB::transaction(function () use ($providerId, $followUpId, $appointmentId, $actorId): array {
            $row = $this->lock($providerId, $followUpId);

            if ((string) $row['state'] === self::BOOKED) {
                // The same appointment again is the same fact; a different one is a
                // second booking this row cannot stand for.
                if ((string) $row['booked_appointment_id'] === $appointmentId) {
                    return $row;
                }

                throw new MedicalRefused('follow_up_already_booked', 409);
            }

            if ((string) $row['state'] === self::CANCELLED) {
                throw new MedicalRefused('follow_up_cancelled', 409);
            }

            $visit = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('id', $appointmentId)
                ->first(['id', 'patient_id', 'branch_id', 'doctor_profile_id', 'starts_at']);

            abort_if($visit === null, 404, 'appointment_not_found');

            if ((string) $visit->patient_id !== (string) $row['patient_id']) {
                throw new MedicalRefused('follow_up_other_patient', 422);
            }

            // The visit answers this follow-up only when it is the doctor the follow-up
            // names, in the branch the examination was in. The row itself carries no
            // branch yet, so the examination is what says where the patient was seen.
            $origin = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('id', (string) $row['appointment_id'])
                ->first(['branch_id', 'doctor_profile_id']);

            if ($origin !== null) {
                if ((string) $visit->doctor_profile_id !== (string) $row['doctor_profile_id']
                    || (string) $origin->doctor_profile_id !== (string) $row['doctor_profile_id']) {
                    throw new MedicalRefused('follow_up_other_doctor', 422);
                }

                if ((string) $visit->branch_id !== (string) $origin->branch_id) {
                    throw new MedicalRefused('follow_up_other_branch', 422);
                }
            }

            // And the doctor has to be working that branch on that weekday: a booking on a
            // day he is somewhere else is a clash the desk has to see, not a time to take.
            $branchId = (string) $visit->branch_id;

            if ($branchId !== '') {
                $zone = BranchTime::timezone($providerId, $branchId);
                $day = CarbonImmutable::parse((string) $visit->starts_at, 'UTC')
                    ->setTimezone($zone !== '' ? $zone : 'Africa/Cairo');

                $week = DoctorWeekScope::published(
                    $providerId,
                    (string) $row['doctor_profile_id'],
                    null,
                    $branchId,
                );

                $works = $week !== null && DB::table('doctor_schedule_rules')
                    ->where('provider_id', $providerId)
                    ->where('schedule_id', (string) $week['id'])
                    ->where('weekday', $day->dayOfWeek)
                    ->exists();

                if (! $works) {
                    throw new MedicalRefused('follow_up_day_not_worked', 422);
                }
            }

            DB::table('follow_ups')->where('id', $followUpId)->update([
                'state' => self::BOOKED,
                'booked_appointment_id' => $appointmentId,
                'booked_at' => now(),
                'booked_by_user_id' => $actorId,
                'updated_at' => now(),
            ]);

            return $this->row($providerId, $followUpId);
        });
    }

    /**
     * The employee takes the row: from here it is his to ring, and nobody else's.
     *
     * The same rule the calls queue keeps for a booking: taking is explicit, taking a row
     * somebody else holds is refused rather than stolen, and taking your own again is the
     * same fact and changes nothing.
     *
     * @return array<string, mixed>
     */
    public function claim(string $providerId, string $followUpId, string $actorId): array
    {
        return DB::transaction(function () use ($providerId, $followUpId, $actorId): array {
            $row = $this->lock($providerId, $followUpId);

            if (in_array((string) $row['state'], [self::BOOKED, self::CANCELLED], true)) {
                throw new MedicalRefused('follow_up_closed', 409);
            }

            $owner = $row['claimed_by_user_id'] === null ? null : (string) $row['claimed_by_user_id'];

            if ($owner === $actorId) {
                return $row;
            }

            if ($owner !== null) {
                throw new MedicalRefused('follow_up_already_claimed', 409);
            }

            DB::table('follow_ups')->where('id', $followUpId)->update([
                'claimed_by_user_id' => $actorId,
                'claimed_at' => now(),
                'updated_at' => now(),
            ]);

            return $this->row($providerId, $followUpId);
        });
    }

    /**
     * The holder gives the row back to the pool - because he has gone home, or because
     * the patient asked to be rung later.
     *
     * @return array<string, mixed>
     */
    public function release(string $providerId, string $followUpId, string $actorId): array
    {
        return DB::transaction(function () use ($providerId, $followUpId, $actorId): array {
            $row = $this->lock($providerId, $followUpId);
            $owner = $row['claimed_by_user_id'] === null ? null : (string) $row['claimed_by_user_id'];

            if ($owner === null) {
                return $row;
            }

            if ($owner !== $actorId) {
                throw new MedicalRefused('not_the_holder', 403);
            }

            DB::table('follow_ups')->where('id', $followUpId)->update([
                'claimed_by_user_id' => null,
                'claimed_at' => null,
                'updated_at' => now(),
            ]);

            return $this->row($providerId, $followUpId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function lock(string $providerId, string $followUpId): array
    {
        $row = DB::table('follow_ups')
            ->where('provider_id', $providerId)
            ->where('id', $followUpId)
            ->lockForUpdate()
            ->first();

        abort_if($row === null, 404, 'follow_up_not_found');

        /** @var array<string, mixed> $followUp */
        $followUp = (array) $row;

        return $followUp;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $providerId, string $followUpId): array
    {
        $row = DB::table('follow_ups')
            ->where('provider_id', $providerId)
            ->where('id', $followUpId)
            ->first();

        abort_if($row === null, 404, 'follow_up_not_found');

        return (array) $row;
    }
}
