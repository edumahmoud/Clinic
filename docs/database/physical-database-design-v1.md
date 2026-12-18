# ClinicFlow — Physical Database Design v2 (MySQL 8.4 LTS / InnoDB)

**Baseline:** Egypt-first marketplace; Laravel modular monolith; MySQL 8.4 LTS/InnoDB; clinic-direct collection; agreement-driven commission; patient-authorized longitudinal record.  
**Status:** Normative design contract for implementation planning. It is not executed SQL, a tested prototype, or production certification.

## 1. Platform contract
- MySQL 8.4 LTS; pin exact managed version before migrations; UTF-8; UTC DB sessions.
- UUID primary keys; DATETIME(6) stored and interpreted as UTC for instants; branch IANA timezone + local wall-clock rules for recurring schedules.
- Money is integer minor units + ISO currency; never float.
- No database extension is required for the core booking model.
- Provider is tenant. Every provider-owned row has provider_id and tenant-consistent composite FKs.
- MySQL/InnoDB is authority for booking capacity, financial facts, consent, and access decisions. Redis is never authority.
- MySQL does not provide MySQL 8.4 LTS/InnoDB-style RLS. Tenant isolation is enforced by composite foreign keys, mandatory provider-scoped repositories/policies and cross-tenant negative tests.

## 2. Closed release-one policy decisions

| Concern | Normative default |
|---|---|
| Consent/grant | Consent evidence/version is canonical proof. Effective grants are projections referencing consent version, never independent authority. One authorization service evaluates all clinical reads/exports. Projection mismatch or evidence lookup failure denies. |
| Slot capacity | Capacity 1. Slot row lock serializes all booking writers. Partial unique index allows one active blocking reservation per slot and appointment. |
| Blocking reservation states | held, pending_approval, confirmed. released, expired and completed do not block future capacity. |
| Temporary expiry | Online checkout hold 10 minutes. Clinic approval request 30 minutes. Provider may configure shorter/longer only within platform bounds. Database time decides expiry under the slot lock. |
| Doctor occupancy | Half-open range [start,end), includes pre/post buffers. Global exclusion by doctor across clinics/branches. |
| Approval + online pay | Approval first (30-minute request hold); after approval create checkout and 10-minute payment hold. |
| Instant + online pay | Create 10-minute hold; confirm only after verified gateway success. |
| Pay at clinic | Appointment may confirm while obligation remains unpaid; authorized branch employee records collection. |
| Payment scope | One full payment obligation per appointment; no partial/installment payment in release one; one successful capture. |
| Late capture | If reservation expired, never silently rebook; create reconciliation case and refund/manual exception workflow. |
| Commission | No signed, effective, unambiguous agreement means no assessment; create finance exception, never invent a rate. Separately invoice/collect; no netting clinic proceeds. |
| Clinical access | Prior history requires current patient authorization to named doctor + provider + purpose + data categories + period. Booking staff/platform admin have no clinical access. |
| Current encounter | Treating doctor can access only entries of that encounter with active clinical capability and valid treatment relationship; no implied historical access. |
| Emergency | Break-glass disabled until legal/clinical policy is signed. Platform admin has no clinical bypass. |
| Patient eligibility | Self-managed adults only in release one. Dependents/minors disabled until verified legal and clinical workflow is approved. |
| Collection channel | Channel becomes immutable once collection starts/succeeds. PSP capture and pay-at-clinic receipt are distinct facts and cannot settle the same obligation twice. |
| Schedule generation | Unique offering + schedule version + start instant; idempotent. Never move existing appointments by regenerating slots. |

These are safe product/engineering defaults, not substitutes for legal, clinical, tax, or PSP approval.

## 3. Tenant key matrix

For every tenant-owned table declare UNIQUE(provider_id,id). Every reference to a provider-owned parent uses a composite FK (provider_id,parent_id) -> parent(provider_id,id).

| Family | Required consistency |
|---|---|
| branches, memberships, staff, roles | provider + user/membership |
| doctor affiliations | provider + doctor |
| services, offerings | provider + service; provider + branch; provider + verified doctor affiliation |
| schedules, exceptions, slots | provider + offering + schedule version |
| appointments | provider + patient + branch + offering + slot; patient/doctor identity checked against valid relation |
| reservations | provider + appointment + slot; reservation patient equals appointment patient |
| payment obligation/attempt/transaction | provider + appointment + merchant account + currency |
| clinic collections | provider + obligation + branch + collector membership |
| commission | provider + doctor + agreement + appointment/charge + liable party |
| clinical encounters/entries | patient + provider + branch + treating doctor + encounter |
| financial journal | ledger owner + account + provider attribution; cross-owner postings explicitly modeled |

Global user/patient/doctor identity is not itself tenant-owned. Provider membership, affiliation, care relationship and authorization must be validated server-side.

## 4. Normative MySQL 8.4 / InnoDB patterns

### Tenant keys
```sql
CREATE TABLE providers (
  id CHAR(36) UUID (ASCII/binary collation) PRIMARY KEY,
  status text NOT NULL CHECK (status IN ('pending','active','suspended','closed')),
  default_currency char(3) NOT NULL CHECK (default_currency ~ '^[A-Z]{3}$')
);
CREATE TABLE branches (
  id uuid PRIMARY KEY,
  provider_id uuid NOT NULL REFERENCES providers(id) ON DELETE RESTRICT,
  timezone text NOT NULL DEFAULT 'Africa/Cairo',
  status text NOT NULL CHECK (status IN ('active','inactive')),
  UNIQUE(provider_id,id)
);
```
Every child table repeats provider_id, declares UNIQUE(provider_id,id), and uses composite FKs for all provider-owned parents. Add tenant-scoped unique constraints to external IDs and business codes.

### Reservation capacity
```sql
CREATE UNIQUE INDEX uq_reservation_active_appointment
ON appointment_reservations(provider_id, appointment_id)
WHERE state IN ('held','pending_approval','confirmed');

CREATE UNIQUE INDEX uq_reservation_active_slot
ON appointment_reservations(provider_id, slot_id)
WHERE state IN ('held','pending_approval','confirmed');
```
All booking writers call one Laravel BookingService. Transaction: begin; claim idempotency key; lock slot FOR UPDATE; validate provider/offering/schedule/status/time; expire stale holds under same lock; insert appointment, reservation, occupancy, obligation, histories, outbox and idempotency result; commit. No gateway/SMS/email/network calls inside transaction. Unique indexes are the final safety net; Redis locks are not used as correctness controls.

### Doctor overlap
```sql
-- MySQL 8.4 / InnoDB; no PostgreSQL extensions IF NOT EXISTS InnoDB doctor guard-row lock protocol;
CREATE TABLE doctor_occupancy_blocks (
 id uuid PRIMARY KEY,
 doctor_id uuid NOT NULL REFERENCES doctor_profiles(id) ON DELETE RESTRICT,
 appointment_id uuid NOT NULL UNIQUE REFERENCES appointments(id) ON DELETE RESTRICT,
 occupied_range tstzrange NOT NULL,
 CHECK (NOT isempty(occupied_range)),
 CHECK (lower_inc(occupied_range) AND NOT upper_inc(occupied_range)),
 EXCLUDE USING gist (doctor_id WITH =, occupied_range WITH &&)
);
```
Range is [appointment_start - pre_buffer, appointment_end + post_buffer). It is global per doctor, independent of clinic/branch. Release the active block in the same transaction as cancellation/expiry and append immutable occupancy history. Reschedule locks old and target slot/resource IDs in sorted order, reserves target before releasing old, and commits all-or-nothing.

### Consent and clinical authorization
Canonical entities: patient_consents; consent_versions; consent_evidence; patient_consent_scopes (named doctor/provider/purpose/category allow-list/starts/expires/revoked); effective_record_grants (projection only); clinical_access_audit (append-only).
Authorization checks active user, active doctor/provider membership, clinical capability, exact patient/doctor/provider/purpose/category match, consent version/status/expiry, record visibility, and current encounter/care context. Revoke increments consent version, invalidates caches, emits outbox event. Sensitive reads re-check authoritative state; fail closed if policy/evidence unavailable. Audit actor, patient, doctor, provider, resource category/id, action, purpose, consent version, policy version, outcome, timestamp and trace ID; never include clinical payload.

### Financial journals
Only one privileged posting operation can post journals. In one transaction: lock source idempotency key; insert draft journal + all lines; validate each line has exactly one positive debit/credit; validate currency matches account; validate total debits equal credits per currency; transition to posted; commit. Use deferred constraint trigger or a tightly controlled SECURITY DEFINER function with fixed search_path and explicit grants. A row CHECK alone cannot enforce aggregate balance. Block UPDATE/DELETE of posted journals/lines at DB privilege/trigger level. Corrections are reversal journals. Unique source type/id + event type + currency prevents duplicate effects.

## 5. Payments and commission
- Provider merchant account binds provider to PSP merchant/submerchant ID, KYC state, currency, settlement reference token, supported capabilities and effective period. Never store PAN/CVV or raw bank credentials.
- Payment attempt references merchant account owned by same provider as obligation.
- External transaction identity unique within gateway + merchant account + event identity.
- Webhook validates signature, timestamp tolerance, replay/event ID, merchant, amount, currency, provider and obligation.
- In-clinic collection records branch, authorized collector, receipt sequence, method, amount/currency and immutable correction/refund facts.
- Commission agreement precedence: exact provider+doctor+service > provider+doctor > explicitly permitted provider-wide. Overlapping active versions at same specificity are forbidden.
- No matching signed agreement: no assessment + finance exception.
- Snapshot version, liable party, basis, rate/fixed amount, currency, rounding, trigger, tax/fee treatment and refund/cancellation/no-show/chargeback rules.
- Recommended contract template: commission earned on completed appointment; basis is agreed consultation fee excluding separately stated tax; gateway fees excluded unless contract says otherwise; platform service invoiced separately. This is not a tax/legal conclusion.

## 6. Index/query catalogue
Candidate indexes must be confirmed with production-like `EXPLAIN ANALYZE` (MySQL syntax; do not use PostgreSQL-only `BUFFERS`).

| Query | Candidate |
|---|---|
| Offerings by provider/branch | (provider_id,branch_id,status,service_id) |
| Open slots by offering/time | (provider_id,offering_id,status,starts_at) partial status=open |
| Patient timeline | (patient_id,starts_at DESC,id DESC) |
| Branch agenda | (provider_id,branch_id,starts_at,id) partial active states |
| Doctor agenda | (doctor_id,starts_at,id) |
| Expiring holds | (expires_at,slot_id) partial blocking temporary states |
| PSP reconciliation | UNIQUE(gateway,merchant_account_id,external_reference) |
| Outbox poll | (next_attempt_at,occurred_at) partial unpublished |
| Consent lookup | (patient_id,doctor_id,provider_id,purpose,status,expires_at) |
| Access audit | (patient_id,occurred_at DESC), (actor_id,occurred_at DESC) |
| Journal source dedupe | UNIQUE(source_type,source_id,event_type,currency) |
| Commission receivables | (provider_id,liable_party_id,status,due_at) |

All high-volume lists use keyset pagination with stable cursor and max page size 100 (smaller for clinical endpoints). Avoid deep OFFSET. Prevent N+1 using explicit eager-load plans, batched relationship loading, projection queries and query-count budgets. Cache is advisory for discovery only, never booking/consent/authorization authority.

## 7. Outbox, idempotency and files
- Idempotency key is HMAC-hashed; scope actor + operation + key hash; fingerprint canonical request + schema version. Same fingerprint returns same result; mismatch returns 409.
- Payment/booking idempotency retention is at least 90 days or longer PSP replay/reconciliation horizon.
- Outbox inserted in same transaction as state change; event ID + aggregate version + schema version; payload allow-listed and contains no clinical text/secrets.
- At-least-once delivery; consumer inbox unique (consumer,event_id); exponential backoff+jitter; bounded retries; dead-letter and audited manual replay.
- File lifecycle: private quarantine upload -> malware scan -> clean/rejected -> attach immutable object version/checksum to record version. Short-lived authorized download or controlled streaming only; never public buckets. Audit reads/exports. Signed records cannot point to mutable object content.

## 8. Migration order
1. Extensions/reference tables.
2. Identity/provider tenancy.
3. Memberships, roles, branches, specialties, credentials.
4. Services, offerings, schedules, exceptions, generation, slots.
5. Appointments, reservations, occupancy, histories, idempotency.
6. Merchant accounts, obligations, attempts, transactions, clinic collections.
7. Commission agreements, assessments, invoices/receivables.
8. Accounts, journals, lines, posting enforcement.
9. Encounters, record entries/versions, typed facts, consent/evidence/grants/audit.
10. Files, outbox/inbox, notifications, compliance and incidents.
11. Validate constraints/indexes and rehearse migrations on production-like copy.

Use expand -> backfill -> validate -> contract. Prefer forward-fix for destructive changes. Every migration documents lock risk, duration, online index strategy, data-loss boundary and deploy ordering.

## 9. Operations and recovery
- Encrypted point-in-time recovery using MySQL binary logs + full/incremental backups; separate security account/project; immutable backup retention.
- Planning targets only: RPO <= 5 min, RTO <= 60 min for booking/payment core; approve with business/legal/clinical owners.
- Quarterly restore drill and before major migration; verify login, bookings, journal balance, file checksums and audit continuity.
- Alert on replication lag, lock waits/deadlocks, pool saturation, autovacuum lag, bloat, slow queries, backup/binary log/backup failure and storage headroom.
- Read replicas only for stale-tolerant discovery/reporting. Never for booking, consent revocation, authorization, payment verification or read-after-write balance.
- Transaction pooling only after Laravel prepared statements and transaction-local context behavior are tested. No session-scoped tenant context.

## 10. Exit criteria before migrations
A disposable MySQL 8.4/InnoDB prototype must prove cross-tenant FK rejection, generated-column conditional unique capacity, doctor guard-row serialization and overlap rejection, 100+ concurrent same-slot requests with one winner, expiry/approval/cancel/payment/reschedule race behavior, balanced-journal enforcement, immediate consent revocation across API/cache/files, migration rehearsal, restore drill and workload-derived query SLOs.

**No prototype or test execution is claimed by this document.**
