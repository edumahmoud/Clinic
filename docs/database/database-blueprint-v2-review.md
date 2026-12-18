# ClinicFlow — Database Blueprint v2 Design Corrections

**Decision baseline:** Egypt-first; Laravel + MySQL 8.4 LTS / InnoDB; web + one Flutter app for all roles.  
**Approved product decisions:** instant and approval booking; online and in-clinic payment; hybrid medical record.  
**Status:** Revised logical design proposal. Not executable migrations.

This document supersedes ambiguous v1 guidance where stated below. The normative physical implementation is `physical-database-design-v2.md`; use this v2 correction set for the next ERD and migration specification.

## 1. Booking: one capacity authority

**Physical type conventions:** UUID identifiers are stored as `CHAR(36) CHARACTER SET ascii COLLATE ascii_bin` unless a separately documented `BINARY(16)` strategy is approved; instants are `DATETIME(6)` in UTC; JSON metadata uses MySQL `JSON`; money uses integer minor units (`BIGINT`) plus ISO currency. All transactional tables use InnoDB.

### 1.1 Required entities

**appointment_slots**
- `id CHAR(36) ASCII/binary-collation PK`
- `doctor_id CHAR(36) NOT NULL`
- `provider_id CHAR(36) NOT NULL`
- `branch_id CHAR(36) NOT NULL`
- `doctor_service_id CHAR(36) NOT NULL`
- `starts_at DATETIME(6) UTC NOT NULL`
- `ends_at DATETIME(6) UTC NOT NULL`
- `capacity integer NOT NULL CHECK (capacity > 0)`
- `status slot_status NOT NULL`
- `created_at, updated_at DATETIME(6) UTC NOT NULL`
- Composite unique key `(id, doctor_id, provider_id, branch_id)` to support consistency FKs where appropriate.

Do not use a client-writable `booked_count` as the source of truth. Prefer deriving occupied capacity from active reservations under the locked slot, or maintain a transactionally updated counter with a reconciliation invariant and no alternate write path. The selected implementation must be singular and documented.

**appointment_reservations**
- `id CHAR(36) ASCII/binary-collation PK`
- `slot_id CHAR(36) NOT NULL FK appointment_slots.id`
- `patient_id CHAR(36) NOT NULL FK patients.id`
- `requested_by_user_id CHAR(36) NOT NULL FK users.id`
- `appointment_id CHAR(36) NULL UNIQUE FK appointments.id`
- `reservation_kind varchar(24) NOT NULL` — hold, approval_request, confirmed
- `status VARCHAR(24) NOT NULL` — active, consumed, released, expired
- `expires_at DATETIME(6) UTC NULL`
- `idempotency_key_hash varchar(128) NOT NULL`
- `request_fingerprint varchar(128) NOT NULL`
- `created_at, updated_at DATETIME(6) UTC NOT NULL`

Unique idempotency scope: actor + operation + key hash. A retry with the same key and same fingerprint returns the original result; same key with a different fingerprint is rejected.

**appointments**
Retain appointment as the business record, but make reservation linkage explicit and immutable after creation. Store booking mode, status, patient, doctor, provider, branch, service, start/end instants, and request actor. Enforce consistency using composite foreign keys (or normalized references that make mismatched doctor/provider/branch/service combinations impossible).

### 1.2 Which states consume capacity

Capacity is consumed by an active reservation, not inferred from loosely related appointment status text.

| Reservation state | Consumes capacity |
|---|---|
| Active hold before expiry | Yes |
| Active approval request before expiry | Yes |
| Confirmed reservation | Yes |
| Released / expired | No |
| Consumed | Depends on explicit terminal lifecycle; must not be counted twice |

On appointment completion, the historical appointment remains, but the slot's elapsed capacity is no longer offered for future booking. Keep historical occupancy separate from current future availability calculations.

### 1.3 Atomic booking transaction

For slot-based booking:
1. Authenticate and authorize patient, provider, branch, doctor, and service.
2. Begin a short MySQL 8.4/InnoDB transaction.
3. Lock the authoritative slot row with `SELECT ... FOR UPDATE` using InnoDB.
4. Expire/release stale active reservations for that slot within the same serialization boundary, using a deterministic predicate on `expires_at`.
5. Count active reservations or atomically decrement a single authoritative remaining-capacity counter.
6. Reject if capacity is exhausted or slot is closed.
7. Insert reservation and appointment (for approval/instant flows as appropriate), persist idempotency result, and append status history.
8. Commit.
9. Publish notifications through an outbox after commit.

Never call a payment gateway, send SMS, or call another network service inside this transaction.

All writers (patient API, clinic employee, doctor, admin override, reschedule, waitlist promotion, payment confirmation) must use the same domain service and locking protocol. No direct table writes outside it.

### 1.4 Variable-duration appointments and doctor overlap

Slot locks alone do not prevent a doctor being booked in two different overlapping slots or branches. Define a canonical resource occupancy model.

For capacity-one doctor schedules, create a `doctor_time_reservations` table with:
- `id CHAR(36) ASCII/binary-collation PK`
- `doctor_id CHAR(36) NOT NULL`
- `provider_id CHAR(36) NOT NULL`
- `branch_id CHAR(36) NOT NULL`
- `appointment_id CHAR(36) NOT NULL UNIQUE`
- `occupied_start DATETIME(6) NOT NULL` — UTC, inclusive start.
- `occupied_end DATETIME(6) NOT NULL` — UTC, exclusive end; enforce `occupied_end > occupied_start`.
- `status varchar(24) NOT NULL`
- `expires_at DATETIME(6) UTC NULL`

**MySQL 8.4/InnoDB implementation:** MySQL has no range type, GiST index, exclusion constraint, or partial index. Use stable `doctor_schedule_guards` rows keyed by `(doctor_id, service_date)` and a `doctor_occupancy_blocks` table. In the same transaction, ensure all affected guard rows exist, lock them with `SELECT ... FOR UPDATE` in deterministic `(doctor_id, service_date)` order, then check indexed active half-open intervals using `occupied_start < requested_end AND occupied_end > requested_start`. Insert/update the occupancy block before commit. Cancellation, expiry, reschedule, schedule blocking and every other occupancy mutation must use the same guard-row protocol. For cross-midnight intervals, lock every affected local service date. The guard-row locks—not the overlap query alone—provide serialization. Follow `physical-database-design-v2.md` as the normative implementation.

For a doctor who can see multiple patients simultaneously (group sessions), model the session as a capacity resource; do not apply a global doctor overlap exclusion to that resource. A doctor may not be double-booked across distinct physical/virtual resources unless an explicit concurrency policy allows it.

### 1.5 Booking mode and transitions

Booking policy is configurable per doctor-service-branch assignment:
- `instant`: successful reservation becomes confirmed only when all required conditions are satisfied.
- `approval`: request consumes capacity for a bounded approval window; clinic approval confirms it, rejection/expiry releases it.
- `both`: do not store as a runtime mode. It is a product-level capability; each service/branch configuration selects instant or approval.

Define an explicit transition matrix. Every transition records actor, source status, target status, reason, timestamp, and correlation ID. Invalid transitions fail closed.

### 1.6 Reschedule and cancellation

Reschedule is not an in-place timestamp edit. In one transaction, lock old and target resources in deterministic sorted order, reserve target capacity, release old capacity, create a new appointment version/lineage record, and append histories. If any step fails, roll back all changes.

Cancellation policy snapshots (cutoff, fee, refund eligibility) must be stored with the appointment/order decision so later policy edits do not rewrite history.

## 2. Payment: two collection channels, independent state machine

Payment method selection is configurable per provider/service:
- Online through an approved gateway.
- Pay at clinic (cash or other clinic-collected method recorded by an authorized employee).
- Both may be enabled.

Separate `appointments.status` from `payment_status`; never infer one from the other.

### payment_obligations
- `id CHAR(36) ASCII/binary-collation PK`
- `appointment_id CHAR(36) NOT NULL FK appointments.id`
- `provider_id CHAR(36) NOT NULL`
- `amount_minor bigint NOT NULL CHECK (amount_minor >= 0)`
- `currency char(3) NOT NULL` — EGP at initial launch
- `collection_policy varchar(24) NOT NULL` — online_required, pay_at_clinic, either
- `status varchar(24) NOT NULL` — unpaid, partially_paid, paid, waived, refunded, partially_refunded, disputed
- `price_snapshot JSON NOT NULL`
- `created_at, updated_at DATETIME(6) UTC NOT NULL`

### payment_attempts
Each online attempt stores gateway, merchant/account scope, external order/session/transaction references, request fingerprint, status, and timestamps. Unique constraints apply to gateway references within their actual provider/account scope. Never store PAN/CVV or gateway secrets.

### payment_transactions
Append-only captured/settled/failed/refund facts with exact amount, currency, gateway reference, occurred/verified time, and idempotency identity. Reconcile webhooks and polling; duplicate callbacks must not create duplicate financial effects.

### clinic_collections
- `id CHAR(36) ASCII/binary-collation PK`
- `payment_obligation_id CHAR(36) NOT NULL FK payment_obligations.id`
- `provider_id CHAR(36) NOT NULL`
- `branch_id CHAR(36) NOT NULL`
- `collected_by_user_id CHAR(36) NOT NULL FK users.id`
- `amount_minor bigint NOT NULL CHECK (amount_minor > 0)`
- `currency char(3) NOT NULL`
- `method varchar(32) NOT NULL` — cash, card_terminal, other_configured
- `receipt_reference varchar(120) NULL`
- `status varchar(24) NOT NULL`
- `collected_at DATETIME(6) UTC NOT NULL`
- `created_at DATETIME(6) UTC NOT NULL`

Corrections/refunds are compensating records, never destructive edits. Clinic staff can record collections only within authorized provider/branch scope. Audit actor and approval thresholds for manual adjustments.

### Payment/booking orchestration

- For online-required: create a time-bounded booking reservation, create payment attempt outside the booking transaction, then confirm only after verified successful payment and rechecking reservation validity.
- For pay-at-clinic: confirm/request appointment according to booking policy and create an outstanding obligation; collection is recorded by authorized staff.
- For either: persist the selected method and policy snapshot; never silently switch channels.
- If a gateway succeeds after reservation expiry, do not silently overbook. Mark payment for reconciliation/refund or manual exception handling.
- Webhooks are signature-verified, replay-resistant, idempotent, and reconciled against provider APIs.

## 3. Hybrid medical record model

The patient owns a longitudinal unified record. Clinical content is classified by visibility scope:
- `patient_shared`: visible to patient and authorized treating professionals.
- `provider_private`: restricted to the originating provider's authorized care team and patient where policy allows.
- `restricted_clinical`: additional explicit clinical permission required.
- `legal_restricted`: access governed by specific legal/clinical policy; never general staff access.

Do not use visibility labels alone as authorization. Access requires a policy decision based on patient identity, consent/legal basis, active care relationship, provider membership, purpose, and resource sensitivity.

### medical_record_entries
- `id CHAR(36) ASCII/binary-collation PK`
- `patient_id CHAR(36) NOT NULL FK patients.id`
- `origin_provider_id CHAR(36) NULL FK providers.id`
- `origin_branch_id CHAR(36) NULL FK branches.id`
- `origin_encounter_id CHAR(36) NULL FK encounters.id`
- `entry_type varchar(40) NOT NULL`
- `visibility_scope varchar(32) NOT NULL`
- `sensitivity_level varchar(24) NOT NULL`
- `status varchar(24) NOT NULL`
- `created_by_user_id CHAR(36) NOT NULL FK users.id`
- `created_at, updated_at DATETIME(6) UTC NOT NULL`

### medical_record_entry_versions
- `id CHAR(36) ASCII/binary-collation PK`
- `entry_id CHAR(36) NOT NULL FK medical_record_entries.id`
- `version_number integer NOT NULL`
- `content JSON NOT NULL` — validated against a versioned entry-type schema
- `authored_by_user_id CHAR(36) NOT NULL FK users.id`
- `signed_at DATETIME(6) UTC NULL`
- `supersedes_version_id CHAR(36) NULL FK medical_record_entry_versions.id`
- `created_at DATETIME(6) UTC NOT NULL`
- Unique `(entry_id, version_number)`.

Signed versions are immutable. Corrections create a new version with reason and author; never overwrite signed content.

### provider_record_access_grants
- `id CHAR(36) ASCII/binary-collation PK`
- `patient_id CHAR(36) NOT NULL FK patients.id`
- `provider_id CHAR(36) NOT NULL FK providers.id`
- `granted_by_user_id CHAR(36) NOT NULL FK users.id`
- `scope JSON NOT NULL` — validated allow-listed categories/operations
- `purpose varchar(40) NOT NULL`
- `status varchar(24) NOT NULL`
- `starts_at DATETIME(6) UTC NOT NULL`
- `expires_at DATETIME(6) UTC NULL`
- `revoked_at DATETIME(6) UTC NULL`
- `created_at DATETIME(6) UTC NOT NULL`

This is one input to authorization, not a standalone permission bypass. Treat care relationship, legal basis, emergency access, and patient consent separately. Revocation applies prospectively and is audited.

### clinical_access_audit
Record every sensitive record read, search, export, amendment, and break-glass access: actor, patient, provider, resource, action, purpose, policy decision, timestamp, request/trace ID, and emergency reason. Do not copy clinical payload into audit logs.

### clinical domain tables

Keep typed, queryable tables for diagnoses, allergies, conditions, medications, prescriptions, lab results, imaging reports, immunizations, and vital observations where structured clinical queries are required. Use record-entry/version linkage for provenance and visibility. Do not put all clinical facts into one untyped JSON document.

### Staff boundary

Booking/front-desk staff may access only the minimum data needed for booking, identity verification, contact, and payment collection. Clinical notes, diagnoses, prescriptions, and attachments require separate clinical permissions. A provider administrator does not automatically receive clinical-record access.

## 4. Provider, branch, doctor, and staff normalization

- Retain `provider_members` for identity membership and provider-level roles.
- Replace ambiguous `clinic_staff` with `provider_staff_assignments`, carrying provider, optional branch, user, staff category, employment/assignment status, and effective dates.
- Retain `doctor_clinic_memberships` as professional affiliation, with effective dates, verification state, branch scope, and unique active membership constraints.
- Keep authorization assignments separate from employment/affiliation facts.
- Add composite keys/foreign keys so `(provider_id, branch_id)` and `(doctor_id, provider_id, branch_id)` are valid combinations.
- A provider/branch role must not be inferred from a user's global role.

## 5. Query performance and N+1 prevention

Define API read models by screen/use case, not by returning ORM graphs.

Required conventions:
- Controllers call application services; services use explicit query objects/repositories for complex reads.
- Laravel Eloquent relationships must eager-load only needed columns and relations (`with`, constrained eager loads).
- Use `withCount` / aggregate subqueries for counts; do not load child collections just to count them.
- Paginate all unbounded lists; use cursor pagination for large chronological feeds.
- Use dedicated summary/read models for marketplace cards, appointment lists, dashboards, and patient timeline.
- Never include full clinical history in doctor search, clinic directory, or booking list responses.
- Add query-count and query-duration assertions for critical endpoint tests.
- Capture slow-query samples and inspect MySQL 8.4 `EXPLAIN ANALYZE` with production-like cardinality.
- Avoid cache-as-authority for slots, payments, authorization, and clinical grants. Cache only derived/read data with explicit invalidation and bounded TTL.

Initial endpoint query budgets are targets to validate, not promises: directory card list should use a bounded number of queries independent of result count; appointment list should use bounded eager loads and aggregates; clinical timeline should page entries and versions without N+1. Set numeric budgets during API contract implementation.

## 6. Tracing and observability

Use W3C Trace Context/OpenTelemetry across web/mobile gateway, Laravel, MySQL instrumentation, Redis/queues, and external gateway adapters. Propagate trace/correlation IDs through outbox events and jobs.

Required spans/attributes: route template, operation name, provider scope ID where safe, appointment/payment opaque IDs, queue name, retry count, DB operation type, gateway name, outcome, and latency. Never emit patient names, phone numbers, medical content, tokens, secrets, or raw request bodies. Apply sampling and access controls to telemetry.

## 7. Egypt-first constraints

- Initial country: `EG`; default currency `EGP`; default locale `ar`; branch timezone `Africa/Cairo`.
- Phone numbers stored in E.164; Egyptian onboarding defaults to `+20` but does not reject other valid country codes.
- Money stored in integer minor units with explicit currency and a currency metadata table; do not assume all currencies have two decimal places.
- Appointment instants stored as `DATETIME(6) UTC`; schedules retain branch-local timezone and local wall-clock rules.
- Tax, invoicing, medical-data retention, consent, residency, and cross-border processing require qualified Egypt-specific legal review before launch.

## 8. Required database and integration invariants

1. A patient cannot reserve capacity beyond slot capacity.
2. A doctor cannot have overlapping blocking reservations across incompatible resources.
3. Appointment doctor/provider/branch/service/slot references must be mutually consistent.
4. A booking idempotency key cannot create a second appointment.
5. Payment webhook replay cannot create duplicate capture/refund/ledger effects.
6. Clinic cash collection is scoped to the correct provider/branch and has an immutable actor trail.
7. Appointment status and payment status evolve independently.
8. Signed clinical versions are immutable; amendments preserve prior versions.
9. Provider-private clinical content is inaccessible to unrelated providers absent an explicit valid authorization basis.
10. Booking staff cannot access clinical content merely because they can manage appointments.

## 9. Implementation gates before migrations

- Prototype and concurrency-test slot locking and doctor overlap guard rows on MySQL 8.4/InnoDB.
- Define the exact reservation state machine, expiration semantics, and deterministic lock order.
- Define payment and collection state machines, gateway reconciliation, and late-payment compensation.
- Approve hybrid record taxonomy, grant semantics, consent/legal basis, guardian handling, and emergency access.
- Finalize composite key strategy and provider/branch consistency constraints.
- Produce ERD, full data dictionary, migration dependency order, retention matrix, and authorization matrix.
- Run threat modeling and Egypt-specific legal/clinical review.
