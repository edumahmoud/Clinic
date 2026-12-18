# Final review for GLM

Review target: `main` at the merge commit that brought in the marketplace, staff,
medical record, notifications and reports (153 tests, 595 assertions, CI green on
MySQL 8.4). Everything below is real code in this repository; the decision ids point
at `docs/execution/DECISIONS.md`, the API shape at `docs/execution/API_CONTRACT.md`.

What I want from the review, in order: a correctness bug, a missing invariant the
database should hold, a place where two requests can disagree, or a decision that
needs the owner. Style is `pint` and static analysis is `phpstan`; both are green and
not worth your time.

## Review points, highest risk first

1. **Money and the ledger.** `app/Payments/ObligationService.php`,
   `database/migrations/2026_12_18_000012_create_payment_tables.php`. The obligation
   state is derived from the ledger on every write; the ledger refuses UPDATE and
   DELETE through triggers; refunds may not exceed what was paid (P7-01..P7-04).
   Check: can two concurrent payments on one obligation produce a wrong state, or a
   state that disagrees with the sum of the ledger?
2. **Booking concurrency.** `app/Booking/BookingService.php`, `app/Booking/GuardLock.php`,
   `app/Booking/CapacityRelease.php`. Writers serialize on a per-doctor, per-service-date
   guard row taken in a deterministic order before anything is read; a lock wait or a
   deadlock comes back as a 409 conflict, never a 500 (P5-01, P5-02). Check the lock
   order and the re-read under the lock, especially for a reschedule that touches two
   dates.
3. **Tenancy.** Every provider-owned table carries `provider_id` and reaches its parents
   through composite foreign keys. Check that no query in `app/` can be reached without
   the provider id in the WHERE clause, and that the gates (`provider_access`,
   `provider.staff`, `provider.reports`) cannot be bypassed by a route parameter.
4. **Idempotency.** `booking_idempotency_records` stores a hash of the key plus a
   fingerprint of the request: the same key with the same payload replays, the same key
   with a different payload is refused. The same pattern guards the payment ledger.
   Check the replay paths for cancel and reschedule.
5. **The clinical note.** `app/Medical/MedicalRecords.php`,
   `database/migrations/2026_12_18_000015_create_medical_records_table.php`. Rows are
   immutable, a correction is a new row pointing at the one it corrects, triggers
   enforce the appointment's doctor and patient and refuse UPDATE/DELETE, and one
   original record per appointment is enforced by a generated column (P10-01..P10-05).
6. **The outbox.** `app/Notifications/Outbox.php`, `OutboxDispatcher.php`. The event is
   written in the domain transaction with its recipients resolved at that moment;
   `outbox:dispatch` materializes in-app notifications idempotently through
   `(user_id, outbox_event_id)` (P11-01..P11-05). Check what happens when the dispatcher
   dies mid-sweep, and whether any event can be lost or delivered twice.
7. **Reports.** `app/Reports/ProviderReports.php`. One grouped query per report, grouped
   by UTC hour and re-bucketed into the branch's local day in PHP (P12-06). Check the
   conversion, the widened SQL window, and that no two currencies can be added together.
8. **Booking reference.** `app/Booking/BookingReference.php`: `CF-` plus six characters
   from an alphabet with no I, O, 0 or 1, unique index in the database. Check the
   collision path.
9. **Schema choices that stand in for missing features.** Conditional uniqueness through
   generated columns with a sentinel UUID (MySQL has no partial indexes), and capability
   lists enforced by CHECK constraints that every new capability has to alter.
10. **Authorization matrix conformance.** `docs/security/authorization-matrix-v1.md`
    against the gates: no self-granting, the last supervisor is protected, a `staff`
    delegate cannot widen its authority or remove its administrator, staff have no
    default clinical access (P9-01..P9-07, P10-04).

## The ten I want a second opinion on

1. **Obligation state derived from the ledger** (P7-02). Correctness is easy to argue;
   the cost is a recomputation on every write. Is derive-on-write the right trade, or
   should the state be a stored counter guarded by the same row lock?
2. **Booking reference collisions.** The reference is random and the database enforces
   uniqueness, but I do not retry on a duplicate: a collision would surface as a
   conflict to the patient. Is a retry loop the right fix, or a longer reference?
3. **Conditional uniqueness via a generated `branch_scope_key`** with a sentinel UUID
   for "provider-wide". It works; is it the clearest way to express the rule in MySQL
   8.4, or is a separate scope table better?
4. **The last-supervisor invariant** (P9-03) is enforced in application code under a row
   lock. Two concurrent demotions of two different supervisors: does the lock actually
   serialize them, or can both see the other as "still there"?
5. **The outbox has no retry policy, backoff or dead-letter queue.** A row that fails
   keeps `last_error` and stays pending. Acceptable for in-app delivery; is it acceptable
   as the seam for email and SMS later?
6. **Notification recipients** (P11-03): the patient for their own appointment, the desk
   for patient-initiated changes and no-shows. Approved by the owner as built, but it is
   a product rule worth a second read.
7. **Reports group by UTC hour then convert in PHP** (P12-06). Egypt observes daylight
   saving again; a range that straddles a transition is converted hour by hour, so it
   should be exact. Check the widened window and the boundary at 23:30/00:30.
8. **The clinical note has no editing window and no co-signature.** Only the author
   corrects, at any time, and a supervisor cannot write or correct (P10-02, P10-03). That
   is the owner's decision; I want a clinical/legal read on it.
9. **Idempotency records expire after 90 days** and only the hash is stored. A replay
   after expiry books a second appointment. Is that acceptable, or should the record
   live as long as the appointment?
10. **Sanctum runs in both modes** (SPA session cookie and personal access tokens) with
    no token abilities or scopes. Every token is the whole account. Is that the right
    shape for the mobile client before launch?

## Where the answers live

- Decisions and their reasons: `docs/execution/DECISIONS.md` (P3-xx through P12-xx, and
  the answered questions Q-06..Q-12).
- API shape: `docs/execution/API_CONTRACT.md`.
- Phase notes: `docs/execution/PHASE_1..PHASE_12`.
- Still open with the owner: `Q-01` (`provider_type` has no CHECK), the notification
  channel, the refund policy on a cross-offering reschedule, and the launch gates
  G-01..G-07 in `docs/execution/OPEN_GATES.md`.
