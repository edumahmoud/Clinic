> **Archived review record — historical baseline.** This document preserves the findings and review history as originally recorded. Its database-engine-specific implementation recommendations predate the accepted MySQL 8.4 LTS/InnoDB decision and are not implementation instructions. For current database behavior, follow [the MySQL engine decision](../architecture/database-engine-decision-mysql-84.md) and [the physical database design](../database/physical-database-design-v2.md). No product decisions, release-one scope, booking states, or hold durations are changed by this archive restoration.

# ClinicFlow — Database Architecture Review v2

**Review date:** 18 December 2026  
**Reviewed baseline:** `design/erd-dictionary-v2`  
**Inputs:** Logical ERD v2, Data Dictionary v2, ERD v2 Decisions and Open Gates, Egypt Regulatory & Commercial Design Research v1.  
**Status:** Architecture review findings and implementation gates. This is not a migration specification, legal opinion, clinical protocol, or production-readiness certification.

## 1. Executive assessment

ERD v2 is a materially stronger logical baseline: provider tenancy is explicit, appointment and reservation are separated, doctor occupancy is modeled independently from slot capacity, payment and appointment lifecycles are decoupled, clinical facts are typed, and financial postings are intended to be immutable.

**Recommendation: conditional approval of the logical direction only; do not start production migrations yet.** The current documents still leave several integrity rules underspecified or contain overlapping concepts that could produce inconsistent implementations. Resolve the P0/P1 items below, then produce a physical PostgreSQL design and concurrency/security test specification before migration work.

No application code, SQL migration, production configuration, or deployment was changed as part of this review.

## 2. Findings by severity

### P0 — Must resolve before schema implementation

#### DB-01 — Canonical consent and record-access authorization are overlapping
**Evidence:** The dictionary defines both `provider_record_access_grants` and `consent_records / consent_versions`, plus `consent_evidence`. The ERD separately models provider record grants and consent records.

**Risk:** Two records may disagree about whether a doctor can read history; revocation or expiry may update one path while another still authorizes access. A consent record is also not automatically equivalent to an authorization grant.

**Required correction:**
- Define one canonical authorization decision path for prior-history reads and exports.
- Keep consent evidence/versioning as proof of the patient's recorded choice; derive or materialize the effective grant from that evidence through a single domain service.
- Specify precedence for revoke, expiry, patient account restriction, doctor credential suspension, provider membership termination, and clinic/doctor scope changes.
- Enforce the same policy service for API reads, downloads, exports, background jobs, search indexes, and cached data.
- Deny access when the policy service or required evidence is unavailable.

**Acceptance tests:** grant → permitted read; wrong doctor/provider/purpose/category → denied; expiry → denied; revocation → denied immediately; replayed consent event → no duplicate grant; stale cache → cannot preserve access; export and background-job paths obey the same rule.

#### DB-02 — Cross-tenant integrity must cover every relationship edge, not only selected parent rows
**Evidence:** Shared conventions require provider_id and composite FKs, while the ERD describes appointment references to patient/provider/branch/doctor/offering/slot and reservation references to appointment and slot. The exact composite key matrix is not enumerated.

**Risk:** A valid UUID from another provider can be combined with a local appointment, branch, offering, slot, merchant account, or financial account. Application-level checks alone are insufficient protection against bugs and background jobs.

**Required correction:**
- Publish a table-by-table tenant key matrix identifying each tenant-owned row, its provider key, candidate unique key, and every composite FK.
- Include provider consistency for branch ↔ offering ↔ service ↔ doctor-service-branch ↔ schedule ↔ slot ↔ appointment ↔ reservation.
- Ensure reservation patient/provider/appointment/slot values cannot diverge from their referenced records; avoid duplicating derivable tenant columns unless composite FKs enforce equality.
- Ensure payment obligation, payment attempt, transaction, clinic collection and merchant account all resolve to the same provider and currency.
- Ensure commission agreement, assessment, receivable, invoice and payment cannot cross provider/doctor/service scope.
- Include tenant scope in all unique external-reference constraints where required.

**Acceptance tests:** attempt every cross-provider FK combination directly at database level and assert rejection, including service-role/background-job paths.

#### DB-03 — Slot capacity and active reservation uniqueness need exact database definitions
**Evidence:** The dictionary requires partial unique constraints for active blocking reservations per appointment and active slot capacity claims; ERD states slot capacity is one in release one. Exact blocking states and index predicates are not specified.

**Risk:** Concurrent requests may overbook a slot, or stale held/pending rows may block capacity indefinitely. A reservation state transition may free a slot incorrectly.

**Required correction:**
- Define the exact capacity-consuming reservation states. At minimum distinguish temporary holds, pending approval, confirmed, and terminal/released states.
- Add a database-enforced unique active claim per slot for capacity=1, with an explicit partial-index predicate.
- Define expiry semantics and a transaction that atomically expires a hold and releases its occupancy before a competing claim succeeds. Do not rely on a background job running on time.
- Specify whether a pending-approval request consumes slot capacity and its maximum lifetime.
- Keep reservation history append-only while only one active reservation per appointment and one active capacity claim per slot can exist.

**Acceptance tests:** high-concurrency same-slot claims; hold expiry racing a new claim; approval racing expiry; cancellation racing confirmation; retries with same and different idempotency fingerprints.

#### DB-04 — Doctor occupancy exclusion must include the actual clinical blocking interval
**Evidence:** Doctor occupancy uses `tstzrange` and GiST exclusion by doctor_id + overlap. Offering duration and buffers are separate fields.

**Risk:** Excluding overlap only on appointment start/end permits adjacent appointments to violate configured pre/post buffers. Conversely, inconsistent range boundaries may reject valid back-to-back appointments.

**Required correction:**
- Define occupied range calculation from appointment snapshot duration plus pre/post buffers and any approved room/equipment constraints.
- Define interval semantics consistently (recommend half-open `[start,end)`) and document timezone-to-instant conversion.
- Specify which statuses create and release an occupancy block, including pending approval, held, confirmed, cancelled, no-show and completed.
- Prototype `btree_gist` and the exclusion constraint on the selected PostgreSQL major version.
- Ensure reschedule acquires old and target resources in deterministic order and changes both atomically.

**Acceptance tests:** overlapping doctor appointments across different clinics/branches; buffer collisions; boundary-touching intervals; DST/timezone cases; reschedule and cancellation races.

#### DB-05 — Financial journal balancing and immutability require a database enforcement design
**Evidence:** The dictionary says posted journals balance per currency and lines are immutable, while journal lines are separate rows. A normal row CHECK cannot enforce aggregate balance across all lines.

**Risk:** An incomplete or unbalanced journal can be committed; a posted journal may be modified through an alternate write path.

**Required correction:**
- Define a single posting transaction/procedure or trusted domain writer that inserts the complete journal and lines atomically.
- Enforce at commit (e.g. deferred constraint trigger or equivalent controlled posting mechanism) that each posted journal balances per currency and each line has exactly one positive debit/credit side.
- Define allowed journal state transitions and block UPDATE/DELETE of posted journals and lines; corrections must use compensating/reversal postings.
- Specify account ownership and provider attribution rules, including platform commission receivables versus clinic collections.
- Define uniqueness/idempotency for source event + event type + currency and safe handling of partial retries.
- Keep clinic appointment proceeds out of platform payout liabilities in release one.

**Acceptance tests:** incomplete journal rejected; unbalanced journal rejected at commit; duplicate source event creates no second posting; posted line update/delete rejected; reversal produces balanced compensating entries.

### P1 — Must resolve before migrations are approved

#### DB-06 — Appointment, reservation and payment state machines need one normative transition contract
**Evidence:** ERD lists reservation states and separates appointment/payment lifecycles; the decisions document gives a recommended four-case booking/payment truth table but not a complete transition matrix.

**Risk:** Different API handlers, workers and webhook paths can implement conflicting transitions, e.g. payment verified after hold expiry or clinic approval after cancellation.

**Required correction:**
- Publish explicit transition tables for appointment, reservation, payment obligation, payment attempt and payment transaction.
- Define legal cross-state invariants (e.g. a verified capture cannot confirm an expired/released booking; a cancelled appointment cannot be silently re-confirmed).
- Define authority and ordering for PSP webhook, synchronous verify, scheduled reconciliation, staff action and patient action.
- Make state transition + history + outbox insertion one database transaction.
- Define compensation/refund policy for late captures and provider rejection/expiry before any payment-first flow is enabled.

#### DB-07 — Payment and clinic collection facts need a canonical reconciliation model
**Evidence:** The dictionary contains payment transactions and clinic collections, and provider merchant accounts; clinic direct collection is the approved product model.

**Risk:** The same appointment may be counted twice (gateway capture plus manual clinic receipt), or a manual receipt may be treated as a gateway settlement. Refund/chargeback and reconciliation evidence can become detached from the collecting clinic.

**Required correction:**
- Define separate source types for PSP capture/refund/fee/chargeback and in-clinic cash/card/other collection.
- State whether `clinic_collections` is the canonical record for pay-at-clinic only, or a normalized collection record for both channels. Avoid duplicate monetary truth.
- Add unique source identities and provider/merchant/currency scope for every external transaction.
- Define partial payments and multiple captures as explicitly unsupported in release one, or model them deliberately; do not leave behavior implicit.
- Document how the clinic's PSP settlement report is reconciled without ClinicFlow holding clinic proceeds.

#### DB-08 — Commission agreement scope and version selection are ambiguous
**Evidence:** Agreement is scoped to provider, doctor and optional service; versions are effective-dated and snapshotted.

**Risk:** Two agreements can match the same appointment, or no agreement matches; updates may retroactively change commission liability.

**Required correction:**
- Define deterministic agreement selection precedence (exact service/doctor/provider scope) and prohibit ambiguous overlapping active agreements for the same scope and effective period.
- Define behavior when no signed active agreement exists: recommended default is no commission assessment and an explicit operational exception, not an invented default rate.
- Snapshot agreement version, liable party, calculation inputs, currency and rounding rule at the charge/booking event.
- Specify rounding, fixed/hybrid calculation order, minimum/maximum, tax basis and refund/chargeback reversal policy in each agreement version.
- Ensure commission collection is separate from clinic proceeds unless a future legally and contractually approved flow changes the model.

#### DB-09 — Consent, grant and clinical access audit schemas need normalized semantics
**Evidence:** Consent evidence, consent records/versions, access grants and clinical access audit contain overlapping recipient, purpose, scope and policy fields.

**Risk:** The audit trail may record a successful decision without enough immutable evidence to reconstruct why it was allowed, or may duplicate sensitive clinical content.

**Required correction:**
- Define canonical identifiers linking consent version → evidence → effective grant → authorization decision → audit event.
- Store decision outcome, policy version, resource category, actor, named doctor, provider, purpose, grant reference, timestamp and correlation/trace ID.
- Keep clinical payload and secrets out of audit and telemetry.
- Define revocation propagation and audit retention separately from the underlying clinical record retention.
- Specify whether patient approval is required for every new doctor, provider, purpose or data category; defaults must not broaden silently.

#### DB-10 — Patient and user identity constraints need release-one cardinality rules
**Evidence:** User may have one patient and one doctor profile; patient.user_id is nullable for a future dependent workflow, while dependents/minors are deferred.

**Risk:** Duplicate patient profiles for one login, orphaned patient records, or accidental dependent access can occur if nullable/cardinality rules remain vague.

**Required correction:**
- For release one, require self-managed adult patient accounts and define whether each patient has exactly one verified user identity.
- Enforce unique non-null patient.user_id and unique doctor_profiles.user_id.
- Defer guardian/dependent relationships and nullable dependent semantics until the legal/clinical workflow is approved; do not expose the deferred path through APIs.
- Define account merge, duplicate registration and identity verification behavior without destructive history rewriting.

#### DB-11 — Provider authorization requires explicit deny precedence and revocation behavior
**Evidence:** Active membership plus effective scoped role/capability assignment is canonical; staff assignment and doctor affiliation are not authorization grants.

**Risk:** A revoked membership may leave active capability rows; branch-scoped and provider-wide grants may conflict; stale cache may continue to authorize.

**Required correction:**
- Define deny precedence: suspended user/provider, ended membership, revoked assignment and branch restriction must override broader grants.
- Define capability resolution for provider-wide versus branch-scoped roles and explicit deny rules.
- Require authorization to resolve current membership and capability server-side for each sensitive operation; cache only with bounded invalidation semantics.
- Ensure doctor affiliation/credential verification is a separate eligibility condition, never a substitute for provider membership/capability.
- Include file, export, background job and administrative impersonation paths in the authorization matrix.

#### DB-12 — Scheduling generation and timezone rules need deterministic version boundaries
**Evidence:** Schedule versions, recurring local wall-clock rules, exceptions, generation runs and immutable slot snapshots are modeled.

**Risk:** Re-running generation can duplicate slots; edits can leave stale future slots bookable; local-time ambiguity can shift appointments.

**Required correction:**
- Define a unique natural key for a generated slot (offering + schedule version + start instant, or an explicitly justified alternative).
- Define idempotent generation and the behavior for overlapping generation runs.
- Define when old unbooked slots are withdrawn versus retained, and never silently move existing appointments.
- Define treatment of timezone changes, ambiguous/nonexistent local times and DST if non-Egypt markets are later enabled.
- Ensure slot validity is rechecked transactionally at booking time against schedule version and exceptions.

#### DB-13 — Index and query requirements are not yet sufficient for production planning
**Evidence:** Dictionary lists core appointment, expiry, outbox and reconciliation indexes but does not provide query shapes, selectivity assumptions, or workload targets.

**Risk:** Large provider/patient appointment lists, availability search, dashboard aggregation and audit queries may degrade or cause N+1 behavior.

**Required correction:**
- Produce a query catalogue per module with expected filters, sort order, pagination, tenant scope and target p95.
- Add candidate indexes only from those query shapes; evaluate composite order and partial predicates with EXPLAIN (ANALYZE, BUFFERS).
- Define cursor pagination for high-volume chronological lists; avoid deep OFFSET pagination.
- Keep availability search read-optimized but never let cache/read models authorize a booking.
- Define retention/partitioning only after measured volume and legal retention requirements; do not partition by guess.

#### DB-14 — Outbox, idempotency and audit retention need operational contracts
**Evidence:** Outbox is transactional and consumers idempotent; idempotency records have expiry; audit/outbox partitioning is deferred until measured volume.

**Risk:** Duplicate deliveries, stuck unpublished events, premature idempotency expiry, or deletion of evidence needed for dispute/security investigations.

**Required correction:**
- Define unique event identity and consumer deduplication key; retries must be at-least-once safe.
- Define outbox claim/lease, retry/backoff, dead-letter/manual replay and poison-message handling.
- Set idempotency retention by operation and external provider retry window; expire only after the maximum replay/reconciliation horizon.
- Separate immutable business/audit evidence retention from operational queue retention.
- Redact payloads and restrict access to replay tools.

#### DB-15 — Medical file storage lifecycle is incomplete
**Evidence:** Files are private, scanned/quarantined and access-audited; clinical entries may contain documents.

**Risk:** A record can reference an unscanned or deleted object, signed clinical content can become unavailable, or an object URL can bypass authorization.

**Required correction:**
- Define upload quarantine → scan → clean/rejected → attach/publish lifecycle.
- Use short-lived authorized download URLs or a controlled streaming endpoint; never public buckets.
- Bind object ownership and clinical attachment references with tenant and patient scope.
- Define retention/legal hold/deletion behavior and backup/restore verification.
- Audit file read/export and prevent signed record versions from referencing mutable object content without checksum/version identity.

## 3. Physical PostgreSQL design gates

Before writing migrations, create a separate physical design package containing:

1. Supported PostgreSQL major version and extensions, including `btree_gist`; deployment compatibility evidence.
2. Exact DDL for candidate unique, partial, composite FK, CHECK, exclusion and deferred constraints.
3. Migration dependency order and rollback/forward-fix strategy.
4. Isolation/locking protocol for slot claim, expiry, approval, cancel, reschedule and payment confirmation.
5. Journal posting mechanism and immutability enforcement.
6. Tenant key matrix and authorization policy matrix.
7. Index/query catalogue with representative EXPLAIN plans.
8. Backup, restore, PITR, RPO/RTO, retention and incident-response design.

## 4. Required concurrency and security test suites

### Booking and schedule
- 100+ simultaneous requests for one slot: at most one active claim.
- Same doctor, different clinics/branches, overlapping times: at most one blocking occupancy.
- Hold expiry vs new booking; approval vs expiry; cancellation vs payment verification.
- Reschedule old/new resource contention and deadlock retry.
- Duplicate idempotency key with same fingerprint returns same outcome; different fingerprint conflicts.
- Schedule generation replay and overlapping workers create no duplicate slots.

### Tenant and authorization
- Cross-provider FK attempts fail at database level.
- Membership suspension/revocation takes effect for API, files, exports, queues and cached reads.
- Branch-scoped role cannot access another branch; affiliation alone cannot authorize.
- Admin/platform support roles cannot read clinical history without an independently approved lawful access path.

### Payments and finance
- Duplicate webhooks, verify, reconciliation and cron races create one verified transaction and one journal effect.
- Late capture after reservation expiry follows an explicit compensation path.
- PSP and pay-at-clinic collections cannot be double-counted.
- Unbalanced journal cannot post; posted journal cannot mutate; reversals balance.

### Medical privacy and files
- No prior-history access without valid current patient authorization.
- Named doctor, provider, purpose, category, expiry and revocation are enforced server-side.
- Emergency access is disabled until policy approval; if later enabled, it is reason-coded, minimum-scope, reviewed and audited.
- Unscanned/quarantined files cannot be downloaded or attached to signed records.
- Consent and clinical access audits contain no clinical payload or secrets.

## 5. Decisions still required from product, legal, clinical and operations

These are not silently assumed by this review:

| ID | Owner | Decision / evidence required |
|---|---|---|
| AR-01 | Product + clinic operations | Does pending clinic approval reserve the slot, and for how long? |
| AR-02 | Product + finance | Is partial payment explicitly excluded from release one? |
| AR-03 | Product + finance + counsel | Which party is liable for commission for each agreement, and what is the approved collection method? |
| AR-04 | Legal + clinical lead | What lawful basis and exact consent wording/evidence apply to prior history, current encounter, and emergency access? |
| AR-05 | Legal + DPO | PDPC licensing/permit, controller/processor roles, DPO and cross-border hosting/transfer approvals. |
| AR-06 | PSP/acquirer + finance | Written acceptance of clinic-direct merchant/sub-merchant marketplace flow, KYC, settlement, refunds and chargebacks. |
| AR-07 | Clinical lead | Approved terminology, typed clinical fields, signatures, amendments, visibility and retention. |
| AR-08 | Product + operations | Cancellation, no-show, late-arrival, grace-period and reschedule policies. |
| AR-09 | SRE/operations | Peak booking concurrency, daily volume, search QPS, p95/p99, availability, RPO and RTO targets. |
| AR-10 | Product + legal | Confirm release-one patient eligibility and age/guardian handling; minors/dependents remain disabled pending approval. |

## 6. Recommended next sequence

1. Resolve P0 findings DB-01 through DB-05 in the logical ERD/dictionary and decisions document.
2. Resolve or explicitly defer P1 findings with named owners and release-one behavior.
3. Produce a PostgreSQL physical design and tenant-key matrix; do not write migrations yet.
4. Build executable concurrency, tenant-isolation, consent and ledger prototypes against a disposable test database.
5. Obtain written PSP, legal/DPO, tax and clinical approvals before enabling real patient data or live payments.
6. Only after review and explicit project approval, begin migration implementation on a separate implementation branch.

## 7. Approval boundary

This review conditionally approves the **architectural direction**, not the exact schema, migrations, legal compliance, clinical workflows, payment provider arrangement, or production readiness. The P0 findings are blockers to migration design. No application code, migrations, production settings, or deployments were changed.
