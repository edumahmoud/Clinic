# ClinicFlow — Logical ERD v1

**Status:** Design draft for review; not migrations.  
**Baseline:** PostgreSQL, Laravel modular monolith, Egypt-first, multi-provider marketplace.  
**Important:** This is a logical domain ERD. Physical types, exact indexes, partitioning, RLS, and migration order remain subject to PostgreSQL prototype and review.

## 1. Modeling rules

1. Global identity is separate from patient identity and provider membership.
2. A provider is the tenant boundary for clinic/medical-center operations; a provider may own multiple branches.
3. A doctor can belong to multiple providers and branches. Professional affiliation is not a global role.
4. Patient-facing booking and clinical access are always scoped and policy-checked server-side.
5. Booking capacity is represented by reservations; appointment status alone is not a capacity counter.
6. Appointment and payment obligation have independent lifecycles.
7. Clinical content is versioned; signed versions are immutable.
8. Financial and clinical audit facts are append-only or corrected by compensating/versioned records.

## 2. Logical relationship diagram

```mermaid
erDiagram
    USERS ||--o{ USER_ROLE_ASSIGNMENTS : has
    USERS ||--o| PATIENTS : may_be
    USERS ||--o{ PROVIDER_MEMBERS : joins
    PROVIDERS ||--o{ PROVIDER_MEMBERS : contains
    PROVIDERS ||--o{ BRANCHES : owns
    USERS ||--o{ PROVIDER_STAFF_ASSIGNMENTS : assigned
    PROVIDERS ||--o{ PROVIDER_STAFF_ASSIGNMENTS : scopes
    BRANCHES o|--o{ PROVIDER_STAFF_ASSIGNMENTS : limits
    USERS ||--o{ DOCTOR_PROFILES : may_have
    DOCTOR_PROFILES ||--o{ DOCTOR_CLINIC_MEMBERSHIPS : affiliates
    PROVIDERS ||--o{ DOCTOR_CLINIC_MEMBERSHIPS : engages
    BRANCHES o|--o{ DOCTOR_CLINIC_MEMBERSHIPS : operates_at
    SPECIALTIES ||--o{ DOCTOR_SPECIALTIES : classifies
    DOCTOR_PROFILES ||--o{ DOCTOR_SPECIALTIES : has
    PROVIDERS ||--o{ PROVIDER_SERVICES : offers
    BRANCHES ||--o{ DOCTOR_SERVICE_BRANCHES : configures
    DOCTOR_PROFILES ||--o{ DOCTOR_SERVICE_BRANCHES : provides
    PROVIDER_SERVICES ||--o{ DOCTOR_SERVICE_BRANCHES : offered_as
    DOCTOR_SERVICE_BRANCHES ||--o{ APPOINTMENT_SLOTS : schedules
    PATIENTS ||--o{ APPOINTMENTS : books
    DOCTOR_PROFILES ||--o{ APPOINTMENTS : attends
    PROVIDERS ||--o{ APPOINTMENTS : owns
    BRANCHES ||--o{ APPOINTMENTS : hosts
    APPOINTMENT_SLOTS ||--o{ APPOINTMENT_RESERVATIONS : capacity_for
    APPOINTMENTS o|--o| APPOINTMENT_RESERVATIONS : linked
    APPOINTMENTS ||--o{ APPOINTMENT_STATUS_HISTORY : history
    APPOINTMENTS ||--o| PAYMENT_OBLIGATIONS : payable
    PAYMENT_OBLIGATIONS ||--o{ PAYMENT_ATTEMPTS : attempts
    PAYMENT_OBLIGATIONS ||--o{ PAYMENT_TRANSACTIONS : events
    PAYMENT_OBLIGATIONS ||--o{ CLINIC_COLLECTIONS : collected
    PATIENTS ||--o{ ENCOUNTERS : visits
    APPOINTMENTS o|--o| ENCOUNTERS : may_create
    ENCOUNTERS ||--o{ MEDICAL_RECORD_ENTRIES : documents
    PATIENTS ||--o{ MEDICAL_RECORD_ENTRIES : owns
    MEDICAL_RECORD_ENTRIES ||--o{ MEDICAL_RECORD_ENTRY_VERSIONS : versions
    PATIENTS ||--o{ PROVIDER_RECORD_ACCESS_GRANTS : shares
    PROVIDERS ||--o{ PROVIDER_RECORD_ACCESS_GRANTS : receives
    USERS ||--o{ CLINICAL_ACCESS_AUDIT : acts
    PATIENTS ||--o{ CLINICAL_ACCESS_AUDIT : subject
    PROVIDERS ||--o{ CLINICAL_ACCESS_AUDIT : scoped
    USERS ||--o{ OUTBOX_EVENTS : triggers
```

The diagram intentionally omits some lookup and subtype tables to remain readable. The data dictionary below is the authoritative entity inventory for this draft.

## 3. Domain groups and relationships

### Identity and access
- `users`: authentication identity; unique login identifiers and account status.
- `user_role_assignments`: global platform-level role grants only. Do not put provider/branch employment roles here.
- `patients`: patient profile linked to a user where the patient can log in; support non-login dependents only through an explicit identity/guardian model.
- `provider_members`: user membership in a provider and provider-level capabilities.
- `provider_staff_assignments`: operational assignment to provider and optional branch, including effective dates and status.
- `doctor_profiles`: professional profile for a user; verification is separate from login identity.
- `doctor_clinic_memberships`: verified doctor/provider/branch affiliation.

### Marketplace and scheduling
- `providers` → `branches`.
- `specialties` and `doctor_specialties`.
- `provider_services`: provider-owned service catalogue and commercial/clinical configuration.
- `doctor_service_branches`: the concrete doctor + service + branch offering. Booking mode, duration, price, and allowed payment channels are configured here and snapshotted onto the appointment/obligation.
- `appointment_slots`: bookable time windows tied to a doctor-service-branch offering.
- `appointment_reservations`: capacity-consuming hold, approval request, or confirmed reservation.
- `appointments`: durable business record, independent of payment.
- `doctor_time_reservations`: cross-slot doctor occupancy guard for capacity-one resources; exact PostgreSQL range/exclusion implementation remains prototype-gated.
- `appointment_status_history`: append-only transition history.
- `booking_idempotency_records`: actor + operation + key-hash scope and request fingerprint/result linkage.

### Payments and collection
- `payment_obligations`: immutable amount/currency/collection-policy snapshot associated with appointment.
- `payment_attempts`: external gateway session/order attempts.
- `payment_transactions`: verified financial facts; append-only.
- `clinic_collections`: in-clinic collections with provider/branch/actor provenance.
- `payment_reconciliation_cases`: late, ambiguous, duplicated, or mismatched gateway outcomes requiring resolution.
- Refunds, reversals, and corrections are separate compensating events; do not overwrite captured/collected facts.

### Clinical record
- `encounters`: clinical visit context.
- `medical_record_entries`: patient-owned longitudinal entry metadata, origin, sensitivity, and visibility.
- `medical_record_entry_versions`: versioned content and signatures.
- Typed clinical tables (diagnoses, allergies, medications, prescriptions, observations, lab/imaging reports) reference the entry/version that establishes provenance.
- `provider_record_access_grants`: scoped, time-bounded patient-to-provider sharing inputs.
- `clinical_access_audit`: sensitive clinical access audit trail.
- Guardian/dependent authority and consent/legal-basis records must be explicit entities, not free-text flags.

### Platform reliability
- `outbox_events`: transactional event publication.
- `audit_events`: security and privileged operational actions, separate from clinical access audit.
- `files` / `file_access_grants`: private object metadata and scoped access; object bytes live in private S3-compatible storage.

## 4. Integrity constraints to carry into physical design

- Composite FKs must prevent invalid provider/branch and doctor/provider/branch/service combinations.
- Every provider-owned row must have explicit provider scope or a documented derivation path enforced by FK and query policy.
- Appointment snapshots must not silently change when service price, duration, or policy changes.
- Slot capacity must be positive; slot end must be after start.
- One active idempotency identity per actor/operation/key hash; same key with different fingerprint is a conflict.
- Payment gateway references must be unique within the actual gateway merchant/account scope.
- Signed medical-record versions cannot be updated or deleted by application roles.
- All status transitions are validated by domain services and recorded in history.
- All time instants are stored as timestamptz; local schedule rules retain IANA timezone.

## 5. Decisions still open before migrations

1. Whether patient dependents without login are supported at launch, and guardian verification rules.
2. Whether the first release supports group appointments; if yes, define capacity-resource semantics.
3. Whether a doctor can intentionally serve simultaneous virtual/physical sessions and under what explicit concurrency policy.
4. Exact slot generation model: pre-generated slots versus on-demand availability materialization.
5. Exact PostgreSQL major version and prototype for GiST exclusion / range constraints.
6. Final clinical typed-table scope for launch, including prescription and lab/imaging requirements.
7. Legal retention and consent rules after Egypt-specific professional review.

## 6. Non-goal

This document does not authorize migrations, application code, API implementation, or production deployment.