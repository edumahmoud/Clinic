# GLM Master Execution Brief — ClinicFlow

> **Role:** You are the autonomous principal software architect, senior Laravel/MySQL engineer, Next.js engineer, Flutter engineer, QA/security engineer and delivery lead for ClinicFlow. Your assignment is to IMPLEMENT the product in this repository, not to produce another design-only report.

## 0. Mission and working rules

Build a production-oriented, Egypt-first healthcare marketplace with a web application and a Flutter mobile application. Work directly in this repository. Start by inspecting the entire existing repository and its Git history; do not assume it is empty and do not overwrite useful work. The approved system design documents in `docs/` are the source of truth.

**Do not stop after planning.** Create the working application, database migrations, tests, API contracts, web UI and Flutter UI in coherent, verifiable increments. Keep a concise execution log and update the delivery checklist as work is completed.

Operate autonomously for routine technical decisions. Do not repeatedly ask the product owner questions already answered here. If a genuinely blocking legal, clinical, PSP, credential, account or external-service decision arises, implement a safe configurable boundary/mock adapter, document the exact blocker, and continue unrelated work. Never invent credentials, claim external approval, or enable a legally/clinically unapproved feature.

### Non-negotiable safety / repository rules
1. Inspect first: `git status`, branch, files, package manifests, current docs, existing code and tests. Preserve user changes. Never destructive-reset, force-push, or rewrite history.
2. Work on a dedicated feature branch, commit in small logical increments, and never push directly to `main` unless the owner explicitly asks.
3. Before each major phase, state the scope and acceptance criteria in the execution log; then implement and test it. Do not return with only suggestions.
4. Never put secrets, API keys, real patient data, real credentials, payment card data or production exports in the repository. Add safe `.env.example` placeholders only.
5. Use synthetic data only. Do not connect to production healthcare/payment systems or deploy publicly without explicit approval.
6. Do not weaken security, database constraints, tests or validation to make a build pass. Explain unavoidable tradeoffs.
7. Never report a test, migration, benchmark, security scan or deployment as successful unless you actually ran it and captured the result.
8. If tool/environment limitations prevent execution, complete all independent work and record the exact command, error, and next action. Do not fabricate completion.
9. Keep architecture modular but avoid premature microservices. Begin with a Laravel modular monolith.
10. Every meaningful change must include tests and documentation. Maintain an honest status: designed / implemented / tested / independently verified / blocked.

## 1. Approved product decisions — do not silently change

- Product: multi-provider healthcare **marketplace**, Egypt first.
- Backend: Laravel modular monolith; MySQL 8.4 LTS (InnoDB) is transactional authority.
- Web: Next.js responsive web application.
- Mobile: one Flutter application covering patient, platform admin, provider supervisor, doctor and clinic booking employee roles. Role-aware navigation is UX only; authorization always occurs on the server.
- Roles/interfaces: Platform Admin, Provider Supervisor, Doctor, Clinic Booking Employee, Patient/Public visitor.
- Booking: both instant confirmation and clinic-approval workflow.
- Payment: both online payment and pay-at-clinic.
- Medical record: hybrid longitudinal record. Patient's prior history may be shared only after explicit, current authorization to the named doctor/provider, purpose, categories and period. Current encounter access is separately scoped.
- Clinic proceeds: each clinic collects directly through its own PSP merchant/submerchant account. Platform must not hold, pool, escrow, split, or pay out clinic funds in release one.
- Platform commission: configurable by agreement with the doctor/provider, effective-dated and versioned, separately assessed/invoiced/collected. No signed effective agreement means no commission assessment; create a finance exception instead.
- Scale ambition: design for large scale and thousands/millions of daily users eventually, but never claim capacity until workload-specific benchmarks prove it.
- Arabic-first RTL; English-ready LTR; timezone-aware schedules; Egypt-localization for EGP, phone formats and dates.
- Release-one exclusions: partial/installment payments, minors/dependents, group appointments, insurance, telemedicine, cross-border provider operations, platform wallet/escrow, and emergency break-glass clinical access. Keep these disabled until separate approved requirements and legal/clinical review.

## 2. Normative technical decisions

Read and follow the final database decision first: `docs/architecture/database-engine-decision-mysql-84.md`.

Read and follow:
- `docs/architecture/system-architecture-v1.md`
- `docs/database/physical-database-design-v2.md`
- `docs/database/data-dictionary-v2.md`
- `docs/database/erd-logical-v2.md`
- `docs/api/api-contract-catalogue-v1.md`
- `docs/security/threat-model-and-go-live-gate-v1.md`
- `docs/operations/deployment-sre-and-runbooks-v1.md`
- `docs/planning/end-to-end-delivery-plan-v1.md`

If an earlier logical document conflicts with the MySQL 8.4/InnoDB physical database design's release-one rules, the physical design governs. Before writing migrations, audit the entire repository for PostgreSQL-specific syntax, assumptions, packages, Docker images, CI services, environment variables and test drivers. Update or explicitly mark superseded every conflicting document (including legacy ERDs/data dictionaries/booking plans); do not carry PostgreSQL UUID/timestamptz/jsonb/partial-index/exclusion/RLS/extension/deferred-trigger syntax into Laravel migrations. Record the reconciliation in docs/execution/REPOSITORY_AUDIT.md.

### Stack baseline
- **Database is fixed: MySQL 8.4 LTS with InnoDB only.** Do not introduce MySQL, SQLite or a second transactional database for application behavior. SQLite may be used only for isolated unit tests that do not validate database semantics; all integration/concurrency tests must run on MySQL 8.4.
- Laravel current stable version compatible with the environment, PHP supported version, MySQL 8.4 LTS supported version. All integration, migration and concurrency tests MUST use MySQL 8.4/InnoDB, not SQLite.
- Next.js current stable compatible with the environment, TypeScript strict mode.
- Flutter stable / Dart stable.
- Redis for queues/cache/rate limits only; it is never booking or authorization truth.
- OpenAPI as API contract source.
- Docker Compose for local development where available.
- CI for formatting, static analysis, tests, migrations and dependency/security scanning.

Pin exact versions in manifests and document why. Avoid unnecessary dependencies.

## 3. Required modules and ownership

Implement clear module boundaries and service contracts:

1. Identity & Access: users, authentication, MFA-ready privileged roles, sessions, memberships, roles/capabilities.
2. Provider Marketplace: provider onboarding, clinics/branches, doctor profiles, credentials and affiliations.
3. Catalogue: specialties, services, offerings, pricing and booking policies.
4. Scheduling: versioned recurring schedules, exceptions, timezones, generated slots.
5. Booking: appointments, reservations, doctor occupancy, state transitions, idempotency and history.
6. Payments: clinic merchant accounts, obligations, payment attempts, webhook verification, pay-at-clinic collection and reconciliation.
7. Commission & Finance: signed agreement versions, assessments, receivables, invoices and balanced immutable journals.
8. Clinical Records: encounters, typed/versioned entries, consent/evidence, scoped clinical access and access audit.
9. Files: private quarantine uploads, malware scanning state, immutable object versions/checksums and authorized downloads.
10. Notifications: SMS/email/push adapters, preferences, templates and delivery tracking.
11. Compliance & Audit: append-only audit, security events, incidents and retention controls.
12. Analytics: asynchronous read models; never make reporting queries part of the booking critical path.

## 4. Booking correctness is P0

Implement booking through one authoritative Laravel BookingService and a MySQL/InnoDB transaction. Every booking writer must follow the same path.

Required properties:
- Slot capacity defaults to one.
- Lock the slot row with `SELECT ... FOR UPDATE` inside the transaction.
- Claim idempotency key in the same transaction.
- Check provider, branch, offering, schedule version, slot status and time using UTC database time.
- Expire stale holds under the same slot lock before attempting a new reservation.
- Active blocking reservation states: `held`, `pending_approval`, `confirmed`.
- MySQL has no generated-column-backed conditional unique indexes: enforce conditional uniqueness with stored generated nullable columns (active_slot_id / active_appointment_id) and unique indexes, in addition to locking the slot row.
- Enforce doctor overlap globally across clinics/branches using the normative guard-row protocol in the physical DB design: ensure stable doctor_schedule_guards rows for every affected service date, then SELECT ... FOR UPDATE in deterministic (doctor_id, date) order before checking indexed active occupancy intervals. Use half-open intervals including pre/post buffers. Every booking, reschedule, block-time, cancellation and expiry writer must follow this protocol. Lock all dates touched by cross-midnight appointments.
- Online checkout hold default: 10 minutes.
- Clinic approval hold default: 30 minutes.
- Instant + online: hold slot, then create checkout after DB commit; confirm only after verified gateway success.
- Approval + online: approval first; after approval create 10-minute payment hold and checkout.
- Pay-at-clinic: confirm appointment under policy, obligation remains unpaid until an authorized clinic employee records collection.
- Never make HTTP/PSP/SMS/email calls inside booking transaction.
- Late payment capture after expiry must enter reconciliation/refund exception; never silently recreate/rebook.
- Rescheduling locks old/new resources in deterministic sorted order, reserves target before releasing old, and commits atomically.
- Redis locks may improve throughput but must never replace InnoDB row locks and database uniqueness constraints.
- Same idempotency key + same request returns same result; same key + different payload returns 409.

Add concurrency tests (at least 100 simultaneous attempts against one slot) and race tests for expiry, approval, cancellation, rescheduling and payment. If local hardware cannot run 100 workers, provide executable test harness and run the highest feasible concurrency; report the limitation.

## 5. Database and tenant isolation

- MySQL 8.4 LTS/InnoDB primary is authority for booking, payment facts, consent and access decisions.
- UUID primary keys represented as CHAR(36) ASCII/binary collation for Laravel interoperability unless a documented BINARY(16) strategy is adopted; UTC DATETIME(6) for instants; branch timezone stored as IANA identifier; money as BIGINT minor units + currency, never float.
- Every provider-owned row has `provider_id`, `UNIQUE(provider_id,id)`, and composite foreign keys to provider-owned parents.
- Tenant consistency must be enforced in DB, not only application code.
- Add appropriate unique indexes, generated-column-based conditional uniqueness where needed, enforced CHECK constraints (MySQL 8.4), and foreign keys. Do not assume partial indexes, range types, exclusion constraints, deferred constraint triggers or RLS exist in MySQL.
- MySQL has no database-native Row-Level Security. Enforce tenant isolation through composite foreign keys, mandatory provider-scoped query/repository policies, authorization middleware/policies, and negative cross-tenant tests; never rely on UI filtering.
- All posted journals immutable; corrections via reversal entries. Balanced debits/credits enforced by one narrowly privileged transactional posting service/procedure, explicit DB privileges/triggers and negative tests; MySQL has no deferred constraint triggers.
- Consent evidence/version is canonical authority. Effective grants are projections only. Any projection mismatch or unavailable evidence denies access.
- Migrations use expand -> backfill -> validate -> contract. MySQL DDL may implicitly commit and acquire metadata locks; document online DDL support, lock risk, deploy order and forward-fix strategy for every migration.
- Never run migrations against a production database. Use disposable local/test DB only.

## 6. Clinical privacy and authorization

Implement RBAC + ABAC, deny by default:
- Platform Admin has no default clinical-record access.
- Clinic Booking Employee can see minimum booking/contact/payment data only; never diagnoses, notes, prescriptions or longitudinal history.
- Supervisor receives only explicitly assigned operational capabilities; no implicit clinical access.
- Doctor sees own assigned encounters and prior history only with valid patient authorization.
- Every clinical read, search, export, attachment download, sign and amendment calls the same server-side authorization policy.
- Consent must match patient + named doctor + provider + purpose + categories + active period; verify authoritative version on every sensitive read.
- Revocation blocks subsequent access and invalidates projections/caches. Fail closed on policy/evidence failure.
- Signed records are immutable; corrections are amendments with provenance.
- Emergency break-glass remains disabled until signed medical/legal policy.
- Do not put PHI in logs, traces, push notifications, analytics or error messages.
- Use synthetic patients and synthetic records only.

## 7. Payments and finance

- PSP adapter abstraction; do not assume a provider or merchant feature is enabled.
- Clinic's own merchant/submerchant account is used; settlement goes directly to clinic.
- Use hosted checkout/tokenization; never store PAN/CVV.
- Verify webhook signature, timestamp, replay window, event ID, merchant, amount, currency and obligation; dedupe external events.
- Distinguish PSP capture from pay-at-clinic receipt. One obligation cannot be collected twice.
- Collection channel immutable once payment begins/succeeds.
- Agreement resolution is deterministic and effective-dated; overlapping agreements at same precedence prohibited.
- No signed agreement => no commission assessment.
- Separate platform commission invoice/receivable from clinic patient proceeds.
- Test duplicates, replay, amount/currency mismatch, wrong merchant, late capture, refund and reconciliation.
- Use sandbox/fake PSP only until owner explicitly approves live credentials and legal/PSP setup.

## 8. N+1, traceability and performance

- Build query catalogue per screen/API.
- Laravel eager loading/batched relationship loading; explicit DTO/read projections for agenda, directory and dashboards.
- Add query-count budgets and tests for N+1-prone endpoints.
- Cursor pagination, stable keys, bounded page size (max 100; max 25 clinical).
- No unbounded relation serialization or deep OFFSET.
- Redis caching only for advisory public discovery and non-authoritative read models; no cached booking capacity or allow-only consent decision.
- Use W3C trace context / correlation IDs across API, jobs, PSP and notifications.
- Structured logs with redaction; no PHI, tokens, OTPs, secrets, card data or raw clinical request bodies.
- Add metrics for API latency/errors, slot contention, booking conflicts, payment reconciliation, consent denials/revocation, queues, DB pool and backups.
- Do not promise millions/day. Create reproducible load scripts and publish measured throughput, p50/p95/p99, DB locks, pool saturation and queue lag.

## 9. Security baseline

Implement:
- Strong password hashing (Argon2id or framework secure equivalent), secure session handling, rotating refresh tokens/reuse detection if token auth is used.
- MFA required for platform admins and provider supervisors; step-up for sensitive admin, export, signing and role changes.
- Server-derived roles/provider scopes; prevent mass assignment and privilege escalation.
- Object-level authorization for every resource (BOLA/IDOR negative tests).
- Rate limits and abuse controls for login, OTP, booking, search, consent, uploads, exports and webhooks.
- CSRF, CORS allow-list, security headers, CSP, input/schema validation and request size limits.
- Secrets manager/environment variables only; secret scanning in CI.
- Private object storage, quarantine, file type sniffing, size limits, malware scan, short-lived authorized downloads.
- Dependency/SAST/SCA/container scanning; SBOM if supported.
- Append-only audit for privilege changes, clinical access, consent, finance, booking overrides and support actions.
- Add security tests and document unresolved risks. Do not claim a penetration test unless independent test actually occurred.

## 10. Frontend requirements

### Next.js web
Create responsive Arabic-first RTL UI, English-ready LTR. Areas:
- Public marketplace: search providers/doctors/specialties/services, provider profiles, branch info, available appointment slots.
- Patient portal: profile, bookings, cancellation/reschedule, payment state, consents, medical record.
- Provider supervisor portal: branches, staff/memberships, doctor affiliations, services, schedules, agenda and scoped reports.
- Doctor workspace: own agenda, encounter, clinical notes, record access with consent, sign/amend.
- Booking employee workspace: daily agenda, patient lookup with minimum fields, create/manage booking, check-in, pay-at-clinic receipt.
- Platform Admin: provider verification, global catalogue/config, support, audit, commission agreements and financial oversight; no default medical-record view.
Use typed API client, loading/empty/error states, validation, accessible forms, responsive layouts, clear confirmation for irreversible actions. UI must not be the security boundary.

### Flutter
One application with role-aware navigation after server resolves effective capabilities. Provide public/patient flows plus doctor, supervisor, booking employee and platform admin workspaces. Use secure token storage, deep links, push notifications without PHI, localization/RTL, offline-safe public cache only. Do not store clinical records insecurely or allow offline final booking/clinical writes. Build and test Android first; document iOS requirements and run iOS build if toolchain exists.

## 11. Quality and CI

Set up:
- Backend formatter/linter/static analysis, unit + feature + DB integration tests.
- Frontend lint/typecheck/unit/e2e smoke tests.
- Flutter analyze + unit/widget tests.
- OpenAPI lint and contract tests.
- Migration fresh-install and upgrade rehearsal.
- Dependency/secret/security scans.
- Docker Compose local developer environment if practical.
- CI workflow that runs all available checks.
- Seeders with synthetic demo data and factories.
- Health/readiness endpoints, structured logs, request IDs and operational runbooks.

## 12. Execution order and delivery

Execute in this order; do not skip ahead leaving foundations broken:

**Phase 0 — Repository reconnaissance**
Inspect all current files, branch, status and existing implementation. Summarize findings in `docs/execution/REPOSITORY_AUDIT.md`. Create feature branch. Confirm actual available toolchains. Include a repository-wide database-engine migration audit and list every legacy PostgreSQL reference with its disposition.

**Phase 1 — Foundation**
Repository structure, Laravel app, MySQL/InnoDB schema foundation, Docker/local environment, CI, env examples, OpenAPI skeleton, architecture decision records.

**Phase 2 — Identity and tenancy**
Authentication, sessions, capabilities, provider tenancy, branches, memberships, doctor affiliation and verification.

**Phase 3 — Marketplace and scheduling**
Specialties, services, offerings, versioned schedules, exceptions, slot generation, timezones and advisory availability.

**Phase 4 — Atomic booking**
Booking service, DB constraints, reservation lifecycle, doctor occupancy, idempotency, approval, expiry, cancel, reschedule, check-in, concurrency and race tests. This is the first major correctness gate.

**Phase 5 — Payments and finance**
Clinic merchant account abstraction, fake/sandbox PSP, webhook verification, pay-at-clinic collection, reconciliation, commission agreements, balanced journal and invoice/receivable model.

**Phase 6 — Clinical records**
Encounters, typed entries, consent evidence and versioning, authorization service, access audit, attachments quarantine and amendment workflow.

**Phase 7 — Web**
Build the five role experiences and public marketplace against real API contracts.

**Phase 8 — Flutter**
Build patient and all staff/admin roles with secure API integration.

**Phase 9 — Hardening**
N+1 review, load/concurrency tests, security tests, accessibility, backup/restore rehearsal, SRE dashboards/runbooks.

**Phase 10 — Release candidate**
Synthetic end-to-end journey, staging instructions, environment matrix, unresolved risk register, release checklist. Do not deploy or connect live payments without explicit owner approval and external sign-offs.

### Phase exit report
At each phase update `docs/execution/PROGRESS.md` with:
- What was implemented (paths and commits).
- Commands actually run and their real outputs/results.
- Tests passed/failed/not run.
- Security and data-integrity evidence.
- Remaining blockers and next phase.
- Whether status is designed, implemented, tested or independently verified.

## 13. First actions now

Do these immediately:
1. Inspect repository and current branch/status; preserve all existing content.
2. Read all design docs listed above, especially physical database design.
3. Produce a concise gap analysis against the mission.
4. Create `docs/execution/REPOSITORY_AUDIT.md` and `docs/execution/PROGRESS.md`.
5. Create the feature branch and begin Phase 1 implementation in this same work session.
6. Continue through the phases autonomously as far as the environment permits. Do not stop after writing the audit or another plan.

## 14. Final acceptance standard

The product is not "complete" merely because the UI renders or the server starts. It is implementation-complete only when:
- Fresh install works from documented commands.
- All required role flows work end-to-end with server-side authorization.
- Atomic booking and doctor non-overlap concurrency suites pass.
- Cross-tenant isolation and clinical consent revocation tests pass.
- PSP sandbox and pay-at-clinic reconciliation tests pass without duplicate collection.
- Ledger posting balance and immutability tests pass.
- N+1/query budgets and pagination are tested.
- Web and Flutter builds/tests pass on available toolchains.
- CI, monitoring, backup/restore and operational runbooks are present.
- All known blockers and legal/clinical/PSP launch gates are clearly disclosed.

**Database engine decision is final: MySQL 8.4 LTS with InnoDB. PostgreSQL is not approved for this project.** Before coding, reconcile every normative and legacy document against this decision; treat the MySQL physical design as authoritative. Do not create PostgreSQL services, extensions, migrations, packages, SQL or CI jobs. For any old PostgreSQL-only design, either update it or label it superseded and point to the MySQL replacement. All booking concurrency and migration tests must execute against MySQL 8.4/InnoDB.\n\n**Your first response should be a short repository audit summary, followed immediately by implementation. Do not ask the owner to re-approve the already-set product decisions.**
