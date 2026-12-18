# ClinicFlow — Pre-Migration Specification

**Status:** implementation specification (not executable SQL)
**Created:** 2026-12-18
**Governs:** items 1–6 of section 5 of `docs/execution/REPOSITORY_AUDIT.md`
**Sources of truth:** `docs/architecture/database-engine-decision-mysql-84.md`, `docs/database/physical-database-design-v2.md`, `docs/booking/booking-state-machine-and-concurrency-v1.md`, `docs/database/data-dictionary-v2.md`

This document turns the normative design into the concrete decisions a migration author needs. Where the design documents already decide a rule, the rule is restated with its source. Where they leave a choice, the choice is made here and marked **[decision]** so it can be reviewed.

---

## 1. Tenant key matrix

Provider is the tenant. Every provider-owned table carries `provider_id`, declares `UNIQUE(provider_id, id)`, and references provider-owned parents through composite foreign keys `(provider_id, parent_id) → parent(provider_id, id)`. Global identity tables (`users`, `patients`, `doctor_profiles`, `specialties`) are not tenant-owned.

| Table | Tenant column | Composite parent references | Additional uniqueness |
|---|---|---|---|
| `providers` | — (tenant root) | — | `id` |
| `branches` | `provider_id` | `providers(id)` | `UNIQUE(provider_id, id)`, `UNIQUE(provider_id, code)` |
| `provider_memberships` | `provider_id` | `providers`, `users` | `UNIQUE(provider_id, user_id)` |
| `provider_role_assignments` | `provider_id` | `provider_memberships(provider_id, id)`, `branches(provider_id, id)` | `UNIQUE(provider_id, membership_id, role, branch_scope_key)` |
| `provider_capability_assignments` | `provider_id` | `provider_memberships(provider_id, id)`, `branches(provider_id, id)` | `UNIQUE(provider_id, membership_id, capability, branch_scope_key)` |
| `doctor_affiliations` | `provider_id` | `providers`, `doctor_profiles` | `UNIQUE(provider_id, doctor_id)` |
| `services` | `provider_id` | `providers` | `UNIQUE(provider_id, code)` |
| `offerings` | `provider_id` | `providers`, `branches(provider_id, id)`, `services(provider_id, id)`, `doctor_affiliations(provider_id, id)` | `UNIQUE(provider_id, id)` |
| `offering_booking_policies` | `provider_id` | `offerings(provider_id, id)` | `UNIQUE(provider_id, offering_id)` |
| `schedules` | `provider_id` | `offerings(provider_id, id)` | `UNIQUE(provider_id, offering_id, version)` |
| `schedule_exceptions` | `provider_id` | `schedules(provider_id, id)` | `UNIQUE(provider_id, schedule_id, exception_date)` |
| `slots` | `provider_id` | `offerings`, `schedules` | `UNIQUE(provider_id, offering_id, schedule_version, starts_at)` |
| `doctor_schedule_guards` | — (doctor-scoped, not provider-scoped) | `doctor_profiles(id)` | `UNIQUE(doctor_id, service_date)` |
| `appointments` | `provider_id` | `providers`, `branches`, `offerings`, `slots`, `patients` | `UNIQUE(provider_id, id)` |
| `appointment_reservations` | `provider_id` | `appointments(provider_id, id)`, `slots(provider_id, id)` | `UNIQUE(provider_id, appointment_id)`, `UNIQUE(provider_id, active_slot_id)` |
| `doctor_occupancy_blocks` | — (global per doctor) | `doctor_profiles`, `appointments` | `UNIQUE(appointment_id)` |
| `payment_obligations` | `provider_id` | `appointments(provider_id, id)` | `UNIQUE(provider_id, appointment_id)` |
| `payment_attempts` | `provider_id` | `payment_obligations(provider_id, id)`, `merchant_accounts(provider_id, id)` | `UNIQUE(gateway, merchant_account_id, external_reference)` |
| `clinic_collections` | `provider_id` | `payment_obligations`, `branches`, `provider_memberships` | `UNIQUE(provider_id, receipt_sequence)` |
| `merchant_accounts` | `provider_id` | `providers` | `UNIQUE(provider_id, psp, merchant_reference)` |
| `commission_agreements` | `provider_id` | `providers`, `doctor_profiles` | `UNIQUE(provider_id, doctor_id, version)` |
| `commission_assessments` | `provider_id` | `appointments`, `commission_agreements` | `UNIQUE(provider_id, appointment_id, agreement_version)` |
| `journal_entries` | `provider_id` (nullable for platform-owned) | `providers` | `UNIQUE(source_type, source_id, event_type, currency)` |
| `journal_lines` | inherited from entry | `journal_entries(id)` | — |
| `encounters` | `provider_id` | `appointments`, `branches`, `doctor_profiles` | `UNIQUE(provider_id, id)` |
| `record_entries` | `provider_id` | `encounters(provider_id, id)`, `patients` | `UNIQUE(provider_id, id)` |
| `record_entry_versions` | `provider_id` | `record_entries(provider_id, id)` | `UNIQUE(provider_id, record_entry_id, version)` |
| `patient_consents` | — (patient-owned) | `patients` | `UNIQUE(patient_id, id)` |
| `patient_consent_scopes` | — (patient-owned) | `patient_consents(id)`, `doctor_profiles`, `providers` | `UNIQUE(consent_id, doctor_id, provider_id, purpose, category)` |
| `effective_record_grants` | — (projection) | `patient_consent_scopes(id)` | `UNIQUE(consent_scope_id, doctor_id, provider_id)` |
| `clinical_access_audit` | — (append-only) | `patients`, `doctor_profiles`, `providers` | — |
| `files` | `provider_id` when provider-owned | `record_entry_versions`, `encounters` | `UNIQUE(provider_id, id)` |
| `outbox_events` | — | aggregate reference by id + type | `UNIQUE(event_id)` |
| `idempotency_keys` | — | — | `UNIQUE(scope_hash, key_hash)` |

Rules enforced in the migration itself, not only in code:
1. Composite FKs on every provider-owned parent reference; no single-column FK to a provider-owned table.
2. `provider_id` is never nullable on a provider-owned row.
3. Rows that are globally scoped (`doctor_schedule_guards`, `doctor_occupancy_blocks`, `patient_consents`, audit, outbox) carry no `provider_id` and must be reachable only through an authorised relationship check.

## 2. Migration order

Migrations are additive and run in this order; each step is a separate migration file, and no step depends on a later one.

| # | Migration group | Creates |
|---:|---|---|
| 01 | Reference data | `countries`, `currencies`, `specialties` |
| 02 | Identity | `users`, `sessions`, `phone_verifications` |
| 03 | Patients and doctors | `patients`, `doctor_profiles`, `doctor_credentials` |
| 04 | Providers and tenancy | `providers`, `branches`, `provider_memberships`, `provider_role_assignments`, `provider_capability_assignments`, `doctor_affiliations` |
| 05 | Catalogue | `services`, `offerings`, `offering_booking_policies` |
| 06 | Scheduling | `schedules`, `schedule_exceptions`, `slots`, `doctor_schedule_guards` |
| 07 | Booking | `appointments`, `appointment_reservations`, `doctor_occupancy_blocks`, `appointment_state_history`, `idempotency_keys` |
| 08 | Payments | `merchant_accounts`, `payment_obligations`, `payment_attempts`, `payment_webhook_events`, `clinic_collections`, `clinic_collection_corrections` |
| 09 | Commission and finance | `commission_agreements`, `commission_agreement_versions`, `commission_assessments`, `chart_of_accounts`, `journal_entries`, `journal_lines` |
| 10 | Clinical records | `encounters`, `record_entries`, `record_entry_versions`, `typed_clinical_facts`, `patient_consents`, `patient_consent_scopes`, `effective_record_grants`, `clinical_access_audit` |
| 11 | Files, notifications, audit | `files`, `file_scan_results`, `notification_templates`, `notification_deliveries`, `audit_events`, `outbox_events`, `inbox_events` |

Each migration documents: lock risk, estimated duration, whether it is online-safe, the data-loss boundary, and the forward-fix path. Destructive changes follow expand → backfill → validate → contract across separate releases.

## 3. Guard-row protocol (doctor overlap)

MySQL has no exclusion constraint, so doctor overlap is prevented by locking a stable row per `(doctor, service date)` before evaluating occupancy.

**Table**
```
doctor_schedule_guards(
  id            CHAR(36) PK,
  doctor_id     CHAR(36) NOT NULL,
  service_date  DATE NOT NULL,
  UNIQUE KEY uq_guard (doctor_id, service_date),
  KEY idx_guard_doctor (doctor_id)
)
```

**Protocol** — inside the same transaction that writes the reservation:
1. Compute the UTC occupancy range `[start - pre_buffer, end + post_buffer)`.
2. Derive every `service_date` the range touches in the **branch** timezone, including the previous and next date when the range crosses midnight.
3. `INSERT ... ON DUPLICATE KEY UPDATE id = id` one guard row per `(doctor_id, service_date)` so the rows always exist.
4. `SELECT id FROM doctor_schedule_guards WHERE (doctor_id, service_date) IN (...) ORDER BY doctor_id, service_date FOR UPDATE` — deterministic order, always ascending, never a subset out of order.
5. Re-read blocking occupancy for the doctor over the same date window and reject if any active block overlaps the half-open range.
6. Insert the appointment, reservation, occupancy block, obligation and outbox event; commit.

**Invariants**
- Every writer (booking, reschedule, cancellation, expiry worker, block-time, schedule change) takes the same locks in the same order.
- Lock acquisition order is `(doctor_id ASC, service_date ASC)`; a transaction that needs two doctors locks the lower `doctor_id` first.
- The guard rows are never deleted; they are the stable lock target.
- Deadlock handling: retry the whole transaction up to 3 times with jitter; a deadlock is never treated as "slot free".

## 4. Conditional uniqueness

MySQL has no partial unique index, so conditional uniqueness uses stored generated nullable columns.

```
appointment_reservations:
  active_slot_id        CHAR(36) GENERATED ALWAYS AS (CASE WHEN state IN ('held','pending_approval','confirmed') THEN slot_id ELSE NULL END) STORED,
  active_appointment_id CHAR(36) GENERATED ALWAYS AS (CASE WHEN state IN ('held','pending_approval','confirmed') THEN appointment_id ELSE NULL END) STORED,
  UNIQUE KEY uq_active_slot (provider_id, active_slot_id),
  UNIQUE KEY uq_active_appointment (provider_id, active_appointment_id)
```

NULL semantics: MySQL unique indexes allow unlimited NULLs, which is exactly the released/expired case. Tests must prove that (a) two active rows for one slot are rejected, (b) a released row plus a new active row for the same slot is accepted, (c) the generated value changes when `state` transitions, and (d) the generated columns cannot be written directly.

## 5. Idempotency store

```
idempotency_keys(
  id             CHAR(36) PK,
  scope_hash     CHAR(64) NOT NULL,   -- HMAC(actor_id + operation)
  key_hash       CHAR(64) NOT NULL,   -- HMAC(client Idempotency-Key)
  fingerprint    CHAR(64) NOT NULL,   -- canonical request hash + schema version
  state          ENUM('in_progress','completed') NOT NULL,
  response_code  SMALLINT NULL,
  response_body  JSON NULL,
  created_at     DATETIME(6) NOT NULL,
  expires_at     DATETIME(6) NOT NULL,
  UNIQUE KEY uq_idem (scope_hash, key_hash),
  KEY idx_idem_expiry (expires_at)
)
```
- Claimed inside the booking transaction before any state change.
- Same scope + key + fingerprint returns the stored response; same key with a different fingerprint returns `409 IDEMPOTENCY_CONFLICT`.
- Retention: 90 days minimum, or the PSP reconciliation horizon if longer.
- Expired rows are purged by a scheduled job, never by the request path.

## 6. Journal posting and immutability

- One service (`JournalPoster`) owns every posting; no other code inserts into `journal_entries`/`journal_lines`.
- Posting runs in one transaction: lock the source idempotency scope, insert the entry and all lines, validate that each line has exactly one non-zero side, that every line's currency matches its account, and that debits equal credits per currency, then flip `state` to `posted` and commit.
- `journal_entries.state` transitions `draft → posted` only; posted rows are immutable.
- Immutability is enforced by a `BEFORE UPDATE`/`BEFORE DELETE` trigger that raises an error when `OLD.state = 'posted'`, plus a database user that lacks `UPDATE`/`DELETE` on those tables in production.
- Corrections are reversal entries referencing the original entry; a reversal must reference a posted entry and must itself balance.
- `UNIQUE(source_type, source_id, event_type, currency)` prevents duplicate effects from retries.

## 7. Booking transaction checklist

Every booking writer must, in one transaction: validate authorisation → claim idempotency → lock slot row `FOR UPDATE` → verify schedule/slot/offering/provider consistency → expire stale holds under the same lock → take doctor guard locks in order → insert appointment + reservation + occupancy + obligation + history + outbox → commit. No HTTP, PSP, SMS, email or queue publish inside the transaction.

## 8. Open items that block migrations

1. `[decision]` `service_date` derivation for a booking that starts before midnight and ends after: the guard rows must cover both dates, and the occupancy range is stored in UTC. Confirmed by test, not by inspection.
2. `[decision]` Whether `doctor_schedule_guards` is written by the schedule generator as well as by booking writers. Proposal: yes, pre-create guards for the next 90 days so booking never races on guard creation.
3. `[open — owner/legal]` G-01..G-07 remain unresolved; the schema keeps provider-direct payment and agreement-driven commission configurable and invents no rate or legal conclusion.
