# ClinicFlow — Physical Database Design v2 (MySQL 8.4 LTS / InnoDB)

**Normative implementation baseline:** Egypt-first marketplace; Laravel modular monolith; MySQL 8.4 LTS with InnoDB; clinic-direct collection; agreement-driven commission; patient-authorized longitudinal record.

**Status:** Design specification only. SQL examples are patterns, not executed migrations or proof of correctness. All integration and concurrency tests must run against MySQL 8.4/InnoDB.

## 1. Platform contract

- Engine: MySQL 8.4 LTS, InnoDB for every transactional table. Do not mix engines.
- Character set/collation: utf8mb4 for text. UUIDs use CHAR(36) CHARACTER SET ascii COLLATE ascii_bin initially for Laravel interoperability; evaluate BINARY(16) only with an explicit conversion strategy.
- Store instants as DATETIME(6) in UTC. Set application and DB connection timezone to UTC. Store IANA branch timezone separately and calculate local recurring schedules explicitly.
- Money: BIGINT integer minor units plus ISO currency; never FLOAT/DOUBLE.
- JSON columns are for validated metadata, not relational authorization facts.
- Provider is tenant. Every tenant-owned entity carries provider_id, UNIQUE(provider_id,id), and composite foreign keys to provider-owned parents.
- MySQL/InnoDB is authority for booking capacity, payment facts, consent and access decisions. Redis is never authority.
- Enforce tenant boundaries through MySQL composite foreign keys, provider-scoped repository/query policies, server-side authorization, and negative cross-tenant tests. Enforce tenant boundaries through composite FKs, provider-scoped repository/query policies, server-side authorization, and negative cross-tenant tests.

## 2. Release-one policy

| Concern | Normative default |
|---|---|
| Slot capacity | 1; slot row lock serializes claims |
| Blocking reservation states | held, pending_approval, confirmed |
| Online payment hold | 10 minutes |
| Clinic approval hold | 30 minutes |
| Doctor occupancy | Half-open [start,end), including pre/post buffers; global across branches |
| Approval + online | Approval first, then 10-minute payment hold |
| Instant + online | 10-minute hold; confirm only after verified PSP success |
| Pay at clinic | Appointment may confirm unpaid; authorized employee records collection |
| Payments | One full obligation; no installments/partial payment |
| Late capture | Reconciliation/refund exception; never silently recreate booking |
| Commission | Only signed, effective, unambiguous agreement; separately invoiced |
| Clinical history | Explicit patient authorization to named doctor/provider, purpose, categories and period |
| Current encounter | Scoped to treating doctor and valid encounter/care context |
| Emergency access | Break-glass disabled pending signed legal/clinical policy |
| Patient eligibility | Self-managed adults only |
| Clinic funds | Collected directly by clinic PSP merchant; no platform wallet, escrow, pooling or payouts |

## 3. Tenant integrity

For each provider-owned parent table:
- Primary key id.
- UNIQUE(provider_id,id).
- Every child repeats provider_id and uses composite FK (provider_id,parent_id) -> parent(provider_id,id).
- Tenant-scoped unique constraints for external IDs, codes and business identifiers.
- Validate doctor affiliation, branch ownership and service ownership through relational constraints plus server policy.
- Never assume globally unique UUIDs remove the need for tenant-consistent FKs.

## 4. MySQL-specific booking correctness

### 4.1 Slot capacity and conditional uniqueness

MySQL has no partial unique indexes. Use stored generated nullable columns to enforce at most one active reservation per slot and appointment:

```sql
ALTER TABLE appointment_reservations
  ADD COLUMN active_slot_id CHAR(36)
    GENERATED ALWAYS AS (
      CASE WHEN state IN ('held','pending_approval','confirmed')
           THEN slot_id ELSE NULL END
    ) STORED,
  ADD COLUMN active_appointment_id CHAR(36)
    GENERATED ALWAYS AS (
      CASE WHEN state IN ('held','pending_approval','confirmed')
           THEN appointment_id ELSE NULL END
    ) STORED,
  ADD UNIQUE KEY uq_reservation_active_slot (provider_id, active_slot_id),
  ADD UNIQUE KEY uq_reservation_active_appointment (provider_id, active_appointment_id);
```

Use NOT NULL provider_id. Verify generated-column/index behavior on the exact MySQL 8.4 patch release during prototype. Slot claims still lock the authoritative slot row with SELECT ... FOR UPDATE. Unique indexes are the final guard; they do not replace transaction protocol.

### 4.2 Atomic booking transaction

All booking writers use one Laravel BookingService and one InnoDB transaction:

1. Validate request shape and compute canonical idempotency fingerprint.
2. Claim actor + operation + idempotency key in a unique table row.
3. Lock target slot row using SELECT ... FOR UPDATE.
4. Lock doctor/date guard rows (section 4.3) in deterministic order.
5. Read authoritative state from primary using a locking/current read.
6. Expire stale holds under the same locks; update reservation state and slot occupancy consistently.
7. Validate provider, branch, offering, schedule version, doctor affiliation, slot state, database UTC time, capacity and policy.
8. Check doctor overlap.
9. Insert appointment, reservation, doctor occupancy, payment obligation, history and outbox rows.
10. Persist idempotent response and commit.

Never call PSP, SMS, email or other network services inside this transaction. Create checkout only after commit. Redis locks are optional optimizations and never correctness controls. Same key + same payload returns same outcome; same key + different payload returns HTTP 409.

### 4.3 Doctor overlap without exclusion constraints

MySQL has no native exclusion constraint for arbitrary time ranges. Serialize all occupancy mutations using stable guard rows.

```sql
CREATE TABLE doctor_schedule_guards (
  doctor_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  service_date DATE NOT NULL,
  PRIMARY KEY (doctor_id, service_date),
  CONSTRAINT fk_doctor_guard_doctor
    FOREIGN KEY (doctor_id) REFERENCES doctor_profiles(id)
) ENGINE=InnoDB;

CREATE TABLE doctor_occupancy_blocks (
  id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
  doctor_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  appointment_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  occupied_start DATETIME(6) NOT NULL,
  occupied_end DATETIME(6) NOT NULL,
  status VARCHAR(20) NOT NULL,
  UNIQUE KEY uq_occupancy_appointment (appointment_id),
  KEY ix_doctor_occupancy_overlap
    (doctor_id, status, occupied_start, occupied_end),
  CHECK (occupied_end > occupied_start),
  CONSTRAINT fk_occupancy_doctor
    FOREIGN KEY (doctor_id) REFERENCES doctor_profiles(id),
  CONSTRAINT fk_occupancy_appointment
    FOREIGN KEY (appointment_id) REFERENCES appointments(id)
) ENGINE=InnoDB;
```

Protocol:
- Derive every affected service_date using the doctor's branch IANA timezone. If occupied interval crosses local midnight, include every affected date.
- Ensure each guard row exists using INSERT ... ON DUPLICATE KEY UPDATE with a no-op update.
- SELECT each guard row FOR UPDATE in deterministic (doctor_id, service_date) order.
- With guards held, query active occupancy for overlap: occupied_start < requested_end AND occupied_end > requested_start. If any row exists, reject.
- Insert/update occupancy in the same transaction.
- Cancellation/expiry/status changes and rescheduling must acquire the same guard rows before mutation. Reschedule locks all old and new guard rows in sorted order, checks target, reserves target, then releases old occupancy atomically.
- No alternate write path may create or modify doctor occupancy.
- For intervals spanning dates, lock all touched dates. Define a bounded maximum appointment duration and buffer policy.
- The guard-row lock is the correctness mechanism; the range query index improves lookup. Test concurrent bookings across different clinics for the same doctor and overlapping intervals.

This design serializes same-doctor schedule mutations and may create contention for hot doctors. Measure lock waits and throughput; do not weaken the invariant to improve benchmarks.

### 4.4 Lock ordering and deadlocks

Document one global lock order, for example: idempotency row -> slot rows sorted by ID -> doctor/date guard rows sorted by doctor/date -> appointment/reservation rows -> obligation rows. Every code path must obey it. Retry deadlock victims a small bounded number of times with jitter and the same idempotency key. Never blindly retry non-idempotent external effects.

## 5. Consent and clinical authorization

Canonical entities: patient_consents, immutable consent_versions, consent_evidence, patient_consent_scopes and effective_record_grants (projection only), plus append-only clinical_access_audit.

Every sensitive read checks authoritative consent version and scope: patient, named doctor, provider, purpose, category, effective period, revocation, active doctor membership and clinical capability. Revocation must block subsequent reads and invalidate projections/caches. Fail closed if evidence or policy cannot be verified. Platform admins and booking employees have no default clinical access. Signed records are amended, not silently overwritten.

## 6. Payments and finance

- Clinic's own PSP merchant/submerchant account receives patient proceeds directly. No platform custody, split or payout in release one.
- Verify webhook signature, timestamp, replay window, event ID, merchant, amount, currency, provider and obligation; deduplicate by unique provider event identity.
- One obligation cannot be settled twice across online and pay-at-clinic channels.
- Store no PAN/CVV or raw banking credentials.
- Commission agreement versions are signed, effective-dated and non-overlapping at the same precedence.
- No active agreement means no assessment; create a finance exception.
- Journal posting is one controlled transactional service: lock source idempotency key, insert journal and lines, validate positive debit/credit exclusivity and currency, verify total debits equal credits per currency, then mark posted and commit.
- Enforce posting through a narrowly privileged transactional application path or stored procedure where appropriate, transactional validation, immutable posted-row triggers/privileges, and exhaustive negative tests. Enforce posting through a narrowly privileged application DB role/stored procedure where appropriate, transactional validation, immutable posted-row triggers/privileges, and exhaustive negative tests. Corrections use reversal journals.

## 7. Indexing and query strategy

Use MySQL `EXPLAIN ANALYZE` on production-like data. Candidate indexes:
- offerings: (provider_id, branch_id, status, service_id)
- open slots: (provider_id, offering_id, status, starts_at)
- patient timeline: (patient_id, starts_at, id)
- branch agenda: (provider_id, branch_id, starts_at, id)
- doctor agenda/overlap: (doctor_id, status, occupied_start, occupied_end)
- expiring holds: (state, expires_at, slot_id)
- PSP reconciliation: unique(gateway, merchant_account_id, external_reference)
- outbox: (published_at, next_attempt_at, occurred_at)
- consent: (patient_id, doctor_id, provider_id, purpose, status, expires_at)
- audit: (patient_id, occurred_at), (actor_id, occurred_at)
- journal dedupe: unique(source_type, source_id, event_type, currency)

MySQL has no partial indexes. Where conditional uniqueness is required, use generated nullable columns with unique indexes and test NULL semantics. Use generated nullable columns with unique indexes for conditional uniqueness, and test NULL semantics.

Use keyset pagination with stable cursors, max page size 100 (25 clinical). Prevent N+1 through eager loading, batched relationship loading, projections and query-count budgets. Cache only advisory discovery/read models, never booking capacity, payment authority or consent allow decisions.

## 8. Outbox, idempotency and files

- Idempotency key is HMAC-hashed; scope actor + operation + key hash; fingerprint canonical request + schema version.
- Outbox is inserted in the same transaction as state changes; consumers are at-least-once and idempotent.
- Private quarantine upload -> malware scan -> clean/rejected -> immutable object version/checksum. Authorized short-lived downloads only.
- No PHI in logs, traces, push notifications or analytics.

## 9. Migrations and operations

- Use Laravel migrations targeting MySQL 8.4/InnoDB only.
- MySQL DDL may implicitly commit and acquire metadata locks. Document table size, lock risk, online DDL support, deploy order and forward-fix strategy per migration.
- Use expand -> backfill -> validate -> contract. Do not assume transactional DDL; use MySQL-compatible syntax.
- Never run migrations against production during development.
- Backups: encrypted full/incremental backups plus continuous binary log archiving for point-in-time recovery. Test restores.
- Read replicas only for stale-tolerant directory/reporting. Booking, consent revocation, authorization and payment verification read primary.
- Monitor deadlocks, lock waits, InnoDB history list/undo pressure, buffer pool, slow queries, replication lag, binary log/backup health and connection saturation.

## 10. Required proof before calling booking safe

On disposable MySQL 8.4/InnoDB:
- Composite FK rejects cross-provider parent references.
- Generated-column unique indexes reject duplicate active slot/appointment reservations.
- At least 100 concurrent same-slot attempts produce at most one active winner.
- Concurrent overlapping appointments for one doctor across different providers/branches produce no overlap.
- Race tests cover expiry, approval, cancel, reschedule, online payment success/late capture and pay-at-clinic.
- Deadlock retry remains idempotent.
- Consent revocation blocks subsequent reads through API and file paths.
- Journal cannot post unbalanced and posted rows cannot be mutated.
- Fresh-install/upgrade migration rehearsal and backup restore pass.

**No prototype, test, benchmark, compliance review or production readiness is claimed by this document.**
