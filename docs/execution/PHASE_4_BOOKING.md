# Phase 4 — Atomic booking

Scope of this phase: the booking service and its concurrency tests. No HTTP
endpoints were added; the service is the unit that a controller will call once
the API surface is agreed.

Files:

| File | Purpose |
| --- | --- |
| `app/Booking/BookingService.php` | The one write path for a booking |
| `app/Booking/BookingResult.php` | Typed outcome, maps to 201 / 200 / 409 |
| `database/migrations/2026_12_18_000008_create_booking_idempotency_records_table.php` | Idempotency records |
| `tests/Concurrency/AtomicBookingTest.php` | Race, replay and key-reuse tests on MySQL 8.4 |

## Lock order

Everything happens in one transaction, in this order:

1. **Idempotency lookup** (outside the transaction). A known key with the same
   payload returns the stored result; a known key with a different payload is
   refused before any lock is taken.
2. **Guard row.** `doctor_schedule_guards` is keyed by
   `(doctor_profile_id, service_date)`. The service inserts the row if it is
   missing (`insertOrIgnore`) and then takes it with `SELECT ... FOR UPDATE`.
   Every writer for that doctor and that date queues here, so the overlap checks
   below cannot race. The guard row is never deleted: it is the mutex, not data.
3. **Re-read the slot** under the lock: it must still be `open`.
4. **Live reservation check**: no reservation in `active_hold`,
   `active_approval_request` or `confirmed` for the slot.
5. **Doctor occupancy check**: no `active` occupancy block overlapping
   `[starts_at, ends_at)`.
6. **Writes**: appointment, reservation, occupancy block, slot flipped to
   `held`, idempotency record.

The order is fixed for every writer, so two bookings of the same doctor and date
serialise instead of deadlocking. A different doctor is a different guard row and
proceeds in parallel.

## Why the key is hashed, and why the payload is fingerprinted

The raw idempotency key is never stored. It is hashed with SHA-256 and stored in
`booking_idempotency_records.key_hash`, unique per
`(actor_user_id, operation, key_hash)`. The client's key never lands in a table,
a log or a backup in readable form.

Alongside it the service stores `request_fingerprint` — SHA-256 of
`provider | slot | patient`. Replaying the same key with the same fingerprint
returns the original result with `replayed = true` and a 200. Replaying the same
key with a different fingerprint is a client bug, not a booking: it returns
`conflict / idempotency_key_reused_with_different_payload` and writes nothing.

A duplicate-key error (1062) on the idempotency record means a concurrent request
with the same key committed first; the service replays that record instead of
failing.

## Refusal vocabulary (all 409)

| `reason` | Meaning |
| --- | --- |
| `slot_not_found` | The slot does not exist for this provider |
| `offering_not_found` | The offering behind the slot is gone |
| `slot_not_open` | The slot is held, booked or closed |
| `slot_already_reserved` | A live reservation already owns the slot |
| `doctor_busy` | An occupancy block overlaps the requested window |
| `lock_wait_timeout` | The guard row was held too long (MySQL 1205) |
| `deadlock` | MySQL rolled the transaction back (1213) |
| `idempotency_key_reused_with_different_payload` | Same key, different request |

The loser of a race gets a 409 with a reason, never a raw exception and never a
500. Only unexpected database errors are re-thrown.

One detail worth knowing: `DB::transaction` converts a lock wait timeout or a
deadlock into `Illuminate\Database\DeadlockException`, which keeps the driver
message but drops the MySQL error number. The service reads the number back from
that message, so `lock_wait_timeout` and `deadlock` reach the caller as ordinary
conflict results instead of escaping as exceptions.

## What the tests prove

`tests/Concurrency/AtomicBookingTest.php` runs against the live MySQL 8.4
instance, no mocks:

- an instant, pay-at-clinic booking is `confirmed` and writes exactly one
  appointment, one occupancy block and flips the slot to `held`;
- the same idempotency key twice returns the same appointment id and does not
  create a second appointment;
- the same key with a different payload is refused and writes nothing;
- a second booking of the same slot by another patient is refused with 409;
- a second PDO connection that holds the guard row for the date makes the
  booking return `conflict / lock_wait_timeout` with zero appointments written,
  and the same booking succeeds once that connection rolls back. The test sets
  `innodb_lock_wait_timeout = 1` on its own session so the race resolves in a
  second instead of the 50-second default.

The guard-row test seeds its fixtures through the second connection because the
rows must be committed to be visible to another session. Those rows are removed
in `tearDown`, after the framework rolls its transaction back, so nothing leaks
into later tests.

## Not in this phase

- HTTP endpoints and request validation for booking (waiting on the API contract).
- Expiry sweep for `active_hold` reservations: the reservation carries
  `expires_at`, and nothing yet releases a slot when it passes.
- Reschedule and cancel paths.

## Running it locally

```
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan test --filter=AtomicBookingTest
```
