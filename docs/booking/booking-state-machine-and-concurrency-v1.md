# ClinicFlow — Booking State Machine and Concurrency Plan v1

**Status:** Design specification and test plan; no MySQL 8.4/InnoDB prototype has been run yet.  
**Source of truth:** MySQL 8.4/InnoDB transaction + row locks + constraints. Redis/cache is never authoritative for capacity.

## 1. Distinguish the lifecycles

Do not collapse these into one status field:
- **Appointment:** business lifecycle visible to patient/provider.
- **Reservation:** capacity claim with expiry and consumption semantics.
- **Payment obligation:** amount due and collection lifecycle.
- **Payment attempt:** one gateway interaction.
- **Doctor occupancy:** cross-slot time-range guard for capacity-one resources.

## 2. Reservation states

| State | Capacity blocking? | Terminal? | Meaning |
|---|---:|---:|---|
| active_hold | Yes, until expiry | No | Temporary claim while patient completes a step such as online payment |
| active_approval_request | Yes, until approval deadline | No | Waiting for clinic decision |
| confirmed | Yes for future occupancy | No | Capacity committed to appointment |
| released | No | Yes | Explicitly released by cancellation/rejection/replacement |
| expired | No | Yes | Deadline passed and expiry processed |
| completed | No for future availability | Yes | Historical visit occupancy ended |

A confirmed appointment in the past remains historical; it is not counted as future bookable capacity. Do not use a generic “consumed” state unless its exact capacity meaning is defined.

## 3. Appointment states

Proposed initial state set:
- `pending_approval`: clinic decision required.
- `awaiting_payment`: online payment required and reservation remains valid.
- `confirmed`: booking confirmed.
- `checked_in`: patient arrived.
- `in_progress`: encounter started.
- `completed`: visit ended.
- `rejected`: clinic declined request.
- `cancelled_by_patient`, `cancelled_by_provider`, `cancelled_by_platform`: cancellation actor retained explicitly.
- `no_show`: patient did not attend.
- `expired`: booking request/reservation expired before confirmation.

These may be represented as a smaller status + cancellation actor/reason if the final reporting model requires it; transitions must remain explicit and auditable.

### Appointment transition table

| From | To | Actor / condition |
|---|---|---|
| created/requested | pending_approval | Offering booking mode is approval |
| created/requested | awaiting_payment | Instant mode but online payment not yet verified |
| created/requested | confirmed | Instant mode and all required conditions already satisfied (e.g. pay-at-clinic permitted) |
| pending_approval | confirmed | Authorized provider approver |
| pending_approval | rejected | Authorized provider approver |
| pending_approval | expired | Approval deadline elapsed |
| awaiting_payment | confirmed | Verified successful payment while reservation is valid |
| awaiting_payment | expired | Reservation expired before verified success |
| confirmed | checked_in | Authorized clinic employee or approved check-in mechanism |
| checked_in | in_progress | Treating doctor / authorized clinical workflow |
| in_progress | completed | Treating doctor / clinical workflow |
| confirmed | cancelled_* | Actor allowed by cancellation policy |
| checked_in | cancelled_* | Only explicit exception policy |
| confirmed | no_show | Authorized staff after configured grace period |
| any nonterminal | cancelled_by_platform | Restricted support workflow with reason and audit |

Invalid transitions fail closed. Rejection, cancellation, and expiry release capacity in the same transaction that records the transition.

## 4. Payment is independent

Payment obligation states (initial proposal):
- `unpaid`
- `partially_paid`
- `paid`
- `waived`
- `partially_refunded`
- `refunded`
- `disputed`

Do not derive appointment status from payment status or vice versa. For online-required booking, verified payment is a prerequisite to confirmation. For pay-at-clinic, an appointment may be confirmed while the obligation remains unpaid. For either, persist the selected method and policy snapshot.

A gateway attempt has its own lifecycle: created → pending/processing → succeeded/failed/cancelled/expired/unknown. “Unknown” means the system could not establish the gateway outcome; it is not equivalent to failed. Reconciliation resolves ambiguity.

## 5. Atomic booking protocol

All booking writers must call the same domain operation:
- Patient booking.
- Booking employee booking.
- Doctor booking.
- Provider approval.
- Reschedule.
- Waitlist promotion.
- Payment-success confirmation.
- Authorized administrative override.

### Slot booking transaction

1. Validate request and authorization before entering the critical section.
2. Compute stable idempotency scope: authenticated actor + operation + hash(client key); compute canonical request fingerprint.
3. Begin transaction.
4. Lock idempotency record/key scope; return original result if same fingerprint; reject if fingerprint differs.
5. Lock slot row using `SELECT ... FOR UPDATE`.
6. Re-evaluate slot state, schedule boundaries, service configuration, and provider/branch consistency from database state.
7. Expire stale active holds/approval requests for that slot under the same lock.
8. Count active blocking reservations (or update one authoritative counter transactionally; never mix strategies).
9. Acquire doctor time-range occupancy for capacity-one resources.
10. Insert reservation, appointment, initial histories, payment obligation snapshot, and idempotency result as applicable.
11. Insert outbox event(s) in the same transaction.
12. Commit.
13. Workers send notifications / create external payment sessions after commit.

No payment gateway, SMS, email, push, or other network call inside the DB transaction.

### Critical unresolved implementation choice

The v2 design allows either deriving active reservation count under lock or a single transactionally maintained counter. **This project should initially prefer deriving count under the locked slot row** for correctness and simpler invariants. Benchmark before introducing a counter. If later required, a counter needs one writer, reconciliation, and invariant tests.

## 6. Doctor overlap protection

A slot lock prevents overselling one slot, but not booking two different overlapping slots for the same doctor.

For capacity-one doctor occupancy, prototype a dedicated `doctor_time_reservations` table with MySQL 8.4/InnoDB doctor/date guard rows locked with SELECT ... FOR UPDATE in deterministic order, then indexed half-open interval overlap queries over active occupancy rows. Use generated nullable columns plus unique indexes for conditional active-slot uniqueness; Use MySQL 8.4/InnoDB guard rows and generated nullable columns with unique indexes for conditional active-slot uniqueness. Do not rely on application “check then insert” alone.

For group sessions, use a session/resource capacity model; do not apply capacity-one exclusion to group capacity.

## 7. Reschedule protocol

- Lock old and new slot/resource rows in deterministic sorted order to avoid deadlocks.
- Validate new availability and doctor occupancy.
- Reserve new capacity before releasing old capacity inside the same transaction.
- Create a new appointment version/lineage record; do not overwrite historical schedule facts.
- Record both histories and an outbox event.
- If any operation fails, roll back all changes.
- Payment difference/refund/extra charge is a separate payment workflow and must not hold the booking transaction open.

## 8. Expiry and late payment

- Expiry is evaluated using database time, not client clocks.
- Expire only rows whose deadline has passed and whose state is still blocking.
- Expiry operation and booking operation serialize through the same slot lock.
- If a gateway reports success after reservation expiry, do not re-acquire capacity silently. Create reconciliation case and follow explicit refund/manual-exception policy.
- A webhook replay must return the prior outcome and must not create a second payment transaction or appointment transition.

## 9. Concurrency test plan

These tests require a real MySQL 8.4/InnoDB instance on the selected major version; SQLite is not an acceptable substitute for InnoDB row-lock and generated-column uniqueness behavior.

| Test | Parallel actors / setup | Expected invariant |
|---|---|---|
| Slot oversell | N simultaneous requests for capacity 1 | Exactly one blocking reservation |
| Capacity N | M concurrent requests for capacity N | At most N blocking reservations |
| Same idempotency retry | Same actor/key/fingerprint concurrently | One appointment; same result returned |
| Idempotency body mismatch | Same actor/key, different fingerprint | Conflict; no second appointment |
| Different users same slot | Concurrent requests | Capacity never exceeded |
| Two slots overlap same doctor | Different slot rows, overlapping ranges | At most one capacity-one occupancy |
| Different branches overlap | Same doctor, separate providers/branches, overlapping time | Rejected unless explicit concurrency policy allows |
| Expiry vs booking race | Expiry worker and new booking race on same slot | No double allocation; one serial outcome |
| Approval vs expiry race | Clinic approval and expiry race | Exactly one terminal result |
| Cancellation vs new booking | Cancellation release and new booking race | Capacity reclaimed once; never negative/oversold |
| Reschedule swap | Two concurrent reschedules with reversed old/new resources | No deadlock or partial move; deterministic lock order |
| Payment success vs expiry | Gateway success races expiry | No silent overbooking; reconcile late success |
| Webhook duplicate | Same event delivered repeatedly | One financial effect and one state transition |
| Waitlist promotion vs patient booking | Competing capacity claims | One winner under same slot lock |
| Admin override | Override races with ordinary booking | Still obeys capacity and occupancy invariant |

## 10. Test instrumentation and acceptance

For every concurrency test, record:
- MySQL 8.4/InnoDB version and isolation level.
- Number of worker connections/processes.
- Test seed and exact slot/doctor capacity.
- Transaction outcome per worker.
- Final count of blocking reservations and doctor occupancy rows.
- Deadlocks, serialization failures, unique-key violations and doctor-overlap guard conflicts.
- Query plan and lock wait observations for representative contention.

Acceptance criteria:
1. No test produces more blocking reservations than capacity.
2. No capacity-one doctor has overlapping blocking occupancy.
3. Retries are idempotent; mismatched reuse is rejected.
4. No partial reschedule or split state after rollback.
5. Duplicate webhooks create no duplicate financial effects.
6. All terminal transitions have exactly one history record per accepted transition.
7. No external network call occurs inside the critical booking transaction.

## 11. Prototype gate before migrations

Implement a disposable MySQL 8.4/InnoDB prototype only after selecting the MySQL 8.4/InnoDB major version. Validate:
- `SELECT FOR UPDATE` serialization.
- Expiry under slot lock.
- doctor/date guard-row locking and indexed interval overlap enforcement and exact status/blocking-row lifecycle.
- Deterministic multi-row lock order for reschedule.
- Isolation-level behavior and retry policy for deadlocks/serialization failures.

**Current evidence status:** design/test plan only. No concurrency test has been executed and no claim of race-safety is made until the prototype and automated tests pass.