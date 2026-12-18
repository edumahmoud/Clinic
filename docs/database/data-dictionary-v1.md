# ClinicFlow — Data Dictionary v1

**Status:** Logical dictionary draft; not a physical schema or migration specification.  
**Conventions:** UUID identifiers unless a reviewed exception is documented; UTC instants in timestamptz; money as integer minor units plus ISO currency; timestamps include created/updated where mutable. Names below describe logical fields, not final SQL declarations.

## 1. Shared conventions

| Convention | Meaning |
|---|---|
| `id` | Stable primary identifier. |
| `provider_id` | Tenant/provider ownership scope; required on provider-owned records unless scope is enforced through a parent FK. |
| `branch_id` | Branch scope; nullable only when the domain genuinely operates at provider level. |
| `status` | Explicit domain state, validated by a transition service; avoid generic free-form status strings in physical schema. |
| `created_at`, `updated_at` | UTC instants; immutable event tables may have only occurred/recorded timestamps. |
| `created_by_user_id` / `actor_user_id` | Authenticated actor responsible for the action. Never trust actor IDs supplied by clients. |
| `amount_minor` | Integer amount in the currency's minor unit; currency metadata determines exponent. |
| `metadata` | Only allow-listed non-sensitive extensible attributes; never a substitute for typed, queryable clinical or financial facts. |
| Snapshot | Values copied at transaction time so later catalogue/policy edits do not rewrite historical facts. |

## 2. Identity and provider structure

### users
Purpose: authentication identity and account lifecycle.
- `id` PK; `email` and/or `phone_e164` unique according to verified-login policy; `password_hash`; `account_status`; `email_verified_at`; `phone_verified_at`; `last_authenticated_at`; timestamps.
- No patient clinical data, provider ownership, or client-trusted role claims.

### user_role_assignments
Purpose: global platform roles.
- `id`; `user_id` FK; `role_code`; `status`; `starts_at`; `ends_at`; `granted_by_user_id`; timestamps.
- Scope: platform only. Provider and branch roles belong to membership/assignment entities.

### patients
Purpose: patient identity/profile.
- `id`; `user_id` nullable FK for explicitly supported non-login patient; `display_name`; `date_of_birth` (if collected); `sex_at_birth` only if clinically justified and legally reviewed; `primary_phone_e164`; `preferred_locale`; `status`; timestamps.
- Sensitive profile fields require minimization, encryption/access controls where appropriate, and retention policy.

### patient_relationships
Purpose: verified guardian/dependent authority.
- `id`; `patient_id`; `related_user_id`; `relationship_type`; `authority_scope`; `verification_status`; `valid_from`; `valid_until`; `verified_by_user_id`; timestamps.
- Must not imply unrestricted access; authority is evaluated per action and applicable legal policy.

### providers
Purpose: marketplace tenant representing clinic/medical center/independent practice.
- `id`; `provider_type`; `legal_name`; `display_name`; `registration_reference` where legally appropriate; `country_code`; `default_currency`; `status`; timestamps.

### branches
Purpose: physical/virtual operating location under provider.
- `id`; `provider_id`; `name`; `address_components`; `country_code`; `timezone`; `latitude`/`longitude` where consented and useful; `status`; timestamps.
- Unique provider-scoped branch identity; branch timezone is IANA name, initially defaulting to Africa/Cairo.

### provider_members
Purpose: user membership at provider level.
- `id`; `provider_id`; `user_id`; `membership_role`; `status`; `starts_at`; `ends_at`; `invited_by_user_id`; timestamps.
- Unique active membership per provider/user/role policy; role does not grant clinical access by itself.

### provider_staff_assignments
Purpose: operational staff employment/assignment facts.
- `id`; `provider_id`; `branch_id` nullable; `user_id`; `staff_category`; `assignment_status`; `starts_at`; `ends_at`; `supervisor_user_id`; timestamps.
- Must not be conflated with global platform roles.

### doctor_profiles
Purpose: professional identity and marketplace profile.
- `id`; `user_id`; `professional_display_name`; `biography`; `verification_status`; `verified_at`; `verified_by_user_id`; timestamps.
- Credentials and license records should be normalized into a dedicated verification entity with evidence and expiry, not a single trusted text field.

### doctor_clinic_memberships
Purpose: doctor affiliation with provider and optional branch.
- `id`; `doctor_id`; `provider_id`; `branch_id` nullable; `membership_status`; `verification_status`; `starts_at`; `ends_at`; timestamps.
- Composite constraints ensure branch belongs to provider.

## 3. Marketplace catalogue and availability

### specialties
- `id`; `code` unique; localized names; `status`.

### doctor_specialties
- `doctor_id`; `specialty_id`; `verification_status`; optional `years_experience`; timestamps.
- Unique doctor/specialty relationship.

### provider_services
Purpose: provider-owned service catalogue.
- `id`; `provider_id`; `service_code`; localized `name`/description; `default_duration_minutes`; `status`; timestamps.
- Price and clinical requirements may vary by doctor/branch, so this is not necessarily the final sellable offering.

### doctor_service_branches
Purpose: actual offering of a service by a doctor at a branch.
- `id`; `provider_id`; `branch_id`; `doctor_id`; `provider_service_id`; `booking_mode` (instant/approval); `duration_minutes`; `buffer_before_minutes`; `buffer_after_minutes`; `price_minor`; `currency`; `online_payment_enabled`; `pay_at_clinic_enabled`; `status`; effective dates; timestamps.
- Composite FKs enforce all participants belong to the same valid provider/branch context.

### appointment_slots
Purpose: capacity resource for bookable periods.
- `id`; `provider_id`; `branch_id`; `doctor_id`; `doctor_service_branch_id`; `starts_at`; `ends_at`; `capacity`; `slot_status`; timestamps.
- Check `ends_at > starts_at`, `capacity > 0`. Do not trust client-generated availability.

### appointment_reservations
Purpose: capacity-consuming reservation lifecycle.
- `id`; `slot_id`; `patient_id`; `requested_by_user_id`; `appointment_id` nullable unique; `reservation_kind`; `reservation_status`; `expires_at`; `created_at`; `updated_at`.
- Capacity is consumed only by explicitly defined blocking states. Idempotency is stored in a separate scoped record or by a rigorously defined unique scope.

### doctor_time_reservations
Purpose: prevent overlapping capacity-one doctor occupancy across slots/branches.
- `id`; `doctor_id`; `provider_id`; `branch_id`; `appointment_id` unique; `occupied_range` tstzrange; `expires_at`; `created_at`.
- Dedicated blocking-row lifecycle is preferred for exclusion-constraint enforcement; prototype before migrations. Group capacity requires a separate resource model.

## 4. Appointment lifecycle

### appointments
Purpose: durable booking/business record.
- `id`; `patient_id`; `doctor_id`; `provider_id`; `branch_id`; `doctor_service_branch_id`; `slot_id` nullable where variable-duration/on-demand booking is approved; `reservation_id`; `booking_mode_snapshot`; `booking_channel`; `starts_at`; `ends_at`; `duration_minutes_snapshot`; `price_minor_snapshot`; `currency`; `status`; `cancellation_policy_snapshot`; `created_by_user_id`; timestamps.
- Snapshot commercial and scheduling terms; do not rewrite historical appointments when offering changes.

### appointment_status_history
- `id`; `appointment_id`; `from_status`; `to_status`; `actor_user_id`; `reason_code`; `reason_note` (minimized); `occurred_at`; `correlation_id`.
- Append-only transition evidence.

### booking_idempotency_records
- `id`; `actor_user_id`; `operation_code`; `key_hash`; `request_fingerprint`; `resource_type`; `resource_id`; `response_snapshot` or result reference; `expires_at`; timestamps.
- Unique actor/operation/key hash. Store a hash of client key, not raw secret-like key; same key + different fingerprint is conflict.

## 5. Payments and in-clinic collection

### payment_obligations
- `id`; `appointment_id`; `provider_id`; `amount_minor`; `currency`; `collection_policy`; `payment_status`; `price_snapshot`; `created_at`; `updated_at`.
- One obligation per appointment unless installments/multiple obligations are explicitly designed. Appointment state is independent.

### payment_attempts
- `id`; `payment_obligation_id`; `gateway_code`; `merchant_account_scope`; `provider_order_reference`; `provider_session_reference`; `provider_transaction_reference`; `request_fingerprint`; `attempt_status`; `initiated_at`; `expires_at`; `verified_at`; timestamps.
- Never store card PAN/CVV or gateway credentials. External reference uniqueness is scoped to gateway and merchant account.

### payment_transactions
- `id`; `payment_obligation_id`; `payment_attempt_id` nullable; `transaction_type`; `amount_minor`; `currency`; `gateway_reference`; `idempotency_identity`; `occurred_at`; `verified_at`; `source`; `created_at`.
- Append-only facts for capture/settlement/refund/reversal/fee as applicable. Do not update a capture row to represent a refund.

### clinic_collections
- `id`; `payment_obligation_id`; `provider_id`; `branch_id`; `collected_by_user_id`; `amount_minor`; `currency`; `method`; `receipt_reference`; `collection_status`; `collected_at`; `created_at`.
- Corrections/refunds are compensating records. Scope and actor must be server-derived.

### payment_reconciliation_cases
- `id`; `payment_obligation_id`; `payment_attempt_id`; `case_type`; `case_status`; `gateway_evidence_reference`; `resolution_code`; `resolved_by_user_id`; `resolved_at`; timestamps.
- Holds ambiguous/late/duplicate outcomes without silently confirming or refunding.

## 6. Clinical record

### encounters
- `id`; `patient_id`; `provider_id`; `branch_id`; `doctor_id`; `appointment_id` nullable; `encounter_status`; `started_at`; `ended_at`; timestamps.
- Encounter records clinical care context, not merely a booking.

### medical_record_entries
- `id`; `patient_id`; `origin_provider_id`; `origin_branch_id`; `origin_encounter_id`; `entry_type`; `visibility_scope`; `sensitivity_level`; `entry_status`; `created_by_user_id`; timestamps.
- Metadata only; current content is selected from version rows under explicit policy.

### medical_record_entry_versions
- `id`; `entry_id`; `version_number`; `content` validated against versioned type schema; `authored_by_user_id`; `signed_at`; `supersedes_version_id`; `amendment_reason`; `created_at`.
- Unique entry/version. Signed versions immutable; corrections create new version.

### provider_record_access_grants
- `id`; `patient_id`; `provider_id`; `granted_by_user_id`; `scope` allow-listed JSON; `purpose`; `grant_status`; `starts_at`; `expires_at`; `revoked_at`; timestamps.
- Grant is one policy input and cannot override care relationship, legal basis, or denial rules.

### clinical_access_audit
- `id`; `actor_user_id`; `patient_id`; `provider_id`; `resource_type`; `resource_id`; `operation`; `purpose`; `policy_decision`; `emergency_reason`; `request_id`; `trace_id`; `occurred_at`.
- Append-only. Never store clinical payload or credentials in audit detail.

### Typed clinical entities (scope to be finalized)
- `diagnoses`: code system, code, display, clinical status, onset/resolution, encounter and record-version provenance.
- `allergies`: substance, reaction, severity, status, verification and provenance.
- `medication_statements`: medication, dose/instructions, route, period, status, provenance.
- `prescriptions`: author, encounter, status, issue/expiry; individual prescription lines carry medication and directions.
- `clinical_observations`: coded vital/measurement, value, unit, effective time, provenance.
- `lab_results` / `imaging_reports`: order/report identifiers, status, effective time, result/report reference, secure file linkage and provenance.
These require clinical terminology and validation review before physical design.

## 7. Files, events, and audit

### files
- `id`; `owner_provider_id` nullable; `patient_id` nullable; `storage_key`; `mime_type`; `byte_size`; `checksum`; `classification`; `scan_status`; `created_by_user_id`; timestamps.
- Private object storage only; storage key is not a public URL.

### file_access_grants
- `id`; `file_id`; `subject_type`; `subject_id`; `purpose`; `expires_at`; `revoked_at`; `created_by_user_id`; `created_at`.

### outbox_events
- `id`; `aggregate_type`; `aggregate_id`; `event_type`; `event_version`; `payload` allow-listed and non-sensitive; `occurred_at`; `published_at`; `attempt_count`; `last_error_code`.
- Insert in same transaction as domain change; consumer idempotency required.

### audit_events
- `id`; `actor_user_id`; `provider_id` nullable; `action`; `target_type`; `target_id`; `outcome`; `reason_code`; `request_id`; `occurred_at`.
- Platform/security/privileged operational events; clinical reads remain in clinical_access_audit.

## 8. Lookup/configuration entities required

- `countries`: ISO country code, default locale/currency/timezone metadata.
- `currencies`: ISO currency code and minor-unit exponent; do not assume two decimals globally.
- `locales`: supported locale codes and display metadata.
- `payment_gateways`: enabled gateway adapters and non-secret configuration references.
- `cancellation_policies`: versioned policy templates; appointment stores immutable applied snapshot.
- `consent_records`: patient, subject/provider, consent purpose/scope, legal basis reference, version, status, effective/withdrawn times and evidence reference.
- `provider_licenses` / `doctor_credentials`: issuer, credential type/reference, verification state, validity and evidence metadata; access tightly restricted.

## 9. Cross-table invariants

1. Provider/branch/doctor/service references must describe one valid offering.
2. Patient identity and guardian authority must be verified for the requested operation.
3. No appointment capacity is consumed without a live reservation/occupancy record.
4. Appointment and payment states are independent.
5. No gateway callback creates duplicate financial facts.
6. Clinic collection always has an authenticated actor and authorized provider/branch.
7. Signed clinical version is immutable.
8. Provider-private record access is denied absent an explicit valid policy basis.
9. Booking staff do not inherit clinical access.
10. Every sensitive access and privileged mutation has an audit trail.

## 10. Deliberately unresolved

This dictionary does not yet settle dependents/guardians at launch, group sessions, exact clinical code systems, retention periods, consent withdrawal effects, multi-currency launch behavior, exact slot materialization, or the final PostgreSQL exclusion-constraint design. These must be resolved before migrations.