<?php

declare(strict_types=1);

namespace App\Booking;

use App\Audit\AuditLog;
use App\Payments\ObligationService;
use App\Pricing\Offers;
use App\Scheduling\DayLimit;
use App\Scheduling\DoctorWeekScope;
use App\Scheduling\OpeningHours;
use App\Scheduling\VisitDuration;
use App\Services\TreatmentPlans;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * The single write path for a booking and for everything that changes it.
 *
 * Order of operations inside one transaction (docs/database/physical-database-design-v2.md §4.3,
 * docs/booking/booking-state-machine-and-concurrency-v1.md):
 *
 * 1. Resolve the idempotency key. The same key with the same payload replays the
 *    first result; the same key with a different payload is refused.
 * 2. Lock the doctor's guard row for every service date the write touches, in one
 *    deterministic order. Every writer for that doctor and date queues here, so
 *    overlap checks cannot race and two writers cannot deadlock.
 * 3. Re-read the rows under the lock and confirm the capacity is still free.
 * 4. Write the appointment, its reservation, the doctor occupancy block, flip the
 *    slot, append the status history and store the idempotency record.
 *
 * A lock wait timeout or deadlock is returned as a `conflict` result, not thrown:
 * the loser of a race deserves a 409 with a reason, not a 500.
 */
final class BookingService
{
    /**
     * The states a visit still holds its day in.
     *
     * One active appointment a day, whoever the doctor is: a patient may book, cancel and
     * book again as often as they like, but holding two live appointments on one date is
     * what the clinic refuses. A cancelled or missed visit is not one of these, so it
     * frees the day (owner, 2026-12-30).
     */
    // A visit that already happened counts for the day it happened on: one visit a day is
    // the clinic's rule, and a finished morning visit does not free the afternoon. A
    // cancelled or missed visit is not a visit, so those stay out.
    public const ONE_A_DAY_COUNTS = ['pending_approval', 'awaiting_payment', 'confirmed', 'checked_in', 'in_progress', 'completed'];

    private const OPERATION = 'appointment.book';

    /** The states that occupy a place in the doctor's day. */
    private const DAILY_LIMIT_STATUSES = [
        'pending_approval',
        'awaiting_payment',
        'confirmed',
        'checked_in',
        'in_progress',
        'completed',
    ];

    /** Appointment statuses a cancellation may move away from. */
    private const LIVE_STATUSES = ['pending_approval', 'awaiting_payment', 'confirmed', 'checked_in'];

    /**
     * Appointment statuses a reschedule may move away from.
     *
     * `checked_in` is deliberately absent: a patient who is already in the building is
     * not moved to another day, and copying `checked_in` onto the new appointment would
     * let `start` and `complete` run on a future visit with no arrival at all.
     */
    private const RESCHEDULABLE_STATUSES = ['pending_approval', 'awaiting_payment', 'confirmed'];

    private const ACTOR_ROLES = [
        AppointmentHistory::PATIENT,
        AppointmentHistory::PROVIDER,
        AppointmentHistory::PLATFORM,
    ];

    /**
     * The ledger, for the one question a cancellation asks it: what has actually been
     * paid on this obligation. Injected, so the service has one way to reach the money.
     */
    public function __construct(private readonly ObligationService $obligations) {}

    public function book(
        string $providerId,
        string $slotId,
        string $patientId,
        string $actorUserId,
        string $idempotencyKey,
        string $channel = 'web',
        string $actorRole = AppointmentHistory::PATIENT,
        // A staff booking made as a session of a treatment plan: the item it belongs to.
        // Null for every other booking, which is what keeps the treatment gate shut.
        ?string $planItemId = null,
        // A follow-up is a visit with its own classification and no price of its own:
        // it never takes the consultation's price, and the desk writes the amount when
        // the patient attends.
        ?string $kind = null,
    ): BookingResult {
        $fingerprint = hash('sha256', $providerId.'|'.$slotId.'|'.$patientId);
        $keyHash = hash('sha256', $idempotencyKey);

        $existing = $this->findIdempotentResult($actorUserId, $keyHash, $fingerprint);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $result = DB::transaction(function () use (
                $providerId,
                $slotId,
                $patientId,
                $actorUserId,
                $keyHash,
                $fingerprint,
                $channel,
                $actorRole,
                $planItemId,
                $kind
            ): BookingResult {
                $slot = DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $slotId)
                    ->first();

                if ($slot === null) {
                    return new BookingResult('slot_unavailable', null, 'slot_not_found');
                }

                /** @var array<string, mixed> $slotRow */
                $slotRow = (array) $slot;

                $branchId = (string) $slotRow['branch_id'];
                $offeringId = (string) $slotRow['offering_id'];
                $startsAt = CarbonImmutable::parse((string) $slotRow['starts_at'], 'UTC');
                // The cell is the doctor's grid, not the visit: a 60-minute filling booked
                // on a 30-minute cell ends an hour later, and the cells it covers stop
                // being offered. The service's own length decides, with the doctor's
                // consultation as the fallback when the service does not name one.
                $endsAt = CarbonImmutable::parse((string) $slotRow['ends_at'], 'UTC');

                $offering = DB::table('doctor_service_branches')
                    ->where('provider_id', $providerId)
                    ->where('id', $offeringId)
                    ->first();

                if ($offering === null) {
                    return new BookingResult('slot_unavailable', null, 'offering_not_found');
                }

                /** @var array<string, mixed> $offeringRow */
                $offeringRow = (array) $offering;
                $doctorId = (string) $offeringRow['doctor_profile_id'];

                // How much of the doctor's week this visit takes, decided in one place.
                $visitMinutes = app(VisitDuration::class)->forService(
                    $doctorId,
                    $offeringRow['duration_minutes'] ?? null,
                    $this->ruleDurationFor($providerId, $offeringId, $startsAt),
                )['minutes'];

                $endsAt = $startsAt->addMinutes($visitMinutes);

                // A treatment is reached through the doctor's plan, never through the
                // booking page: a slot on a treatment service is not a visit a patient
                // can buy here, so it is refused with a reason the app can say.
                $serviceKind = DB::table('provider_services')
                    ->where('provider_id', $providerId)
                    ->where('id', (string) $offeringRow['provider_service_id'])
                    ->value('kind');

                // The plan is the door to a treatment or a follow-up service: a booking
                // that names the item it is a session of is that door, and it is the only
                // way through. Everything else still meets the refusal below.
                if ($planItemId !== null) {
                    $belongsToThePlan = DB::table('treatment_plan_items as i')
                        ->join('treatment_plans as p', 'p.id', '=', 'i.plan_id')
                        ->where('i.provider_id', $providerId)
                        ->where('i.id', $planItemId)
                        ->where('p.patient_id', $patientId)
                        ->where('p.doctor_profile_id', $doctorId)
                        ->exists();

                    if (! $belongsToThePlan) {
                        return new BookingResult('conflict', null, 'plan_item_not_found');
                    }
                }

                // A follow-up is its own classification, never a consultation: the doctor
                // decides the patient comes back, and the desk books that service, so it
                // needs no plan behind it. A patient cannot open one for themselves - it is
                // the doctor's decision, taken after the visit it follows.
                if (is_string($serviceKind) && $serviceKind === 'followup' && $actorRole === AppointmentHistory::PATIENT) {
                    return new BookingResult('conflict', null, 'offering_not_bookable');
                }

                if ($planItemId === null && is_string($serviceKind) && $serviceKind !== 'direct' && $serviceKind !== 'followup') {
                    // A treatment is opened by the doctor after the examination, so the
                    // app sends the patient to the doctor instead of a checkout.
                    return new BookingResult(
                        'conflict',
                        null,
                        $serviceKind === 'treatment' ? 'service_requires_doctor' : 'offering_not_bookable',
                    );
                }

                // A suspended provider, a closed branch or a withdrawn offering is a
                // conflict a patient can read, not a slot that happens to be taken.
                $blocked = $this->tenantBlockReason($providerId, $branchId, $offeringId);

                if ($blocked !== null) {
                    return new BookingResult('conflict', null, $blocked);
                }

                // 2. Serialize every writer for this doctor and this span of time.
                GuardLock::lockInterval($doctorId, $startsAt, $endsAt);

                // 2b. The tenant may have closed while this transaction waited for the
                // guard row, so the same three rows are read again under a shared lock:
                // a suspension cannot commit between this check and our commit.
                $blocked = $this->tenantBlockReason($providerId, $branchId, $offeringId, shared: true);

                if ($blocked !== null) {
                    return new BookingResult('conflict', null, $blocked);
                }

                // 3. Re-read under the lock; the world may have moved since the read above.
                $lockedSlot = DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $slotId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedSlot === null) {
                    return new BookingResult('slot_unavailable', null, 'slot_not_found');
                }

                /** @var array<string, mixed> $lockedRow */
                $lockedRow = (array) $lockedSlot;

                // A live reservation is the reason a slot cannot be booked, and it is
                // the answer a patient can act on; the slot's own status is the
                // consequence of that reservation, not the cause.
                $liveReservation = DB::table('appointment_reservations')
                    ->where('provider_id', $providerId)
                    ->where('slot_id', $slotId)
                    ->whereIn('state', CapacityRelease::BLOCKING_STATES)
                    ->first(['patient_id', 'appointment_id']);

                if ($liveReservation !== null) {
                    // A hold on this slot that is this patient's own is their booking,
                    // not somebody else's: pressing confirm twice, or coming back to the
                    // screen, must land on the visit it already made instead of being
                    // told the time was taken. Anyone else's hold is still a refusal.
                    $ownAppointment = (string) $liveReservation->patient_id === $patientId
                        ? DB::table('appointments')
                            ->where('id', (string) $liveReservation->appointment_id)
                            ->first(['id', 'status', 'booking_reference'])
                        : null;

                    if ($ownAppointment !== null) {
                        return new BookingResult(
                            (string) $ownAppointment->status,
                            (string) $ownAppointment->id,
                            null,
                            true,
                            false,
                            $ownAppointment->booking_reference === null
                                ? null
                                : (string) $ownAppointment->booking_reference,
                        );
                    }

                    return new BookingResult('slot_unavailable', null, 'slot_already_reserved');
                }

                if (($lockedRow['status'] ?? null) !== 'open') {
                    return new BookingResult('slot_unavailable', null, 'slot_not_open');
                }

                // A slot the clock has passed is not bookable, whatever its status says.
                if (CarbonImmutable::parse((string) $lockedRow['starts_at'], 'UTC')->lessThanOrEqualTo(now())) {
                    return new BookingResult('slot_unavailable', null, 'slot_in_the_past');
                }

                // The clinic's own hours are the door, not the doctor's week: a slot that
                // survived a change of hours, or was cut before the centre wrote its week
                // down, must not be sold at a time the door is locked. The whole visit has
                // to fit inside one window, so a visit that starts at closing time is not
                // a visit the clinic can take.
                $outsideHours = $this->outsideOpeningHours($providerId, $branchId, $startsAt, $endsAt);

                if ($outsideHours !== null) {
                    return new BookingResult('conflict', null, $outsideHours);
                }

                // The slot's own schedule version has to be the published one: republishing
                // a doctor's week retires the old slots, and a stale id must not book a time
                // the clinic no longer works.
                // The week it must belong to is the doctor's in the slot's branch: a week
                // published for him here, whichever service the slot is sold as.
                // The doctor is the offering's: a slot cut before the doctor column
                // existed names him through the service it is sold as.
                $currentWeek = DoctorWeekScope::published(
                    $providerId,
                    $doctorId,
                    (string) ($lockedRow['offering_id'] ?? ''),
                    (string) ($lockedRow['branch_id'] ?? ''),
                );

                if ($currentWeek !== null && (int) $lockedRow['schedule_version'] !== (int) $currentWeek['schedule_version']) {
                    return new BookingResult('slot_unavailable', null, 'slot_not_open');
                }

                // A registered patient belongs to a centre through a visit it holds
                // there, and a row with no account is one a clinic created for someone
                // without one (a walk-in), so it is bookable where it is used. A patient
                // no centre has seen yet is still unclaimed: the desk that books their
                // first visit claims them, which is the ordinary first visit. Once a
                // centre holds a visit, no other centre may pull the row in by id.
                $owner = DB::table('patients')->where('id', $patientId)->value('user_id');

                if ($owner !== null && (string) $owner !== $actorUserId) {
                    $visitedHere = DB::table('appointments')
                        ->where('provider_id', $providerId)
                        ->where('patient_id', $patientId)
                        ->exists();

                    $knownAnywhere = DB::table('appointments')
                        ->where('patient_id', $patientId)
                        ->exists();

                    if (! $visitedHere && $knownAnywhere) {
                        return new BookingResult('conflict', null, 'patient_not_known_here');
                    }
                }

                $limitReached = $this->dailyLimitReached($providerId, $doctorId, $branchId, $startsAt);

                if ($limitReached) {
                    return new BookingResult('conflict', null, 'daily_limit_reached');
                }

                // One visit a day with the same doctor, and "a day" is the clinic's day:
                // 01:00 and 23:00 in Cairo are the same day for the patient even though
                // they fall either side of midnight in UTC. Two doctors on one day is a
                // normal clinic day, not a duplicate.
                $dayZone = BranchTime::timezone($providerId, $branchId);
                $localDay = $startsAt->setTimezone($dayZone);
                $dayStart = $localDay->startOfDay()->utc()->toDateTimeString();
                $dayEnd = $localDay->endOfDay()->utc()->toDateTimeString();

                $alreadyBooked = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('patient_id', $patientId)
                    ->whereIn('status', self::ONE_A_DAY_COUNTS)
                    ->where('starts_at', '>=', $dayStart)
                    ->where('starts_at', '<=', $dayEnd)
                    ->orderBy('starts_at')
                    ->first(['id', 'starts_at', 'booking_reference']);

                if ($alreadyBooked !== null) {
                    return new BookingResult('conflict', null, 'already_booked_that_day', false, false, null, [
                        'appointment_id' => (string) $alreadyBooked->id,
                        'reference' => (string) $alreadyBooked->booking_reference,
                        'time' => CarbonImmutable::parse((string) $alreadyBooked->starts_at, 'UTC')
                            ->setTimezone($dayZone)
                            ->format('H:i'),
                    ]);
                }

                $overlap = DB::table('doctor_occupancy_blocks')
                    ->where('doctor_profile_id', $doctorId)
                    ->where('status', 'active')
                    ->where('occupied_start', '<', $endsAt->toDateTimeString())
                    ->where('occupied_end', '>', $startsAt->toDateTimeString())
                    ->exists();

                if ($overlap) {
                    return new BookingResult('slot_unavailable', null, 'doctor_busy');
                }

                $bookingMode = 'instant';
                $collectionPolicy = (string) $offeringRow['collection_policy'];

                [$status, $reservationState, $expiresAt] = $this->initialState($bookingMode, $collectionPolicy);

                // Who takes the booking decides what the patient has been told, and it is
                // the channel that says who. The name is the channel's, not the person's:
                // a booking taken by anyone on the centre's staff - at the desk or on the
                // phone - is settled as it is taken, because the patient is standing there
                // or is on the line. Only a booking the patient makes alone (web, api,
                // app) has had no call, and stays محجوز until somebody rings about it.
                $confirmedOnCreation = ! in_array($channel, BookingChannels::patientChannels(), true);

                $appointmentId = (string) Str::uuid();
                // The reference is the service's: its letter, then its own next number.
                $reference = BookingReference::mint(
                    $providerId,
                    isset($offeringRow['provider_service_id']) ? (string) $offeringRow['provider_service_id'] : null,
                );

                // A service the centre never gave a letter to cannot mint one, and the
                // desk is told which service needs it instead of being handed a code
                // nobody can read back. The letter is asked for when the service is made,
                // so this is a row older than the rule, not a booking that failed.
                if ($reference === null) {
                    return new BookingResult('service_has_no_letter', null, 'service_has_no_letter');
                }

                $now = now();

                // What this visit costs, decided here and never again: the catalogue
                // price, and the one offer that applies to it. The visit carries both
                // numbers so a receipt can say what came off and why.
                // A price nobody has set yet stays absent through the booking: the visit
                // is real, the amount is settled at the desk when the patient arrives.
                $followUp = $kind === 'followup';
                $originalPrice = $followUp || $offeringRow['price_minor'] === null ? null : (int) $offeringRow['price_minor'];
                // An offer is a discount off a price; with no price there is nothing to
                // discount, and the amount waits for the desk.
                $offer = $originalPrice === null ? null : app(Offers::class)->best(
                    $providerId,
                    $originalPrice,
                    isset($offeringRow['provider_service_id']) ? (string) $offeringRow['provider_service_id'] : null,
                    $doctorId,
                    $branchId,
                    $now instanceof Carbon ? $now->toImmutable()->utc() : CarbonImmutable::now('UTC'),
                );
                $price = $offer === null ? $originalPrice : (int) $offer['final_minor'];

                DB::table('appointments')->insert([
                    'id' => $appointmentId,
                    'booking_reference' => $reference,
                    'provider_id' => $providerId,
                    'branch_id' => $branchId,
                    'patient_id' => $patientId,
                    'doctor_profile_id' => $doctorId,
                    'offering_id' => $offeringId,
                    'slot_id' => $slotId,
                    'booking_mode' => $bookingMode,
                    'kind' => $followUp ? 'followup' : 'visit',
                    'booking_channel' => $channel,
                    'starts_at' => $startsAt->toDateTimeString(),
                    'ends_at' => $endsAt->toDateTimeString(),
                    // The same length the slot was cut to: the rule for that weekday,
                    // then the doctor's own consultation time, then the service's, then
                    // the deployment's default. A visit that says 30 while its slot was
                    // 20 is a lie the desk has to explain.
                    'duration_minutes' => $visitMinutes,
                    // What the service was called the day it was booked. A rename later
                    // changes the catalogue, not the history.
                    'service_name_snapshot' => $this->serviceSnapshot($providerId, $offeringId),
                    'service_category_snapshot' => $this->categorySnapshot($providerId, $offeringId),
                    'price_minor' => $price,
                    'original_price_minor' => $originalPrice,
                    'discount_minor' => $offer === null ? 0 : (int) $offer['discount_minor'],
                    'offer_id' => $offer === null ? null : $offer['id'],
                    'offer_label' => $offer === null ? null : $offer['label'],
                    'currency' => (string) $offeringRow['currency'],
                    'status' => $status,
                    'confirmation_state' => $confirmedOnCreation ? 'confirmed' : 'booked',
                    'confirmation_owner_user_id' => $confirmedOnCreation ? $actorUserId : null,
                    'confirmation_updated_at' => $confirmedOnCreation ? $now : null,
                    'confirmation_updated_by_user_id' => $confirmedOnCreation ? $actorUserId : null,
                    'actor_user_id' => $actorUserId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('appointment_reservations')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'appointment_id' => $appointmentId,
                    'slot_id' => $slotId,
                    'patient_id' => $patientId,
                    'requester_user_id' => $actorUserId,
                    'state' => $reservationState,
                    'expires_at' => $expiresAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('doctor_occupancy_blocks')->insert([
                    'id' => (string) Str::uuid(),
                    'doctor_profile_id' => $doctorId,
                    'provider_id' => $providerId,
                    'appointment_id' => $appointmentId,
                    'occupied_start' => $startsAt->toDateTimeString(),
                    'occupied_end' => $endsAt->toDateTimeString(),
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $slotId)
                    ->update(['status' => 'held', 'updated_at' => $now]);

                AppointmentHistory::record(
                    $providerId,
                    $appointmentId,
                    null,
                    $status,
                    $actorUserId,
                    $actorRole,
                    null,
                    $keyHash,
                );

                if ($confirmedOnCreation) {
                    // The same record the confirm button leaves, so the call log can
                    // still say who confirmed this visit and when it happened.
                    app(AuditLog::class)->record(
                        $providerId,
                        $actorUserId,
                        null,
                        'appointment.confirmation.confirmed',
                        'appointment',
                        $appointmentId,
                        ['confirmation_state' => 'booked'],
                        ['confirmation_state' => 'confirmed'],
                        $branchId,
                    );
                }

                // What the patient owes, snapshotted from the offering as it is now:
                // a later price change must never rewrite this row.
                // How it is paid, decided once, here: an offering that demands an
                // online payment is paid online, and everything else is paid at the
                // centre. Nothing waits on a gateway for the cash case.
                ObligationService::createForAppointment(
                    $providerId,
                    $appointmentId,
                    $price,
                    (string) $offeringRow['currency'],
                    $collectionPolicy,
                    $collectionPolicy === 'online_required' ? 'online' : 'cash',
                    $actorUserId,
                    $keyHash,
                );

                // A session of a plan: the visit hangs on the item it was booked for, and
                // the service moves the money onto the item rather than leaving a price of
                // its own on the visit. It runs inside this transaction, so a visit that
                // never attached is a visit that never happened.
                if ($planItemId !== null) {
                    app(TreatmentPlans::class)->attachAppointment($providerId, $appointmentId, $planItemId);
                }

                if ($offer !== null) {
                    app(Offers::class)->markUsed($offer['id']);
                }

                // An expired record for this key would block the insert on the unique
                // key, so it goes first.
                DB::table('booking_idempotency_records')
                    ->where('actor_user_id', $actorUserId)
                    ->where('operation', self::OPERATION)
                    ->where('key_hash', $keyHash)
                    ->where('expires_at', '<=', $now)
                    ->delete();

                DB::table('booking_idempotency_records')->insert([
                    'id' => (string) Str::uuid(),
                    'actor_user_id' => $actorUserId,
                    'operation' => self::OPERATION,
                    'key_hash' => $keyHash,
                    'request_fingerprint' => $fingerprint,
                    'result_reference' => $appointmentId,
                    'result_status' => $status,
                    'expires_at' => $now->copy()->addDays(90),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return new BookingResult($status, $appointmentId, null, false, true, $reference);
            });

            // A retry that arrives while its own first attempt is still committing sees
            // the reservation the first attempt created and would answer 409 for a
            // booking that exists. The first transaction has committed by now, so one
            // re-read of the idempotency record turns the refusal into the replay.
            if ($result->reason === 'slot_already_reserved') {
                return $this->findIdempotentResult($actorUserId, $keyHash, $fingerprint) ?? $result;
            }

            return $result;
        } catch (Throwable $exception) {
            return $this->conflictOrRethrow($exception, $actorUserId, $keyHash, $fingerprint);
        }
    }

    /**
     * Cancel an appointment and give its capacity back.
     *
     * The cancellation is recorded with who cancelled, when, and why: the status
     * carries the actor role (cancelled_by_patient / provider / platform) and the
     * history row carries the user, the reason and the time. Cancelling twice is
     * not an error: the second call replays the first outcome.
     */
    public function cancel(
        string $providerId,
        string $appointmentId,
        string $actorUserId,
        string $actorRole,
        string $reason,
        ?string $correlationId = null,
    ): BookingResult {
        $this->assertActorRole($actorRole);

        try {
            return DB::transaction(function () use (
                $providerId,
                $appointmentId,
                $actorUserId,
                $actorRole,
                $reason,
                $correlationId
            ): BookingResult {
                $appointment = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->first();

                if ($appointment === null) {
                    return new BookingResult('conflict', null, 'appointment_not_found');
                }

                /** @var array<string, mixed> $row */
                $row = (array) $appointment;

                $this->lockAppointmentGuard($providerId, $row);

                // No tenant check here: a cancellation only ever releases capacity, and a
                // patient must be able to cancel even when the clinic has been suspended.

                $locked = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return new BookingResult('conflict', null, 'appointment_not_found');
                }

                /** @var array<string, mixed> $current */
                $current = (array) $locked;
                $status = (string) $current['status'];
                $target = 'cancelled_by_'.$actorRole;

                $reference = (string) $current['booking_reference'];

                if ($status === $target) {
                    return new BookingResult($target, $appointmentId, null, true, false, $reference);
                }

                // A patient who has arrived is in the building: the visit is the desk's
                // to end from that moment, and the app stops offering it. Staff keep
                // their cancel - the desk ends the visit that never happened.
                if ($status === 'checked_in' && $actorRole === AppointmentHistory::PATIENT) {
                    return new BookingResult('conflict', null, 'appointment_already_checked_in');
                }

                if (! in_array($status, self::LIVE_STATUSES, true)) {
                    return new BookingResult('conflict', null, 'appointment_not_cancellable');
                }

                $now = now();

                CapacityRelease::forAppointment(
                    $providerId,
                    $appointmentId,
                    $current['slot_id'] === null ? null : (string) $current['slot_id'],
                    'released',
                    'released',
                    $now,
                );

                // The call's own answer follows the cancellation, and this is the only
                // path that frees the slot: a booking keeps it closed until the call
                // centre decides, and `cancelled` is what opens it again.
                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    // The cancellation also lets the call go: nobody is calling a visit
                    // that is off the books, so the claim is released with it.
                    ->update([
                        'confirmation_state' => 'cancelled',
                        'confirmation_owner_user_id' => null,
                        'updated_at' => $now,
                    ]);

                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->update(['status' => $target, 'updated_at' => $now]);

                AppointmentHistory::record(
                    $providerId,
                    $appointmentId,
                    $status,
                    $target,
                    $actorUserId,
                    $actorRole,
                    $reason,
                    $correlationId,
                );

                // A visit that will not happen is not owed, whoever cancelled it: what is
                // still unpaid is voided here so the desk never chases it, and money
                // already taken stays on its obligation for the refund desk.
                $this->voidWhatIsOwed($providerId, $appointmentId, $actorUserId);

                return new BookingResult($target, $appointmentId, null, false, false, $reference);
            });
        } catch (Throwable $exception) {
            return $this->conflictOrRethrow($exception, $actorUserId, '', '');
        }
    }

    /**
     * Void every obligation on this visit that holds no money.
     *
     * Called from the one cancellation path, so the desk, the API and the patient's own
     * app all leave the ledger in the same state.
     */
    private function voidWhatIsOwed(string $providerId, string $appointmentId, string $actorUserId): void
    {
        $obligations = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->get(['id', 'state'])
            ->all();

        foreach ($obligations as $obligation) {
            /** @var array<string, mixed> $row */
            $row = (array) $obligation;
            $id = (string) $row['id'];

            if ((string) $row['state'] === 'void') {
                continue;
            }

            if ($this->obligations->netPaidFor($id) > 0) {
                continue;
            }

            $this->obligations->void($providerId, $id, $actorUserId, 'visit_cancelled');
        }
    }

    /**
     * Move an appointment to another slot of the same offering and doctor.
     *
     * Both service dates are locked in one deterministic order before anything is
     * read, which is what makes two reschedules with reversed old and new resources
     * wait instead of deadlock. The new capacity is reserved before the old one is
     * released, inside the same transaction, and the old appointment keeps its
     * history as a lineage record through `rescheduled_from_id`.
     */
    public function reschedule(
        string $providerId,
        string $appointmentId,
        string $newSlotId,
        string $actorUserId,
        string $actorRole,
        ?string $correlationId = null,
        bool $confirmedByTheMove = true,
    ): BookingResult {
        $this->assertActorRole($actorRole);

        try {
            return DB::transaction(function () use (
                $providerId,
                $appointmentId,
                $newSlotId,
                $actorUserId,
                $actorRole,
                $correlationId,
                $confirmedByTheMove
            ): BookingResult {
                $appointment = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->first();

                if ($appointment === null) {
                    return new BookingResult('conflict', null, 'appointment_not_found');
                }

                /** @var array<string, mixed> $old */
                $old = (array) $appointment;

                // A patient may move a visit at any moment. A blocked move does not stop
                // them changing their mind; it only keeps the old slot hostage while
                // nobody else can take it. A move inside the window is recorded as a late
                // reschedule instead, next to the late cancellations, so the desk and the
                // doctor still see the pattern. The desk and the doctor are unrestricted.
                $late = false;

                if ($actorRole === AppointmentHistory::PATIENT) {
                    $oldStart = CarbonImmutable::parse((string) $old['starts_at'], 'UTC');
                    $window = max(0, (int) config('clinic.cancellation_window_hours', 6));
                    $late = $oldStart->subHours($window)->isPast();
                }

                $slot = DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $newSlotId)
                    ->first();

                if ($slot === null) {
                    return new BookingResult('conflict', null, 'slot_not_found');
                }

                /** @var array<string, mixed> $slotRow */
                $slotRow = (array) $slot;

                if ($old['slot_id'] !== null && (string) $old['slot_id'] === $newSlotId) {
                    return new BookingResult('conflict', null, 'reschedule_same_slot');
                }

                $doctorId = (string) $old['doctor_profile_id'];

                $offering = DB::table('doctor_service_branches')
                    ->where('provider_id', $providerId)
                    ->where('id', (string) $slotRow['offering_id'])
                    ->first();

                if ($offering === null) {
                    return new BookingResult('conflict', null, 'offering_not_found');
                }

                /** @var array<string, mixed> $offeringRow */
                $offeringRow = (array) $offering;

                // A different doctor is a new booking, not a move.
                if ((string) $offeringRow['doctor_profile_id'] !== $doctorId) {
                    return new BookingResult('conflict', null, 'reschedule_across_doctors');
                }

                // A different service may carry different rules; moving into it is a
                // re-pricing, which this phase supports for the same booking mode only.
                if ((string) $offeringRow['booking_mode'] !== (string) $old['booking_mode']) {
                    return new BookingResult('conflict', null, 'reschedule_across_booking_modes');
                }

                $offeringChanged = (string) $offeringRow['id'] !== (string) $old['offering_id'];

                // The destination slot owns the branch and the time, not the appointment
                // being moved: a move between two branches is a move to the second one.
                $destinationBranch = (string) $slotRow['branch_id'];

                $blocked = $this->tenantBlockReason($providerId, $destinationBranch, (string) $offeringRow['id']);

                if ($blocked !== null) {
                    return new BookingResult('conflict', null, $blocked);
                }

                // An offering that belongs to a branch can only be sold at that branch.
                $offeringBranch = $offeringRow['branch_id'];

                if ($offeringBranch !== null && (string) $offeringBranch !== $destinationBranch) {
                    return new BookingResult('conflict', null, 'slot_offering_branch_mismatch');
                }

                $oldStartsAt = CarbonImmutable::parse((string) $old['starts_at'], 'UTC');
                $oldEndsAt = CarbonImmutable::parse((string) $old['ends_at'], 'UTC');
                $newStartsAt = CarbonImmutable::parse((string) $slotRow['starts_at'], 'UTC');
                $newEndsAt = CarbonImmutable::parse((string) $slotRow['ends_at'], 'UTC');

                // One visit a day is a rule about the patient's day, and a move is not a
                // way around it: the destination day is checked with this appointment
                // excluded, because it is the one leaving.
                $dayZone = BranchTime::timezone($providerId, $destinationBranch);
                $localDay = $newStartsAt->setTimezone($dayZone);
                $dayStart = $localDay->startOfDay()->utc()->toDateTimeString();
                $dayEnd = $localDay->endOfDay()->utc()->toDateTimeString();

                $alreadyBooked = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('patient_id', (string) $old['patient_id'])
                    ->where('id', '<>', $appointmentId)
                    ->whereIn('status', self::ONE_A_DAY_COUNTS)
                    ->where('starts_at', '>=', $dayStart)
                    ->where('starts_at', '<=', $dayEnd)
                    // The same rule on the move path: the destination day holds one
                    // active appointment, whoever the doctor is.
                    ->orderBy('starts_at')
                    ->first(['id', 'starts_at', 'booking_reference']);

                if ($alreadyBooked !== null) {
                    return new BookingResult('conflict', null, 'already_booked_that_day', false, false, null, [
                        'appointment_id' => (string) $alreadyBooked->id,
                        'reference' => (string) $alreadyBooked->booking_reference,
                        'time' => CarbonImmutable::parse((string) $alreadyBooked->starts_at, 'UTC')
                            ->setTimezone($dayZone)
                            ->format('H:i'),
                    ]);
                }

                // Both intervals, in one sorted set, so a move and a booking can never
                // take the same two rows in opposite order.
                GuardLock::lock(array_map(
                    static fn (string $date): array => ['doctor' => $doctorId, 'date' => $date],
                    array_values(array_unique(array_merge(
                        GuardLock::datesFor($oldStartsAt, $oldEndsAt),
                        GuardLock::datesFor($newStartsAt, $newEndsAt),
                    ))),
                ));

                // The tenant may have closed while this transaction waited for the guard
                // rows, so the same three rows are read again under a shared lock.
                $blocked = $this->tenantBlockReason(
                    $providerId,
                    $destinationBranch,
                    (string) $offeringRow['id'],
                    shared: true,
                );

                if ($blocked !== null) {
                    return new BookingResult('conflict', null, $blocked);
                }

                $locked = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return new BookingResult('conflict', null, 'appointment_not_found');
                }

                /** @var array<string, mixed> $current */
                $current = (array) $locked;
                $status = (string) $current['status'];

                if (! in_array($status, self::RESCHEDULABLE_STATUSES, true)) {
                    return new BookingResult('conflict', null, 'appointment_not_reschedulable');
                }

                $oldObligation = DB::table('payment_obligations')
                    ->where('provider_id', $providerId)
                    ->where('appointment_id', $appointmentId)
                    ->lockForUpdate()
                    ->first();

                /** @var array<string, mixed>|null $obligationRow */
                $obligationRow = $oldObligation === null ? null : (array) $oldObligation;

                // Money already taken for the old service is a refund decision for a
                // human, not something a reschedule may quietly rewrite.
                if ($offeringChanged && $obligationRow !== null && (string) $obligationRow['state'] !== 'unpaid') {
                    return new BookingResult('conflict', null, 'obligation_settled');
                }

                $lockedSlot = DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $newSlotId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedSlot === null) {
                    return new BookingResult('conflict', null, 'slot_not_found');
                }

                /** @var array<string, mixed> $newSlot */
                $newSlot = (array) $lockedSlot;

                if ((string) $newSlot['status'] !== 'open') {
                    return new BookingResult('conflict', null, 'slot_not_open');
                }

                // A time the clock has passed is not a place a visit can move to, whichever
                // way the move goes: the desk can bring a visit forward, not into yesterday.
                if (CarbonImmutable::parse((string) $newSlot['starts_at'], 'UTC')->lessThanOrEqualTo(now())) {
                    return new BookingResult('slot_unavailable', null, 'slot_in_the_past');
                }

                // A move lands inside the door's hours or it does not land: the same rule
                // a booking meets, asked of the destination slot's own span.
                $outsideHours = $this->outsideOpeningHours($providerId, $destinationBranch, $newStartsAt, $newEndsAt);

                if ($outsideHours !== null) {
                    return new BookingResult('conflict', null, $outsideHours);
                }

                $claimed = DB::table('appointment_reservations')
                    ->where('provider_id', $providerId)
                    ->where('slot_id', $newSlotId)
                    ->whereIn('state', CapacityRelease::BLOCKING_STATES)
                    ->exists();

                if ($claimed) {
                    return new BookingResult('conflict', null, 'slot_already_reserved');
                }

                $limitReached = $this->dailyLimitReached(
                    $providerId,
                    $doctorId,
                    $destinationBranch,
                    $newStartsAt,
                    $appointmentId,
                );

                if ($limitReached) {
                    return new BookingResult('conflict', null, 'daily_limit_reached');
                }

                $overlap = DB::table('doctor_occupancy_blocks')
                    ->where('doctor_profile_id', $doctorId)
                    ->where('status', 'active')
                    // The block this reschedule releases is not an obstacle.
                    ->where('appointment_id', '!=', $appointmentId)
                    ->where('occupied_start', '<', $newEndsAt->toDateTimeString())
                    ->where('occupied_end', '>', $newStartsAt->toDateTimeString())
                    ->exists();

                if ($overlap) {
                    return new BookingResult('conflict', null, 'doctor_busy');
                }

                $oldReservation = DB::table('appointment_reservations')
                    ->where('provider_id', $providerId)
                    ->where('appointment_id', $appointmentId)
                    ->whereIn('state', CapacityRelease::BLOCKING_STATES)
                    ->orderByDesc('created_at')
                    ->first();

                /** @var array<string, mixed>|null $reservationRow */
                $reservationRow = $oldReservation === null ? null : (array) $oldReservation;

                $reservationState = $reservationRow === null ? 'confirmed' : (string) $reservationRow['state'];
                $expiresAt = $reservationRow === null ? null : $reservationRow['expires_at'];

                $now = now();
                // The actor is what tells a move the centre made from one the patient
                // made: the centre moves a visit on the patient's word, so the time it
                // lands on is confirmed as it is booked; a move the patient makes alone
                // has had no call, and the visit that lands there is محجوز again.
                // A move the desk makes while taking a booking is confirmed as it is
                // booked. A move it makes by agreeing to a patient's request is not a
                // call: the visit lands محجوز, exactly as the patient's own move does,
                // and stays that way until somebody rings them.
                $confirmedByTheCentre = $actorRole === AppointmentHistory::PROVIDER && $confirmedByTheMove;

                // A visit that was already settled stays settled through a move. The
                // centre moving its own confirmed booking is not a reason to send it back
                // to محجوز, where the phone line cannot even confirm it: the desk's own
                // bookings would fall into the call worklist the moment they were moved.
                $keepsConfirmation = $confirmedByTheCentre
                    || (string) ($current['confirmation_state'] ?? 'booked') === 'confirmed';

                // The visit is the same visit. It keeps its id, its reference and the money
                // hanging on it, and only its time changes: a new row would be a cancel and
                // a rebook wearing the word «تأجيل», and the patient's own code would change
                // under him while he was reading it.
                $oldStartsAt = CarbonImmutable::parse((string) $current['starts_at'], 'UTC');
                $oldSlotId = $current['slot_id'] === null ? null : (string) $current['slot_id'];

                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->update([
                        'branch_id' => $destinationBranch,
                        'offering_id' => (string) $offeringRow['id'],
                        'slot_id' => $newSlotId,
                        'starts_at' => $newStartsAt->toDateTimeString(),
                        'ends_at' => $newEndsAt->toDateTimeString(),
                        'duration_minutes' => (int) $newStartsAt->diffInMinutes($newEndsAt),
                        // Same offering: the price the patient agreed to stays. A different
                        // one: the new service's price applies.
                        'price_minor' => $offeringChanged
                            ? (int) $offeringRow['price_minor']
                            : (int) $current['price_minor'],
                        'currency' => $offeringChanged
                            ? (string) $offeringRow['currency']
                            : (string) $current['currency'],
                        'confirmation_state' => $keepsConfirmation ? 'confirmed' : 'booked',
                        'confirmation_owner_user_id' => $keepsConfirmation ? $actorUserId : null,
                        'confirmation_updated_at' => $keepsConfirmation ? $now : null,
                        'confirmation_updated_by_user_id' => $keepsConfirmation ? $actorUserId : null,
                        'updated_at' => $now,
                    ]);

                // The reservation is the same reservation: it moves to the new slot rather
                // than a second one being opened beside it, because a visit holds one slot
                // at a time and the row is unique per appointment.
                $liveReservation = DB::table('appointment_reservations')
                    ->where('provider_id', $providerId)
                    ->where('appointment_id', $appointmentId)
                    ->whereIn('state', CapacityRelease::BLOCKING_STATES)
                    ->orderByDesc('created_at')
                    ->first(['id']);

                if ($liveReservation !== null) {
                    DB::table('appointment_reservations')
                        ->where('provider_id', $providerId)
                        ->where('id', (string) $liveReservation->id)
                        ->update(['slot_id' => $newSlotId, 'updated_at' => $now]);
                } else {
                    DB::table('appointment_reservations')->insert([
                        'id' => (string) Str::uuid(),
                        'provider_id' => $providerId,
                        'appointment_id' => $appointmentId,
                        'slot_id' => $newSlotId,
                        'patient_id' => (string) $current['patient_id'],
                        'requester_user_id' => $actorUserId,
                        'state' => $reservationState,
                        'expires_at' => $expiresAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                // The old slot goes back to the day, unless something else now claims it.
                if ($oldSlotId !== null && $oldSlotId !== $newSlotId) {
                    $stillClaimed = DB::table('appointment_reservations')
                        ->where('provider_id', $providerId)
                        ->where('slot_id', $oldSlotId)
                        ->whereIn('state', CapacityRelease::BLOCKING_STATES)
                        ->exists();

                    if (! $stillClaimed) {
                        DB::table('appointment_slots')
                            ->where('provider_id', $providerId)
                            ->where('id', $oldSlotId)
                            ->where('status', 'held')
                            ->update(['status' => 'open', 'updated_at' => $now]);
                    }
                }

                $occupancy = DB::table('doctor_occupancy_blocks')
                    ->where('provider_id', $providerId)
                    ->where('appointment_id', $appointmentId)
                    ->where('status', 'active')
                    ->orderByDesc('created_at')
                    ->first(['id']);

                if ($occupancy !== null) {
                    // The doctor's day moves with the visit rather than gaining a second
                    // block: one visit, one occupancy.
                    DB::table('doctor_occupancy_blocks')
                        ->where('provider_id', $providerId)
                        ->where('id', (string) $occupancy->id)
                        ->update([
                            'doctor_profile_id' => $doctorId,
                            'occupied_start' => $newStartsAt->toDateTimeString(),
                            'occupied_end' => $newEndsAt->toDateTimeString(),
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('doctor_occupancy_blocks')->insert([
                        'id' => (string) Str::uuid(),
                        'doctor_profile_id' => $doctorId,
                        'provider_id' => $providerId,
                        'appointment_id' => $appointmentId,
                        'occupied_start' => $newStartsAt->toDateTimeString(),
                        'occupied_end' => $newEndsAt->toDateTimeString(),
                        'status' => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $newSlotId)
                    ->update(['status' => 'held', 'updated_at' => $now]);

                if ($offeringChanged) {
                    // A different service is a different amount. The visit keeps its one
                    // obligation - the schema allows exactly one per appointment - so the
                    // row is repriced rather than replaced, and the change is written into
                    // its own history.
                    if ($obligationRow !== null) {
                        DB::table('payment_obligations')
                            ->where('provider_id', $providerId)
                            ->where('id', (string) $obligationRow['id'])
                            ->update([
                                'amount_minor' => (int) $offeringRow['price_minor'],
                                'price_minor' => (int) $offeringRow['price_minor'],
                                'currency' => (string) $offeringRow['currency'],
                                'collection_policy' => (string) $offeringRow['collection_policy'],
                                'payment_method' => (string) $offeringRow['collection_policy'] === 'online_required' ? 'online' : 'cash',
                                'state' => 'unpaid',
                                'updated_at' => $now,
                            ]);

                        DB::table('payment_obligation_status_history')->insert([
                            'id' => (string) Str::uuid(),
                            'provider_id' => $providerId,
                            'obligation_id' => (string) $obligationRow['id'],
                            'from_status' => (string) $obligationRow['state'],
                            'to_status' => 'unpaid',
                            'reason' => 'superseded_by_reschedule',
                            'actor_user_id' => $actorUserId,
                            'actor_role' => $actorRole,
                            'occurred_at' => $now,
                            'correlation_id' => $correlationId,
                            'created_at' => $now,
                        ]);
                    } else {
                        ObligationService::createForAppointment(
                            $providerId,
                            $appointmentId,
                            (int) $offeringRow['price_minor'],
                            (string) $offeringRow['currency'],
                            (string) $offeringRow['collection_policy'],
                            (string) $offeringRow['collection_policy'] === 'online_required' ? 'online' : 'cash',
                            $actorUserId,
                            $correlationId,
                        );
                    }
                }

                // Same service: the obligation already hangs on this visit and follows it.

                // One row for the move, and it names both times: this is the row the
                // patient is read back, and the row the desk sees between two patients.
                $zone = (string) (DB::table('branches')->where('id', $destinationBranch)->value('timezone') ?: 'Africa/Cairo');
                $spoken = 'نُقل الموعد من '
                    .$oldStartsAt->setTimezone($zone)->format('Y-m-d H:i')
                    .' إلى '.$newStartsAt->setTimezone($zone)->format('Y-m-d H:i');

                // The status did not change: the visit is still what it was, at another
                // time. The row therefore says so - from and to are the same state - and
                // the move itself is the sentence, so the log never records a transition
                // that did not happen.
                AppointmentHistory::record(
                    $providerId,
                    $appointmentId,
                    $status,
                    $status,
                    $actorUserId,
                    $actorRole,
                    $spoken,
                    $correlationId,
                    $oldStartsAt->toDateTimeString(),
                    'rescheduled',
                );

                // The old time in a field, not only in a sentence: the patient's card
                // strikes through the time the visit came from, and a sentence is not
                // something a screen can read back.
                app(AuditLog::class)->record(
                    $providerId,
                    $actorUserId,
                    null,
                    'appointment.rescheduled',
                    'appointment',
                    $appointmentId,
                    ['starts_at' => $oldStartsAt->toDateTimeString()],
                    ['starts_at' => $newStartsAt->toDateTimeString()],
                    $destinationBranch,
                );

                if ($keepsConfirmation) {
                    app(AuditLog::class)->record(
                        $providerId,
                        $actorUserId,
                        null,
                        'appointment.confirmation.confirmed',
                        'appointment',
                        $appointmentId,
                        ['confirmation_state' => 'booked'],
                        ['confirmation_state' => 'confirmed'],
                        $destinationBranch,
                    );
                }

                return new BookingResult('rescheduled', $appointmentId, null, false, true, (string) $current['booking_reference']);
            });
        } catch (Throwable $exception) {
            return $this->conflictOrRethrow($exception, $actorUserId, '', '');
        }
    }

    /**
     * Whether the doctor already has as many appointments as their day allows.
     *
     * The day is the branch's local calendar day, the same day the guard row uses,
     * and the count is taken inside the caller's transaction after the guard row is
     * held, so two writers cannot both see room for the last place.
     */
    /**
     * The visit as the centre's own hours see it: refused, or null when it fits.
     *
     * The rule is the door's, not the doctor's week. A visit must start at or after the
     * opening time and end at or before the closing time of one of that day's windows. A
     * day the centre has not described is unknown, not closed, which is what keeps every
     * centre that never filled its week in working exactly as it did before the hours
     * existed.
     */
    private function outsideOpeningHours(
        string $providerId,
        string $branchId,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): ?string {
        $week = OpeningHours::forBranch($providerId, $branchId === '' ? null : $branchId);

        if ($week === []) {
            return null;
        }

        $timezone = BranchTime::timezone($providerId, $branchId);
        $inside = OpeningHours::allows(
            $week,
            $startsAt->setTimezone($timezone),
            $endsAt->setTimezone($timezone),
        );

        return $inside ? null : 'outside_branch_hours';
    }

    private function dailyLimitReached(
        string $providerId,
        string $doctorProfileId,
        string $branchId,
        CarbonImmutable $startsAt,
        ?string $exceptAppointmentId = null,
    ): bool {
        // The number belongs to the day: the day of his week in this branch names its own,
        // and a day that names none falls back to the doctor's own cap. With neither, the
        // day takes whatever its hours hold.
        $timezone = BranchTime::timezone($providerId, $branchId);
        $dayStart = $startsAt->setTimezone($timezone)->startOfDay();

        $limit = app(DayLimit::class)->for($providerId, $doctorProfileId, null, $branchId, (int) $dayStart->dayOfWeek);

        if ($limit === null) {
            return false;
        }

        $counted = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorProfileId)
            ->whereIn('status', self::DAILY_LIMIT_STATUSES)
            // A move frees the place it leaves, so the appointment being moved is
            // never counted against the day it is moving into.
            ->when(
                $exceptAppointmentId !== null,
                fn ($query) => $query->where('id', '!=', $exceptAppointmentId)
            )
            // A day's own number counts this branch's visits: a doctor working in two
            // places has a separate day in each. The doctor's own cap is his everywhere.
            ->when(
                $limit['per_branch'],
                fn ($query) => $query->where('branch_id', $branchId),
            )
            ->where('starts_at', '>=', $dayStart->utc()->toDateTimeString())
            ->where('starts_at', '<', $dayStart->addDay()->utc()->toDateTimeString())
            ->count();

        return $counted >= $limit['limit'];
    }

    /**
     * Why this tenant cannot take a write right now, or `null` when it can.
     *
     * Read inside the caller's transaction, and again under a shared lock after the
     * guard row is held: the provider must be open for business, the branch active and
     * the offering active and inside its effective window. The reason codes are the
     * ones the API returns, so a refusal is explainable without reading the logs.
     */
    private function tenantBlockReason(
        string $providerId,
        string $branchId,
        string $offeringId,
        bool $shared = false,
    ): ?string {
        $providerQuery = DB::table('providers')->where('id', $providerId);

        $provider = ($shared ? $providerQuery->sharedLock() : $providerQuery)->first();

        if ($provider === null) {
            return 'provider_not_found';
        }

        if ((string) ((array) $provider)['status'] !== 'active') {
            return 'provider_not_active';
        }

        $branchQuery = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', $branchId);

        $branch = ($shared ? $branchQuery->sharedLock() : $branchQuery)->first();

        if ($branch === null) {
            return 'branch_not_found';
        }

        if ((string) ((array) $branch)['status'] !== 'active') {
            return 'branch_not_active';
        }

        $offeringQuery = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId);

        $offering = ($shared ? $offeringQuery->sharedLock() : $offeringQuery)->first();

        if ($offering === null) {
            return 'offering_not_found';
        }

        /** @var array<string, mixed> $row */
        $row = (array) $offering;

        if ((string) $row['status'] !== 'active') {
            return 'offering_not_active';
        }

        $now = now();

        if ($row['effective_from'] !== null && CarbonImmutable::parse((string) $row['effective_from']) > $now) {
            return 'offering_not_effective';
        }

        if ($row['effective_to'] !== null && CarbonImmutable::parse((string) $row['effective_to']) <= $now) {
            return 'offering_not_effective';
        }

        return null;
    }

    /**
     * Lock the guard rows that serialize writes for this appointment's doctor and span.
     *
     * @param  array<string, mixed>  $appointment
     */
    private function lockAppointmentGuard(string $providerId, array $appointment): void
    {
        GuardLock::lockInterval(
            (string) $appointment['doctor_profile_id'],
            CarbonImmutable::parse((string) $appointment['starts_at'], 'UTC'),
            CarbonImmutable::parse((string) $appointment['ends_at'], 'UTC'),
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string|null}
     */
    private function initialState(string $bookingMode, string $collectionPolicy): array
    {
        // Approval is retired as a product: a booking is confirmed here and now. The
        // `approval` value stays in the schema for rows written before that decision,
        // and those rows keep their state.
        if ($collectionPolicy === 'online_required') {
            return ['awaiting_payment', 'active_hold', now()->addMinutes(10)->toDateTimeString()];
        }

        return ['confirmed', 'confirmed', null];
    }

    private function assertActorRole(string $actorRole): void
    {
        if (! in_array($actorRole, self::ACTOR_ROLES, true)) {
            throw new InvalidArgumentException('Unknown actor role: '.$actorRole);
        }
    }

    private function conflictOrRethrow(
        Throwable $exception,
        string $actorUserId,
        string $keyHash,
        string $fingerprint,
    ): BookingResult {
        $code = DatabaseErrors::driverCode($exception);

        if ($code === DatabaseErrors::DUPLICATE_ENTRY) {
            // The unique key on the idempotency record fired: another request with
            // the same key committed first, so replay its result.
            $replay = $keyHash === '' ? null : $this->findIdempotentResult($actorUserId, $keyHash, $fingerprint);

            if ($replay !== null) {
                return $replay;
            }

            return new BookingResult('slot_unavailable', null, 'slot_already_reserved');
        }

        $reason = match ($code) {
            DatabaseErrors::LOCK_WAIT_TIMEOUT => 'lock_wait_timeout',
            DatabaseErrors::DEADLOCK => 'deadlock',
            default => null,
        };

        if ($reason !== null) {
            // The client gets words it can act on; the log keeps which of the two it
            // was, because "someone else got there first" and a deadlock are the same
            // answer to a patient and different answers to whoever runs the clinic.
            Log::info('booking lost a lock race', [
                'reason' => $reason,
                'driver_code' => $code,
                'actor' => $actorUserId,
            ]);

            return new BookingResult('conflict', null, $reason);
        }

        throw $exception;
    }

    private function findIdempotentResult(string $actorUserId, string $keyHash, string $fingerprint): ?BookingResult
    {
        $record = DB::table('booking_idempotency_records')
            ->where('actor_user_id', $actorUserId)
            ->where('operation', self::OPERATION)
            ->where('key_hash', $keyHash)
            // A key is only a replay while its record is alive; past that the client
            // may use it again.
            ->where('expires_at', '>', now())
            ->first();

        if ($record === null) {
            return null;
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;

        if (! hash_equals((string) $row['request_fingerprint'], $fingerprint)) {
            return new BookingResult('conflict', null, 'idempotency_key_reused_with_different_payload');
        }

        $appointmentId = $row['result_reference'] === null ? null : (string) $row['result_reference'];
        $reference = $appointmentId === null
            ? null
            : DB::table('appointments')->where('id', $appointmentId)->value('booking_reference');

        return new BookingResult(
            (string) $row['result_status'],
            $appointmentId,
            null,
            true,
            false,
            is_string($reference) ? $reference : null,
        );
    }

    /** The service's name as the catalogue has it right now, or null when it is gone. */
    /**
     * The length the published rule for this slot's weekday names, if it names one.
     *
     * The rule is read through the published schedule the slot came from, in the
     * schedule's own timezone, because "Wednesday" is the clinic's Wednesday and not the
     * UTC Wednesday the instant happens to fall on.
     */
    private function ruleDurationFor(string $providerId, string $offeringId, CarbonImmutable $startsAt): ?int
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        if ($offering === null) {
            return null;
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        $row = DoctorWeekScope::published(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            (string) ($offeringRow['branch_id'] ?? ''),
        );

        if ($row === null) {
            return null;
        }

        $weekday = $startsAt->setTimezone((string) ($row['timezone'] ?? 'Africa/Cairo'))->dayOfWeek;

        $minutes = DB::table('doctor_schedule_rules')
            ->where('provider_id', $providerId)
            ->where('schedule_id', (string) $row['id'])
            ->where('weekday', $weekday)
            ->orderBy('local_start')
            ->value('duration_minutes');

        return $minutes === null ? null : (int) $minutes;
    }

    private function serviceSnapshot(string $providerId, string $offeringId): ?string
    {
        $name = DB::table('doctor_service_branches as o')
            ->join('provider_services as s', function ($join): void {
                $join->on('s.id', '=', 'o.provider_service_id')->on('s.provider_id', '=', 'o.provider_id');
            })
            ->where('o.provider_id', $providerId)
            ->where('o.id', $offeringId)
            ->value('s.name_ar');

        return $name === null ? null : (string) $name;
    }

    /** The category the service sat in at that moment, or null when it has none. */
    private function categorySnapshot(string $providerId, string $offeringId): ?string
    {
        $name = DB::table('doctor_service_branches as o')
            ->join('provider_services as s', function ($join): void {
                $join->on('s.id', '=', 'o.provider_service_id')->on('s.provider_id', '=', 'o.provider_id');
            })
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->where('o.provider_id', $providerId)
            ->where('o.id', $offeringId)
            ->value('c.name');

        return $name === null ? null : (string) $name;
    }
}
