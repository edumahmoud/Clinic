# ClinicFlow — Logical ERD v2

**Status:** Corrected logical design proposal; not SQL migrations. Supersedes ERD v1 after approval.
**Baseline:** Egypt-first marketplace, Laravel modular monolith, MySQL 8.4 LTS/InnoDB.

## Canonical modeling decisions
1. Provider is tenant; branches belong to providers.
2. Global user, patient, doctor profile, provider membership, staff assignment and doctor affiliation are separate.
3. Provider authorization requires active membership plus effective scoped role/capability assignment. Employment and affiliation never grant permissions.
4. Appointment is durable business record; reservation is capacity claim with its own lifecycle.
5. Reservation references appointment. Appointment has no reservation_id, eliminating circular FK.
6. Individual doctor occupancy is enforced independently of slot capacity. Group sessions excluded from release one.
7. Availability derives from versioned schedules, exceptions, closures, generation runs and immutable generated slots.
8. Appointment and payment lifecycles are independent.
9. Typed clinical facts are authoritative; versioned entries carry narrative/document content and provenance.
10. Financial facts are immutable balanced journal postings; balances are derived read models.
11. Outbox events reference aggregate identity; actor is optional metadata.
12. No cascade deletion of clinical, financial, booking, consent or audit history.

## Logical relationship diagram

```mermaid
erDiagram
  USERS ||--o{ USER_ROLE_ASSIGNMENTS : global_roles
  USERS ||--o| PATIENTS : patient_profile
  USERS ||--o{ PROVIDER_MEMBERSHIPS : joins
  PROVIDERS ||--o{ PROVIDER_MEMBERSHIPS : contains
  PROVIDER_MEMBERSHIPS ||--o{ PROVIDER_ROLE_ASSIGNMENTS : grants
  PROVIDERS ||--o{ BRANCHES : owns
  PROVIDERS ||--o{ PROVIDER_STAFF_ASSIGNMENTS : employs
  USERS ||--o{ PROVIDER_STAFF_ASSIGNMENTS : assigned
  USERS ||--o| DOCTOR_PROFILES : profile
  DOCTOR_PROFILES ||--o{ DOCTOR_CLINIC_MEMBERSHIPS : affiliates
  PROVIDERS ||--o{ DOCTOR_CLINIC_MEMBERSHIPS : engages
  DOCTOR_PROFILES ||--o{ DOCTOR_CREDENTIALS : credentials
  DOCTOR_PROFILES ||--o{ DOCTOR_SPECIALTIES : has
  SPECIALTIES ||--o{ DOCTOR_SPECIALTIES : classifies
  PROVIDERS ||--o{ PROVIDER_SERVICES : offers
  PROVIDER_SERVICES ||--o{ DOCTOR_SERVICE_BRANCHES : offered_as
  DOCTOR_PROFILES ||--o{ DOCTOR_SERVICE_BRANCHES : provides
  BRANCHES ||--o{ DOCTOR_SERVICE_BRANCHES : at_branch
  DOCTOR_SERVICE_BRANCHES ||--o{ DOCTOR_SCHEDULES : scheduled_by
  DOCTOR_SCHEDULES ||--o{ DOCTOR_SCHEDULE_RULES : rules
  DOCTOR_SCHEDULES ||--o{ SCHEDULE_EXCEPTIONS : exceptions
  DOCTOR_SCHEDULES ||--o{ SCHEDULE_GENERATION_RUNS : generates
  DOCTOR_SERVICE_BRANCHES ||--o{ APPOINTMENT_SLOTS : creates
  APPOINTMENT_SLOTS ||--o{ APPOINTMENT_RESERVATIONS : capacity
  PATIENTS ||--o{ APPOINTMENTS : books
  APPOINTMENTS ||--o{ APPOINTMENT_RESERVATIONS : reservation_history
  APPOINTMENTS ||--o{ APPOINTMENT_STATUS_HISTORY : history
  APPOINTMENTS ||--o| PAYMENT_OBLIGATIONS : payable
  PAYMENT_OBLIGATIONS ||--o{ PAYMENT_ATTEMPTS : attempts
  PAYMENT_OBLIGATIONS ||--o{ PAYMENT_TRANSACTIONS : transactions
  DOCTOR_PROFILES ||--o{ DOCTOR_OCCUPANCY_BLOCKS : occupied
  APPOINTMENTS ||--o| DOCTOR_OCCUPANCY_BLOCKS : claims
  PATIENTS ||--o{ ENCOUNTERS : visits
  ENCOUNTERS o|--o{ APPOINTMENTS : scheduled_visit
  ENCOUNTERS ||--o{ MEDICAL_RECORD_ENTRIES : documents
  MEDICAL_RECORD_ENTRIES ||--o{ MEDICAL_RECORD_ENTRY_VERSIONS : versions
  PATIENTS ||--o{ PROVIDER_RECORD_ACCESS_GRANTS : grants
  PROVIDERS ||--o{ PROVIDER_RECORD_ACCESS_GRANTS : receives
  PATIENTS ||--o{ CONSENT_RECORDS : subject
  CONSENT_RECORDS ||--o{ CONSENT_VERSIONS : versions
  PROVIDERS ||--o{ FINANCIAL_ACCOUNTS : owns
  FINANCIAL_JOURNALS ||--|{ FINANCIAL_JOURNAL_LINES : lines
  FINANCIAL_ACCOUNTS ||--o{ FINANCIAL_JOURNAL_LINES : posted_to
  PROVIDERS ||--o{ COMMISSION_AGREEMENTS : contracts
  COMMISSION_AGREEMENTS ||--o{ COMMISSION_AGREEMENT_VERSIONS : versions
  COMMISSION_AGREEMENT_VERSIONS ||--o{ COMMISSION_ASSESSMENTS : assesses
  COMMISSION_ASSESSMENTS ||--o{ COMMISSION_RECEIVABLES : creates
  PROVIDERS ||--o{ PROVIDER_MERCHANT_ACCOUNTS : collects_directly
```

## Domain rules and relationships

### Identity and provider
- Users may have one patient profile and one doctor profile; these are not global roles.
- Provider membership is unique per provider/user. Role assignments are separate, effective-dated and optionally branch-scoped.
- Staff assignment records operational placement only. Doctor-clinic membership records verified professional affiliation only.
- Doctor credentials carry issuer, jurisdiction, evidence, verification and expiry.
- Patient guardian/dependent relationships are deferred until Egypt-specific legal workflow is approved.

### Catalogue and scheduling
- Provider services are catalog items. Doctor-service-branch is the concrete sellable offering.
- Schedules are versioned per offering and carry IANA timezone.
- Rules represent recurring local wall-clock availability; exceptions represent leave, closure, holiday, extra hours and corrections.
- Generation runs are idempotent and tied to schedule version and horizon.
- Slots are immutable time snapshots, capacity 1 in release one. Schedule edits never silently move/cancel existing bookings.

### Booking and occupancy
- Appointment references patient, provider, branch, doctor, offering and optional slot. Composite FKs enforce consistency.
- Reservation references appointment and slot. States: held, pending_approval, confirmed, released, expired, completed. Expiry is required only for held and pending approval.
- Appointment may have multiple historical reservations across reschedules; at most one blocking reservation per appointment.
- Doctor occupancy blocks are separate active rows with doctor_id, occupied_start_utc and occupied_end_utc. MySQL/InnoDB has no native range/GiST exclusion constraint: every mutation first locks stable doctor/date guard rows in deterministic order, then checks indexed active half-open intervals (including buffers) and writes within the same transaction. Release removes the active block transactionally and appends immutable occupancy history.
- Group sessions are not supported in release one. Later group sessions require a separate session-capacity resource, not weakened doctor overlap rules.
- Reschedule locks old and target resources in deterministic order and commits all-or-nothing.
- Idempotency key scope is actor + operation + key hash; same key with different request fingerprint is a conflict.

### Payments and marketplace finance
- One payment obligation per appointment in release one; installments/additional charges excluded.
- **Collection ownership:** each clinic collects its own appointment payments directly. The platform does not collect clinic funds for later distribution.
- Payment attempts and verified transactions are scoped to the collecting provider/clinic and its gateway merchant account; clinic collections represent in-person receipts. Provider-specific gateway onboarding/KYC and support for direct provider collection must be validated.
- Commission terms are configurable per doctor agreement, effective-dated, versioned and snapshotted against the relevant charge/booking. Do not assume a single platform-wide rate.
- Commission calculation base, liable party, invoice issuer, collection mechanism and refund/chargeback treatment are recorded in a signed agreement version. No global default rate is assumed. Recommended template and launch blockers are in the Egypt regulatory/commercial research memo.
- Platform commission is accounted for separately from clinic collections; do not net it from clinic proceeds or implement a platform wallet in release one.
- Double-entry journals and journal lines are the accounting source of truth. Refunds, chargebacks, gateway fees, taxes and corrections are compensating postings, never edits.
- No platform-to-clinic payout workflow is needed for clinic-collected appointment funds; any future platform-held funds flow requires a separate decision and legal/accounting review.

### Clinical record
- Encounters may be linked to appointments or represent walk-ins.
- Medical record entries hold metadata, origin, visibility and sensitivity. Version rows hold narrative/document content and signatures.
- Diagnoses, allergies, medication statements, prescriptions, observations and reports are typed tables linked to source entry/version and encounter. Typed facts are authoritative; JSON is not a duplicate source of truth.
- Prior explicit patient permission is required before a doctor can access the patient's pre-existing medical history. Model permission as patient-controlled, recipient/purpose-scoped, time-bounded and revocable; enforce it server-side for reads and exports.
- Booking, employment, clinic membership or doctor affiliation alone never grants access to prior history. Record grants do not bypass consent/authorization checks; consent and any other lawful basis are distinct.
- Current-encounter documentation and emergency/break-glass access need separately approved clinical/legal rules; do not infer them from the general sharing decision.
- Every sensitive read, write, export and break-glass action is audited.

### Reliability and communications
- Outbox events reference aggregate type/id and event version; actor is nullable.
- Files use private object storage, scanning/quarantine and access audit.
- Notification deliveries are separate from outbox events and track provider delivery attempts.

## Mandatory integrity invariants
1. Composite FKs prevent cross-provider branch, doctor, service, offering and slot combinations.
2. Slots accept claims only while active and valid under schedule/exception state.
3. Slot capacity is serialized with MySQL/InnoDB row locks and unique constraints; cache is never booking authority.
4. A doctor cannot have overlapping active occupancy blocks.
5. All appointment/reservation transitions pass through one domain service and append-only history.
6. Reschedule and payment/booking races are transactionally safe and idempotent.
7. Gateway references unique within gateway + merchant account scope.
8. Posted journals balance per currency and cannot be updated/deleted.
9. Signed clinical versions cannot be updated/deleted.
10. Tenant authorization requires server-verified membership, capability and resource scope.
11. Outbox insert occurs in the same transaction as domain state change.
12. All instants use UTC DATETIME(6); schedules retain IANA timezone and local wall-clock rules.
13. Clinical, financial, consent and audit history is never cascade-deleted.

## Release-one exclusions
Group bookings, dependents/minors, insurance, telemedicine, external lab/imaging integrations, automated waitlist promotion, cross-border providers and multi-currency settlement.

Egypt PDPL, CBE/PSP, medical confidentiality and ETA implications are documented in [Egypt Regulatory & Commercial Design Research v1](../compliance/egypt-regulatory-commercial-research-v1.md). This is a logical model, not executable SQL or proof of production readiness. Physical schema requires MySQL 8.4/InnoDB prototype, threat model, legal/clinical review and load tests.


## Physical design precedence and release-one overrides

See [Physical Database Design v2](physical-database-design-v2.md) for the normative tenant key matrix, MySQL 8.4/InnoDB constraints, slot lock protocol, doctor/date guard-row occupancy protocol, consent authority, journal posting, payment/commission semantics, indexes and migration order. Provider settlements and payouts are excluded from release one because clinics collect directly. Canonical patient consent evidence is the source for effective record-access projections. Blocking reservation states are held, pending_approval and confirmed. Online hold defaults to 10 minutes; approval request hold to 30 minutes. Partial payments, dependents/minors and emergency break-glass remain disabled in release one. The physical design governs if any earlier logical text conflicts. This ERD is superseded wherever it describes PostgreSQL-only features; update it before migrations if further discrepancies are found.
