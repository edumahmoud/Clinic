<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Booking\AppointmentHistory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records what happened, inside the transaction that made it happen.
 *
 * Nothing is delivered here: the row is a promise that the event committed, and the
 * dispatcher turns it into in-app notifications. That is why a rolled-back booking
 * leaves no notification behind, and why a retry cannot deliver one twice.
 */
final class Outbox
{
    public const BOOKED = 'appointment.booked';

    public const CANCELLED = 'appointment.cancelled';

    public const RESCHEDULED = 'appointment.rescheduled';

    public const APPROVED = 'appointment.approved';

    public const REJECTED = 'appointment.rejected';

    public const CHECKED_IN = 'appointment.checked_in';

    public const STARTED = 'appointment.started';

    public const COMPLETED = 'appointment.completed';

    public const NO_SHOW = 'appointment.no_show';

    public const PAYMENT_RECORDED = 'payment.recorded';

    public const PAYMENT_REFUNDED = 'payment.refunded';

    public const OBLIGATION_VOIDED = 'obligation.voided';

    public const MEDICAL_RECORD_WRITTEN = 'medical_record.written';

    /** The doctor cannot keep the visit, so the patient is asked for a new time. */
    public const NEEDS_RESCHEDULE = 'appointment.needs_reschedule';

    /** The visit is today: the one message the system sends on its own morning. */
    public const ON_ITS_DAY = 'appointment.on_its_day';

    /** The desk pressed «تذكير» on a visit row: a person asked, so it carries his name. */
    public const DESK_REMINDER = 'appointment.desk_reminder';

    /** An offer a person composed, carried by the same outbox as everything else. */
    public const CAMPAIGN_OFFER = 'campaign.offer';

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, string|null>  $recipients
     */
    public static function record(
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        array $payload,
        array $recipients,
        ?string $providerId = null,
    ): void {
        $recipients = array_values(array_unique(array_filter(
            $recipients,
            static fn ($id): bool => is_string($id) && $id !== ''
        )));

        // Nobody to tell is not an event worth queueing.
        if ($recipients === []) {
            return;
        }

        $now = now();
        $id = (string) Str::uuid();

        DB::table('outbox_events')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'recipients' => json_encode($recipients, JSON_THROW_ON_ERROR),
            // Written with microseconds so two events in the same second keep their
            // order; availability stays whole-second so a "due now" check is exact.
            'occurred_at' => $now->format('Y-m-d H:i:s.u'),
            'available_at' => $now->format('Y-m-d H:i:s'),
            'attempts' => 0,
            'created_at' => $now,
        ]);

        // A serverless deployment has no scheduler to run `outbox:dispatch`, so the
        // row would sit unprocessed and the person would never see the notification
        // the screen said it sent. Draining it after the commit keeps the promise the
        // write just made; the scheduled command, where it exists, only sweeps up what
        // a crash left behind. A failure here is swallowed on purpose: the row is
        // still unprocessed, so nothing is lost and nothing is delivered twice.
        DB::afterCommit(static function () use ($id): void {
            try {
                app(OutboxDispatcher::class)->dispatchOne($id);
            } catch (Throwable) {
                // Left for the sweep.
            }
        });
    }

    /**
     * The appointment events, derived from the transition that just happened. The
     * history table is the one place every accepted transition passes through, so
     * this is the one place that has to know the mapping.
     */
    /**
     * A visit whose doctor was suspended: the patient is asked to pick another time
     * instead of finding a cancelled appointment and no explanation.
     */
    public static function recordNeedsReschedule(
        string $providerId,
        string $appointmentId,
        string $patientUserId,
        string $startsAt,
    ): void {
        $visit = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->where('a.id', $appointmentId)
            ->first(['pt.display_name as patient_name', 'b.timezone as branch_timezone']);

        self::record(
            self::NEEDS_RESCHEDULE,
            'appointment',
            $appointmentId,
            [
                'appointment_id' => $appointmentId,
                'starts_at' => $startsAt,
                'patient_name' => $visit->patient_name ?? null,
                'branch_timezone' => $visit->branch_timezone ?? null,
            ],
            [$patientUserId],
            $providerId,
        );
    }

    /**
     * The call centre made the call and the patient said yes.
     *
     * A booking is a request until a person rings; this is the record of that call, and
     * the message the patient is sent for it. It is `appointment.approved` - the same
     * event a pending booking is approved with - because both mean one thing: a person at
     * the centre decided the booking stands.
     *
     * The patient hears it when they have an account. When they do not, the desk does:
     * the person who took the booking has to be able to tell them, and an event with no
     * recipient is an event the outbox drops.
     */
    public static function recordConfirmation(
        string $providerId,
        string $appointmentId,
        string $actorRole = 'staff',
        ?string $actorUserId = null,
    ): void {
        $row = self::visitRow($providerId, $appointmentId);

        if ($row === null) {
            return;
        }

        $patient = Recipients::patientUser((string) $row['patient_id']);

        // A patient with no account is nobody to tell, so the people the visit answers to
        // are told instead - and the employee who made the call is not one of them when
        // he is the one being spared his own press.
        $recipients = [$patient];

        if ($patient === null) {
            $concerned = Recipients::visit($providerId, $appointmentId);
            $recipients = $actorUserId === null || $actorUserId === ''
                ? $concerned
                : array_values(array_diff($concerned, [$actorUserId]));
        }

        self::record(
            self::APPROVED,
            'appointment',
            $appointmentId,
            self::wordsFor($row, 'confirmed', null, $actorRole),
            $recipients,
            $providerId,
        );
    }

    /**
     * The names a sentence needs, read with the visit they describe.
     *
     * A notification that carries only ids forces every screen to either invent a
     * sentence out of them or print the key, and the desk reads this list at a glance
     * between two patients.
     *
     * @return array<string, mixed>|null
     */
    private static function visitRow(string $providerId, string $appointmentId): ?array
    {
        $appointment = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->where('a.provider_id', $providerId)
            ->where('a.id', $appointmentId)
            ->first([
                'a.*',
                'pt.display_name as patient_name',
                'du.name as doctor_name',
                'b.name as branch_name',
                'b.timezone as branch_timezone',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
            ]);

        return $appointment === null ? null : (array) $appointment;
    }

    /**
     * The payload every event about a visit carries.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function wordsFor(array $row, string $toStatus, ?string $fromStatus, string $actorRole): array
    {
        return [
            'appointment_id' => (string) $row['id'],
            'booking_reference' => $row['booking_reference'] ?? null,
            'status' => $toStatus,
            'previous_status' => $fromStatus,
            'starts_at' => $row['starts_at'] ?? null,
            'ends_at' => $row['ends_at'] ?? null,
            'branch_id' => $row['branch_id'] ?? null,
            'doctor_profile_id' => $row['doctor_profile_id'] ?? null,
            'actor_role' => $actorRole,
            // Who took the booking is what tells a call from a counter: the desk and the
            // phone line share the console, and the message a patient gets differs.
            'booking_channel' => $row['booking_channel'] ?? null,
            // What the sentence needs to name the visit instead of the id.
            'patient_name' => $row['patient_name'] ?? null,
            'doctor_name' => $row['doctor_name'] ?? null,
            'service_name' => $row['service_name_ar'] ?? $row['service_name_en'] ?? null,
            'branch_name' => $row['branch_name'] ?? null,
            'branch_timezone' => $row['branch_timezone'] ?? null,
            // The sentence, not the raw column: the day and the clock in the branch's own
            // timezone, so a patient in another country reads the time they are expected.
            'when' => self::whenWords($row),
            'centre_name' => $row['branch_name'] ?? null,
        ];
    }

    /**
     * The visit's day and time as a person says them.
     *
     * @param  array<string, mixed>  $row
     */
    private static function whenWords(array $row): string
    {
        $startsAt = (string) ($row['starts_at'] ?? '');

        if ($startsAt === '') {
            return '';
        }

        try {
            $zone = $row['branch_timezone'] ?? null;
            $start = CarbonImmutable::parse($startsAt)->locale('ar');

            if (is_string($zone) && $zone !== '') {
                $start = $start->setTimezone($zone);
            }
        } catch (Throwable) {
            return '';
        }

        return $start->translatedFormat('l j F').' · '.$start->translatedFormat('g:i a');
    }

    public static function recordTransition(
        string $providerId,
        string $appointmentId,
        ?string $fromStatus,
        string $toStatus,
        string $actorRole,
        ?string $previousStartsAt = null,
        ?string $actorUserId = null,
    ): void {
        $eventType = self::eventForTransition($fromStatus, $toStatus);

        if ($eventType === null) {
            return;
        }

        $row = self::visitRow($providerId, $appointmentId);

        if ($row === null) {
            return;
        }

        // A booking the patient made in the app is not pushed at them - they are looking
        // at the «تم الحجز» screen, and a buzz about your own tap is noise - but it is
        // still their record: the row in their list they can come back to, with its
        // reference, its time and its branch, and the confirmation that goes with it.
        // The push is what is withheld below, not the message.
        $recipients = [Recipients::patientUser((string) $row['patient_id'])];

        // What the patient did with their own visit is the patient's: the console's inbox
        // is the centre's own work, and a copy of «the patient moved their appointment»
        // in a manager's list is a message about somebody else's diary. The patient's own
        // copy, and their push, are written below as they always were.
        //
        // What the centre did is different: the patient is told, and so is the person the
        // visit answers to - its own doctor, and the employee holding its call. Not the
        // desk, and not the centre's owner: a notification is work somebody has to do.
        if ($actorRole !== AppointmentHistory::PATIENT
            && $eventType !== self::BOOKED
            && $eventType !== self::NO_SHOW) {
            // Nobody is told about their own act: a doctor who finished a visit does not
            // need a notification that he finished it. The patient's own copy is not his
            // act to be spared - it is his record.
            $concerned = Recipients::visit($providerId, $appointmentId);

            if ($actorUserId !== null && $actorUserId !== '') {
                $concerned = array_values(array_diff($concerned, [$actorUserId]));
            }

            $recipients = array_merge($recipients, $concerned);
        }

        $payload = self::wordsFor($row, $toStatus, $fromStatus, $actorRole);

        // The actor decides whether the patient hears about it on their phone. What a
        // patient does themselves is already on their screen - the time they just moved,
        // the visit they just cancelled - and a push about your own tap is noise. What
        // the centre does is the opposite: nothing on their phone moves, so the push is
        // the only way they learn it. The in-app row is written either way: the record of
        // what happened belongs in their list.
        $patientUserId = Recipients::patientUser((string) $row['patient_id']);

        if ($patientUserId !== null && $actorRole === AppointmentHistory::PATIENT) {
            $payload['push_excluded'] = [$patientUserId];
        }

        // The move names both times: the notice leads with the new one and then says
        // which time it came from, so a patient reading a lock screen cannot think the
        // visit is still where it was.
        if ($previousStartsAt !== null) {
            $payload['previous_starts_at'] = $previousStartsAt;
        }

        // A session of a treatment plan says where the plan stands: which session this
        // was, how many there are, and when the next one is if it is already booked. An
        // ordinary visit carries none of this and stays as silent as it is today.
        if ($eventType === self::COMPLETED && ($row['plan_item_id'] ?? null) !== null) {
            $payload = array_merge($payload, self::planSessionWords($appointmentId, (string) $row['plan_item_id']));
        }

        // A confirmed booking carries the words the patient is sent, in the same event
        // that records it: the channel that delivers it reads them here rather than
        // rebuilding them, and the app and the desk produce the same message.
        if ($eventType === self::BOOKED && BookingConfirmation::enabled()) {
            $confirmation = BookingConfirmation::for($providerId, $appointmentId);

            if ($confirmation !== null) {
                $payload['confirmation'] = $confirmation;
            }
        }

        self::record($eventType, 'appointment', $appointmentId, $payload, $recipients, $providerId);
    }

    /**
     * Where the plan stands when one of its sessions is finished.
     *
     * The numbers are read from the visits that hang on the item, so nothing is stored
     * twice and a replayed completion reads the same answer rather than counting again.
     *
     * @return array<string, mixed>
     */
    private static function planSessionWords(string $appointmentId, string $planItemId): array
    {
        $item = DB::table('treatment_plan_items')
            ->where('id', $planItemId)
            ->first(['sessions']);

        if ($item === null) {
            return [];
        }

        /** @var array<string, mixed> $row */
        $row = (array) $item;

        $thisVisit = DB::table('appointments')->where('id', $appointmentId)->value('starts_at');

        // The session number is how many completed sessions of this item end at or before
        // this one, so a plan whose middle session was finished first still counts once.
        $done = DB::table('appointments')
            ->where('plan_item_id', $planItemId)
            ->where('status', 'completed')
            ->when($thisVisit !== null, static fn ($query) => $query->where('starts_at', '<=', (string) $thisVisit))
            ->count();

        $next = DB::table('appointments as a')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->where('a.plan_item_id', $planItemId)
            ->whereNotIn('a.status', ['completed', 'no_show'])
            ->when($thisVisit !== null, static fn ($query) => $query->where('a.starts_at', '>', (string) $thisVisit))
            ->orderBy('a.starts_at')
            ->first(['a.starts_at', 'b.timezone as branch_timezone']);

        return [
            'plan_item_id' => $planItemId,
            'session_number' => max(1, $done),
            'sessions_total' => (int) $row['sessions'],
            'next_session_at' => $next === null ? null : (string) $next->starts_at,
            'next_session_timezone' => $next === null ? null : (string) $next->branch_timezone,
        ];
    }

    public static function eventForTransition(?string $fromStatus, string $toStatus): ?string
    {
        if (str_starts_with($toStatus, 'cancelled_by_')) {
            return self::CANCELLED;
        }

        // A booking that did not exist before is the one creation this outbox names: the
        // confirmation the patient is sent hangs off that event, so without it the switch
        // could be on and nothing would ever be delivered. It is still not a bell entry
        // for the clinic - the desk hears about what a patient changes, not about a visit
        // it just made - which is why the recipients below are the patient's alone.
        if ($fromStatus === null && $toStatus === 'confirmed') {
            return self::BOOKED;
        }

        // Every other creation is silent, and only a change to a visit that already
        // existed is news.
        return match ($toStatus) {
            'rescheduled' => self::RESCHEDULED,
            'rejected' => self::REJECTED,
            'checked_in' => self::CHECKED_IN,
            'in_progress' => self::STARTED,
            'completed' => self::COMPLETED,
            'no_show' => self::NO_SHOW,
            'confirmed' => $fromStatus === 'pending_approval' ? self::APPROVED : null,
            default => null,
        };
    }
}
