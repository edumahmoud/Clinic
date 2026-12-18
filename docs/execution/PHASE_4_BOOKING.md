# Phase 4 — Atomic booking and the booking lifecycle

Scope of this phase: the booking service, the rest of the appointment lifecycle
(expiry, cancellation, reschedule), and the concurrency tests that prove the lock
order holds on MySQL 8.4. No HTTP endpoints were added; the services are the units
a controller will call once the API surface is agreed.

Files:

| File | Purpose |
| --- | --- |
| `app/Booking/BookingService.php` | The one write path: book, cancel, reschedule |
| `app/Booking/BookingResult.php` | Typed outcome, maps to 201 / 200 / 409 |
| `app/Booking/GuardLock.php` | Locks the doctor/date guard rows in one fixed order |
| `app/Booking/CapacityRelease.php` | Gives reservation, occupancy and slot back in one place |
| `app/Booking/HoldExpiry.php` | Releases holds whose deadline has passed |
| `app/Booking/AppointmentHistory.php` | Appends the transition record |
| `app/Booking/BranchTime.php` | The branch timezone that decides the service date |
| `app/Booking/DatabaseErrors.php` | Reads the MySQL error number out of a failed write |
| `app/Console/Commands/ReleaseExpiredHolds.php` | `bookings:release-expired-holds` |
| `database/migrations/2026_12_18_000008_create_booking_idempotency_records_table.php` | Idempotency records |
| `database/migrations/2026_12_18_000009_create_appointment_status_history_table.php` | Append-only transition history |
| `tests/Concurrency/AtomicBookingTest.php` | Race, replay and key-reuse tests |
| `tests/Concurrency/BookingLifecycleTest.php` | Expiry, cancel and reschedule tests |
| `tests/Support/ConcurrencyFixtures.php` | A second connection and the rows it must be able to see |

## Lock order

Every write runs in one transaction and takes the doctor guard row before it reads
anything it then relies on:

1. **Idempotency lookup** (booking only, outside the transaction). A known key with
   the same payload returns the stored result; a known key with a different payload
   is refused before any lock is taken.
2. **Guard rows.** `doctor_schedule_guards` is keyed by
   `(doctor_profile_id, service_date)`. `GuardLock::lock()` inserts a missing row
   (`insertOrIgnore`) and takes it with `SELECT ... FOR UPDATE`, and it always sorts
   the keys first. Every writer for that doctor and date queues here.
3. **Re-read under the lock**: slot status, live reservations, doctor occupancy.
4. **Write**: appointment, reservation, occupancy block, slot flip, status history,
   idempotency record.

A reschedule touches two service dates, so it takes two guard rows: the old date and
the new date, both sorted by the same key. Two reschedules that cross each other
(A→B and B→A) therefore take the rows in the same order and wait instead of
deadlocking. The expiry sweep and cancellation take one row each, in the same order,
so a cancellation and a booking for the same doctor and date cannot interleave
either.

## Why the key is hashed, and why the payload is fingerprinted

The raw idempotency key is never stored. It is hashed with SHA-256 into
`booking_idempotency_records.key_hash`, unique per
`(actor_user_id, operation, key_hash)`. Alongside it sits `request_fingerprint`,
the SHA-256 of `provider | slot | patient`.

Same key and same fingerprint: the original result comes back with
`replayed = true` and a 200. Same key and a different fingerprint: a client bug, not
a booking, so it returns
`conflict / idempotency_key_reused_with_different_payload` and writes nothing. A
duplicate-key error on the idempotency record means a concurrent request with the
same key committed first, so that record is replayed.

## Expiry sweep

`php artisan bookings:release-expired-holds` (scheduled every minute in
`routes/console.php`) selects reservations in `active_hold` or
`active_approval_request` whose `expires_at` has passed, and handles each one in its
own transaction: guard row first, then the reservation `FOR UPDATE`, then a re-read
of both the reservation and the appointment before anything is written.

That re-read is what makes the sweep idempotent and safe to run twice: the second
run finds the state already moved and skips. It is also what makes it safe against a
payment confirming the same booking at the same moment, because both go through the
same guard row.

Expiry writes: reservation → `expired`, occupancy block → `released`, appointment →
`expired`, the slot back to `open` (only when no other blocking reservation claims
it), and one history row with `actor_role = system` and reason
`reservation_expired`. The reservation is what records why the capacity came back;
the occupancy block only records that the doctor is no longer held.

The deadline is compared against the application clock in UTC, which is the clock
that wrote `expires_at`; the MySQL session timezone is pinned to `+00:00` in
`config/database.php`, so database time and application time are the same clock. No
client clock is involved.

## Cancellation

`BookingService::cancel()` records the actor in the status itself
(`cancelled_by_patient`, `cancelled_by_provider`, `cancelled_by_platform`) and
appends a history row carrying the user, the role, the reason and the time. Capacity
is released in the same transaction. Cancelling twice is not an error: the second
call returns the first outcome with `replayed = true`.

## Reschedule

`BookingService::reschedule()` creates a new appointment that points at the old one
through `rescheduled_from_id`, reserves the new capacity, and only then releases the
old capacity, all in one transaction. The old appointment keeps its own row and its
own history as `rescheduled`, so the lineage survives and reporting never sees a
moved appointment as a cancellation.

Refusals: `reschedule_across_offerings`, `reschedule_across_doctors` (a different
doctor is a new booking, not a move), `reschedule_same_slot`, `slot_not_open`,
`slot_already_reserved`, `doctor_busy`, `appointment_not_cancellable`.

## Status history

`appointment_status_history` is append-only, and the server enforces it: `BEFORE
UPDATE` and `BEFORE DELETE` triggers raise `SQLSTATE 45000`, so a history row cannot
be rewritten even from a console. Every accepted transition writes exactly one row
in the same transaction that moves the appointment.

## Refusal vocabulary (all 409)

| `reason` | Meaning |
| --- | --- |
| `slot_not_found` | The slot does not exist for this provider |
| `offering_not_found` | The offering behind the slot is gone |
| `slot_not_open` | The slot is held, booked or closed |
| `slot_already_reserved` | A live reservation already owns the slot |
| `doctor_busy` | An occupancy block overlaps the requested window |
| `lock_wait_timeout` | A guard row was held too long (MySQL 1205) |
| `deadlock` | MySQL rolled the transaction back (1213) |
| `idempotency_key_reused_with_different_payload` | Same key, different request |
| `appointment_not_found` | No such appointment for this provider |
| `appointment_not_cancellable` | The appointment is already terminal |
| `reschedule_across_doctors` | The new slot belongs to another doctor |
| `reschedule_across_booking_modes` | The new service has a different booking mode |
| `obligation_settled` | Money was already taken for the old service; a human decides the refund |
| `reschedule_same_slot` | The appointment is already on that slot |

The loser of a race gets a 409 with a reason, never a raw exception and never a 500.
Only unexpected database errors are re-thrown.

One detail worth knowing: `DB::transaction` converts a lock wait timeout or a
deadlock into `Illuminate\Database\DeadlockException`, which keeps the driver message
but drops the MySQL error number. `DatabaseErrors` reads the number back from that
message, so both reach the caller as ordinary conflict results.

## What the tests prove

`tests/Concurrency/AtomicBookingTest.php`:

- an instant, pay-at-clinic booking is `confirmed` and writes exactly one
  appointment, one occupancy block and flips the slot to `held`;
- the same idempotency key twice returns the same appointment id;
- the same key with a different payload is refused and writes nothing;
- a second booking of the same slot by another patient is refused with 409;
- a second connection holding the guard row makes the booking return
  `conflict / lock_wait_timeout` with nothing written, and the same booking succeeds
  once that connection rolls back.

`tests/Concurrency/BookingLifecycleTest.php`:

- an expired hold is released by the command: appointment, reservation and occupancy
  become `expired`, the slot returns to `open`, and another patient can book it;
- running the sweep twice writes one history row and releases once;
- cancelling releases the slot and records who cancelled, when, and why; a second
  identical cancel replays; the freed slot is bookable again;
- a reschedule moves the appointment, frees the old slot, holds the new one, and
  keeps the lineage through `rescheduled_from_id`;
- a reschedule onto a slot someone else holds is refused and nothing moves;
- a reschedule that crosses a guard row held by another session returns
  `lock_wait_timeout`, not `deadlock`, and leaves no partial move behind;
- the sweep is registered with the scheduler;
- the history table refuses an update.

The guard-row tests seed their fixtures through a second PDO connection because
those rows must be committed to be visible to another session. `ConcurrencyFixtures`
removes them in `tearDown`, after the framework rolls its transaction back, so
nothing leaks into later tests.

## Decisions recorded here (approved by the owner, 18 December 2026)

| # | Decision | Why |
|---|---|---|
| P4-01 | `rescheduled` is the terminal status of the appointment a reschedule replaces, added to the `appointments` check constraint | the state machine lists no reschedule status, but the replaced appointment must be terminal and must not read as a cancellation; the dictionary keeps `rescheduled_from` for lineage |
| P4-02 | History carries `actor_role` (`patient` / `provider` / `platform` / `system`) next to `actor_user_id` | the expiry sweep has no user, and a cancellation's actor has to stay explicit even when the account is later deleted |
| P4-03 | The history table is append-only through database triggers | acceptance criterion 6 of the booking state machine asks for exactly one history record per accepted transition; a row that can be edited cannot prove that |
| P4-04 | Expiry compares `expires_at` against the application clock in UTC, with the MySQL session timezone pinned to `+00:00` | `expires_at` is written by the application in UTC; comparing it against a differently configured server clock would expire holds early or late |
| P4-05 | A reschedule may not change the doctor, and may change the offering only while the old obligation is still unpaid (see P7-04) | moving to another doctor changes who was agreed, so it is a new booking; moving to another service of the same doctor is allowed and re-prices, because the owner set that rule in Phase 7 |

## Not in this phase

- HTTP endpoints and request validation for booking, cancel and reschedule.
- Payment obligation snapshot on booking, and the payment-driven transitions
  (`awaiting_payment` → `confirmed`).
- Outbox events and notifications for transitions.
- Waitlist promotion, approval workflow, no-show and completion transitions.

## Running it locally

```
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan test --filter='AtomicBookingTest|BookingLifecycleTest'
php artisan bookings:release-expired-holds   # or: php artisan schedule:work
```
