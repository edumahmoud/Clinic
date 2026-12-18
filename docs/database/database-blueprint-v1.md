# ClinicFlow — Database Blueprint v1

**Status:** Proposed logical schema for architecture review.  
**Database:** MySQL 8.4 LTS/InnoDB.  
**Important:** This is not an executable migration, and the field list is not yet a production contract. Review domain rules, privacy, retention, and query patterns before implementation.

## 1. Modeling principles

1. A user identity is distinct from their patient profile, doctor profile, and provider memberships.
2. Provider-owned records are explicitly scoped; cross-provider access is never inferred from a global role.
3. Use UUID primary keys (UUIDv7 where supported consistently by the chosen stack). Use `timestamptz` for instants and store an IANA timezone for each branch.
4. Use `numeric(12,2)` or a more precise currency-aware representation for money; never use floating point for amounts.
5. Use explicit status columns with constrained allowed values and status-history tables for important workflows.
6. Store uploaded medical files in private object storage; database rows hold metadata and opaque object keys.
7. Prefer soft deletion only where domain/legal policy permits. Financial and clinical histories require explicit correction/retention rules.
8. Every mutable domain row should have `created_at` and `updated_at`; append-only records use `created_at` and prohibit ordinary update/delete paths.

## 2. Identity and access control

### users
- `id uuid PK`
- `email varchar(320) NULL` — normalized; unique when present
- `phone_e164 varchar(20) NULL` — normalized; unique when present
- `password_hash text NULL`
- `status varchar(24) NOT NULL` — pending, active, suspended, closed
- `email_verified_at timestamptz NULL`
- `phone_verified_at timestamptz NULL`
- `last_login_at timestamptz NULL`
- `created_at, updated_at timestamptz NOT NULL`

At least one verified login identifier is required before enabling account access. Enforce uniqueness with normalized values and partial unique indexes.

### user_profiles
- `user_id uuid PK/FK users.id`
- `display_name varchar(200) NOT NULL`
- `avatar_object_key text NULL`
- `preferred_locale varchar(12) NOT NULL DEFAULT 'ar'`
- `created_at, updated_at timestamptz NOT NULL`

### roles / permissions / role_permissions
- `roles(id uuid PK, code varchar(80) UNIQUE, name varchar(120), scope_type varchar(24), created_at timestamptz)`
- `permissions(id uuid PK, code varchar(120) UNIQUE, description text NULL)`
- `role_permissions(role_id uuid FK, permission_id uuid FK, PK(role_id, permission_id))`

Role scope examples: platform, provider, branch, patient-context. Do not encode every contextual rule as a role.

### user_role_assignments
- `id uuid PK`
- `user_id uuid FK users.id`
- `role_id uuid FK roles.id`
- `provider_id uuid NULL FK providers.id`
- `branch_id uuid NULL FK branches.id`
- `assigned_by uuid NULL FK users.id`
- `valid_from timestamptz NOT NULL`
- `valid_until timestamptz NULL`
- `created_at timestamptz NOT NULL`

Add scope-consistency checks and indexes for active assignments. A user may have multiple assignments in different scopes.

### user_sessions / user_devices
Sessions store hashed/revocable session identifiers, user, expiry, revocation, and timestamps. Devices store user, platform, push-token reference, last-seen time, and revocation state. Never store raw bearer tokens.

## 3. Providers, clinics, branches, and staff

### providers
- `id uuid PK`
- `provider_type varchar(24) NOT NULL` — independent_doctor, clinic, medical_center, organization
- `legal_name varchar(240) NOT NULL`
- `display_name varchar(240) NOT NULL`
- `slug varchar(180) UNIQUE NOT NULL`
- `status varchar(24) NOT NULL`
- `created_at, updated_at timestamptz NOT NULL`

### provider_members
- `provider_id uuid FK providers.id`
- `user_id uuid FK users.id`
- `membership_status varchar(24) NOT NULL`
- `joined_at timestamptz NULL`
- `created_at, updated_at timestamptz NOT NULL`
- Primary key: `(provider_id, user_id)`

### clinics
- `provider_id uuid PK/FK providers.id`
- `description text NULL`
- `verification_status varchar(24) NOT NULL`

### branches
- `id uuid PK`
- `provider_id uuid FK providers.id`
- `name varchar(180) NOT NULL`
- `timezone varchar(64) NOT NULL`
- `phone_e164 varchar(20) NULL`
- `status varchar(24) NOT NULL`
- `created_at, updated_at timestamptz NOT NULL`

### branch_addresses
- `branch_id uuid PK/FK branches.id`
- `country_code char(2) NOT NULL`
- `administrative_area varchar(120) NULL`
- `city varchar(120) NOT NULL`
- `address_line text NOT NULL`
- `location geography(Point, 4326) NULL` — PostGIS
- `created_at, updated_at timestamptz NOT NULL`

### clinic_staff
- `id uuid PK`
- `provider_id uuid FK providers.id`
- `branch_id uuid NULL FK branches.id`
- `user_id uuid FK users.id`
- `staff_type varchar(40) NOT NULL`
- `status varchar(24) NOT NULL`
- `created_at, updated_at timestamptz NOT NULL`

### clinic_services
- `id uuid PK`
- `provider_id uuid FK providers.id`
- `branch_id uuid NULL FK branches.id`
- `name varchar(180) NOT NULL`
- `description text NULL`
- `duration_minutes smallint NOT NULL`
- `price_amount numeric(12,2) NULL`
- `currency char(3) NOT NULL`
- `status varchar(24) NOT NULL`

Use composite foreign keys or equivalent constraints where necessary to ensure a branch belongs to the same provider referenced by a child row.

## 4. Doctors and specialties

### doctors
- `id uuid PK`
- `user_id uuid UNIQUE FK users.id`
- `professional_display_name varchar(200) NOT NULL`
- `biography text NULL`
- `verification_status varchar(24) NOT NULL`
- `created_at, updated_at timestamptz NOT NULL`

### specialties
- `id uuid PK`
- `parent_id uuid NULL FK specialties.id`
- `code varchar(80) UNIQUE NOT NULL`
- `name_ar varchar(160) NOT NULL`
- `name_en varchar(160) NULL`
- `status varchar(24) NOT NULL`

### doctor_specialties
- `doctor_id uuid FK doctors.id`
- `specialty_id uuid FK specialties.id`
- `is_primary boolean NOT NULL DEFAULT false`
- Primary key: `(doctor_id, specialty_id)`

### doctor_licenses
- `id uuid PK`
- `doctor_id uuid FK doctors.id`
- `issuing_authority varchar(180) NOT NULL`
- `license_number_encrypted text NOT NULL`
- `valid_from date NULL`
- `valid_until date NULL`
- `verification_status varchar(24) NOT NULL`
- `verified_at timestamptz NULL`

### doctor_clinic_memberships
- `id uuid PK`
- `doctor_id uuid FK doctors.id`
- `provider_id uuid FK providers.id`
- `branch_id uuid NULL FK branches.id`
- `membership_status varchar(24) NOT NULL`
- `created_at, updated_at timestamptz NOT NULL`

### doctor_services
- `id uuid PK`
- `doctor_id uuid FK doctors.id`
- `provider_id uuid FK providers.id`
- `branch_id uuid NULL FK branches.id`
- `clinic_service_id uuid NULL FK clinic_services.id`
- `service_name varchar(180) NOT NULL`
- `duration_minutes smallint NOT NULL`
- `price_amount numeric(12,2) NULL`
- `currency char(3) NOT NULL`
- `status varchar(24) NOT NULL`

The doctor/provider/branch relationship must be validated; a doctor must not be bookable at a branch without an active membership there.

## 5. Patients and consent

### patients
- `id uuid PK`
- `user_id uuid NULL FK users.id` — nullable for dependent/minor profiles where permitted
- `created_by_user_id uuid FK users.id`
- `status varchar(24) NOT NULL`
- `created_at, updated_at timestamptz NOT NULL`

### patient_profiles
- `patient_id uuid PK/FK patients.id`
- `legal_name varchar(200) NOT NULL`
- `date_of_birth date NULL`
- `sex_at_birth varchar(24) NULL` — collect only where clinically and legally justified
- `blood_group varchar(8) NULL`
- `preferred_locale varchar(12) NOT NULL DEFAULT 'ar'`

### patient_contacts / patient_emergency_contacts
Store normalized contact details, relationship, verification state, and emergency designation with narrowly scoped access. Avoid duplicating contact data unnecessarily.

### patient_family_members
- `id uuid PK`
- `patient_id uuid FK patients.id`
- `related_patient_id uuid FK patients.id`
- `relationship varchar(40) NOT NULL`
- `authorization_status varchar(24) NOT NULL`
- `valid_from, valid_until timestamptz NULL`
- `created_at timestamptz NOT NULL`

Prevent self-relations and duplicate active relationship rows. Model guardian authority and age-related rules explicitly before implementation.

### patient_consents
- `id uuid PK`
- `patient_id uuid FK patients.id`
- `granted_by_user_id uuid FK users.id`
- `consent_type varchar(60) NOT NULL`
- `scope jsonb NOT NULL`
- `status varchar(24) NOT NULL`
- `granted_at timestamptz NOT NULL`
- `withdrawn_at timestamptz NULL`
- `recorded_ip inet NULL`
- `created_at timestamptz NOT NULL`

Consent scope must be validated against an allow-listed schema; do not treat arbitrary JSON as authorization by itself.

## 6. Scheduling and availability

### doctor_schedules
- `id uuid PK`
- `doctor_id uuid FK doctors.id`
- `provider_id uuid FK providers.id`
- `branch_id uuid FK branches.id`
- `weekday smallint NOT NULL` — 0–6
- `local_start_time time NOT NULL`
- `local_end_time time NOT NULL`
- `effective_from date NOT NULL`
- `effective_until date NULL`
- `slot_duration_minutes smallint NOT NULL`
- `status varchar(24) NOT NULL`

### schedule_exceptions / doctor_breaks / holidays
Store date-specific overrides, unavailable intervals, breaks, and provider/branch holidays. Include timezone interpretation and recurrence rules explicitly; do not assume UTC wall-clock schedules.

### appointment_slots
- `id uuid PK`
- `doctor_id uuid FK doctors.id`
- `provider_id uuid FK providers.id`
- `branch_id uuid FK branches.id`
- `doctor_service_id uuid FK doctor_services.id`
- `starts_at timestamptz NOT NULL`
- `ends_at timestamptz NOT NULL`
- `capacity integer NOT NULL DEFAULT 1`
- `booked_count integer NOT NULL DEFAULT 0`
- `status varchar(24) NOT NULL`
- `created_at, updated_at timestamptz NOT NULL`

Checks: `ends_at > starts_at`, `capacity > 0`, and `0 <= booked_count <= capacity`. Decide whether slots are materialized or generated on demand; do not create unbounded future slots.

### booking_holds
- `id uuid PK`
- `slot_id uuid FK appointment_slots.id`
- `patient_id uuid FK patients.id`
- `user_id uuid FK users.id`
- `idempotency_key varchar(128) NOT NULL`
- `expires_at timestamptz NOT NULL`
- `status varchar(24) NOT NULL`
- `created_at timestamptz NOT NULL`

Use a unique idempotency scope and enforce capacity under transaction/locking. Expired holds must be released by a safe, repeatable process; availability must not depend on a delayed cleanup job alone.

## 7. Appointments

### appointments
- `id uuid PK`
- `slot_id uuid FK appointment_slots.id`
- `patient_id uuid FK patients.id`
- `doctor_id uuid FK doctors.id`
- `provider_id uuid FK providers.id`
- `branch_id uuid FK branches.id`
- `doctor_service_id uuid FK doctor_services.id`
- `booking_mode varchar(24) NOT NULL` — instant, approval
- `status varchar(24) NOT NULL` — pending_approval, held, confirmed, checked_in, completed, cancelled, rejected, expired, no_show
- `requested_by_user_id uuid FK users.id`
- `starts_at, ends_at timestamptz NOT NULL`
- `patient_note text NULL`
- `confirmed_at timestamptz NULL`
- `cancelled_at timestamptz NULL`
- `created_at, updated_at timestamptz NOT NULL`

### appointment_status_history
Append status transitions with actor, reason, timestamp, and correlation ID.

### appointment_cancellations / appointment_reschedules
Store cancellation actor/reason/policy result and reschedule lineage. Preserve prior appointment history rather than overwriting it.

### waiting_list_entries
Store patient, doctor/service/branch preference, desired time window, priority policy, and status. Do not promise automatic booking without a fresh atomic availability check.

**Concurrency rule:** For single-capacity slots, lock the slot row with `SELECT ... FOR UPDATE`, verify remaining capacity, create/update the appointment and capacity counter in one short transaction, and check affected-row counts. Add a partial unique index for active single-capacity appointments where the domain model supports it. For variable-duration appointments, use MySQL 8.4 LTS/InnoDB range/exclusion constraints or another proven serialization strategy to prevent overlapping active appointments. Idempotency keys must be scoped to actor and operation, fingerprint the request, and return the original result on retry.

Do not hold a database transaction open while calling a payment provider. Use a committed temporary hold, call the provider outside the transaction, then confirm only after a verified payment event and a fresh check that the hold remains valid. Define compensation for late payment after hold expiry.

## 8. Medical records

### medical_records
A patient-level record container with patient ownership, lifecycle status, and timestamps. Access is governed by explicit patient/provider/clinical relationships.

### encounters
- `id uuid PK`
- `patient_id uuid FK patients.id`
- `doctor_id uuid FK doctors.id`
- `provider_id uuid FK providers.id`
- `branch_id uuid NULL FK branches.id`
- `appointment_id uuid NULL FK appointments.id`
- `encountered_at timestamptz NOT NULL`
- `status varchar(24) NOT NULL`
- `chief_complaint text NULL`
- `clinical_notes text NULL`
- `vitals jsonb NULL` — validate against a versioned schema
- `assessment text NULL`
- `plan text NULL`
- `created_at, updated_at timestamptz NOT NULL`

### diagnoses
- `id uuid PK`
- `encounter_id uuid FK encounters.id`
- `code_system varchar(40) NULL`
- `code varchar(40) NULL`
- `display_text varchar(500) NOT NULL`
- `diagnosis_type varchar(24) NOT NULL`
- `created_at timestamptz NOT NULL`

### prescriptions / prescription_items
Prescription header stores patient, encounter, prescriber, issue time, status, version, and signature metadata. Items store medication concept, strength, dosage, route, frequency, duration, quantity, refills, and instructions. Corrections create a new version or amendment; do not silently mutate a signed prescription.

### medication_catalog
Use a curated medication reference with stable identifiers, names, strengths, dosage forms, and jurisdiction-specific metadata. Catalog provenance and update process require separate specification.

### medical_allergies / medical_conditions
Store patient, coded concept where available, display, severity/status, onset/resolution, recorder, and provenance. Restrict access to authorized clinical contexts.

### medical_attachments
Store patient/encounter reference, private object key, MIME type, size, checksum, uploader, scan status, and created time. Never expose raw storage paths or public bucket URLs.

### clinical_notes
If notes are separated from encounters, define author, encounter, note type, version, signature/finalization, and amendment lineage. Avoid duplicate competing sources of truth with `encounters.clinical_notes`.

### lab_orders / imaging_orders
Store patient, encounter, ordering clinician, provider, order code/display, priority, status, requested time, and result linkage. Detailed result schemas and integrations are a later sub-design.

**Medical access:** Patient, treating clinician, authorized care team, and delegated guardian permissions are distinct. Emergency access requires justification and enhanced audit. Platform support access must be exceptional, approved, time-limited, and audited.

## 9. Payments and finance

### orders
Store purchaser/patient, provider, appointment or service reference, currency, gross amount, status, and idempotency reference. Use integer minor units or a documented decimal convention consistently.

### payments
Store order, provider gateway, gateway transaction reference, amount, currency, status, and verified timestamps. Gateway references must be unique within the gateway's documented scope.

### payment_attempts
Store payment, attempt sequence, provider session reference, status, request fingerprint, and lifecycle timestamps. Do not store card data or secrets.

### refunds
Store payment, amount, reason, provider refund reference, status, and reconciliation timestamps. Refund operations require idempotency and verified provider state.

### financial_events
Append-only financial facts: event type, source entity, amount, currency, provider, effective time, metadata allow-list, and idempotency reference. Enforce uniqueness for source event identity; deny ordinary update/delete.

### provider_balances / commission_rules / payouts / invoices
Balances should be derived from immutable financial events or maintained as transactionally updated projections with reconciliation. Commission rules require effective dates, scope, precedence, and versioning. Payouts require immutable lifecycle history and reconciliation references.

## 10. Platform and infrastructure tables

### notifications
Recipient, channel, template, delivery status, provider reference, scheduled/sent timestamps, and retry metadata. Keep sensitive clinical content out of notification payloads.

### outbox_events
Event ID, aggregate type/ID, event type, schema version, payload, occurred time, published time, attempts, and processing state. Payloads must exclude secrets and unnecessary clinical data.

### idempotency_keys
Actor/scope, operation, key hash, request fingerprint, response reference or safe response snapshot, status, expiry, and timestamps. Unique constraint on the full idempotency scope.

### audit_logs
Append-only actor/action/target/scope/outcome/time/correlation metadata. Do not duplicate full clinical content.

### security_events
Append-only authentication, authorization, abuse, and security-relevant event metadata with severity and investigation state.

## 11. Relationships and integrity requirements

- Every doctor profile belongs to one user; one user may have several provider memberships and roles.
- Every branch belongs to one provider. Child records that contain both provider and branch IDs must prove that the branch belongs to that provider, preferably through composite foreign keys.
- A doctor may work at many providers/branches through explicit active memberships.
- A patient profile may be linked to a user or represent an authorized dependent profile.
- Appointments reference a patient, doctor, provider, branch, service, and slot; all references must be mutually consistent.
- An encounter references the patient and treating doctor/provider; an appointment link, when present, must match the same patient and care context.
- A prescription belongs to a patient and prescriber and should link to an encounter unless a documented workflow permits otherwise.
- Payment/refund/ledger relationships must be idempotent and reconcilable to gateway references.
- Append-only financial and audit data must be protected by database privileges and operational controls, not merely application conventions.

## 12. Indexing and query strategy

Create indexes from real query patterns and validate with `EXPLAIN (ANALYZE, BUFFERS)`. Initial candidates:

- Unique partial indexes on normalized email and phone when non-null.
- `user_role_assignments(user_id, valid_until)`, plus provider/branch scope indexes.
- `provider_members(user_id, membership_status)`.
- `branches(provider_id, status)`; GiST on branch geography for radius discovery.
- `doctor_specialties(specialty_id, doctor_id)`.
- `doctor_clinic_memberships(provider_id, branch_id, doctor_id, membership_status)`.
- `appointment_slots(doctor_id, branch_id, starts_at)` and `appointment_slots(provider_id, starts_at)`.
- `appointments(slot_id, status)`, `appointments(patient_id, starts_at DESC)`, `appointments(doctor_id, starts_at)`, `appointments(provider_id, starts_at)`.
- `booking_holds(slot_id, expires_at, status)`.
- `encounters(patient_id, encountered_at DESC)`, with carefully scoped clinician/provider indexes.
- `payments(gateway, gateway_transaction_reference)` unique where reference exists; `payments(order_id, status)`.
- `financial_events(provider_id, effective_at DESC)`, and unique source-event/idempotency key.
- `outbox_events(processing_state, occurred_at)`; `audit_logs(target_type, target_id, created_at DESC)`.

Do not create every possible index. Measure write amplification, selectivity, and query plans. Consider partitioning high-volume append-only tables only after measured size and maintenance needs justify it.

## 13. Open design decisions before migrations

1. Exact provider hierarchy and whether an independent doctor is represented as a provider record.
2. Single-capacity slots versus multi-capacity sessions and the authoritative capacity model.
3. Materialized slots versus on-demand availability generation.
4. Appointment hold expiry, approval expiry, cancellation, no-show, and late-payment compensation policies.
5. Currency and tax representation, rounding, commissions, and refund policy.
6. Patient identity matching, dependent/guardian rules, and duplicate-patient merge workflow.
7. Clinical terminology and medication catalog provenance.
8. Data retention, consent, residency, and cross-border processing after Egyptian legal review.
9. MySQL 8.4 LTS/InnoDB RLS design and connection-pooling/session-context behavior.
10. Partitioning thresholds and read-replica routing rules.

## 14. Performance and scale validation

The architecture is designed to permit horizontal application scaling and asynchronous workloads. It does **not** establish a proven capacity for thousands or millions of daily users. Define expected DAU, peak concurrency, API RPS, search volume, booking contention, write rates, and notification volume. Establish p95/p99 SLOs and validate with realistic load, soak, failure, and concurrency tests before making capacity claims.
