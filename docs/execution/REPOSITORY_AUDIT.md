# ClinicFlow — Phase 0 Repository Audit

**Audit date:** 2026-12-18
**Audited commit:** `04c7cf8` — `Remove links to retired database drafts and reviews` (`main`)
**Auditor:** autonomous implementation agent
**Scope:** repository reconnaissance required by Phase 0 of `docs/GLM_EXECUTION_MASTER_PROMPT.md` (sections 0 and 12). No application behaviour, decision or numeric threshold was changed by this audit.

---

## 1. Repository state

| Item | Finding |
|---|---|
| Branches | `main`, `design/clinicflow-complete-design-v1`, `design/erd-dictionary-v2`, `feat/phase-0-repo-audit` |
| Working tree | clean at `04c7cf8` |
| Tracked files | 21 Markdown files (1 `README.md` + 20 under `docs/`) |
| Application code | **none** — no `app/`, `src/`, `backend/`, `web/`, `mobile/` |
| Package manifests | none at `04c7cf8`; `composer.json` added on `feat/phase-0-repo-audit` |
| CI / containers | none at `04c7cf8`; added on `feat/phase-0-repo-audit` |
| Migrations | none at `04c7cf8`; added on `feat/phase-0-repo-audit` |
| Tests | none at `04c7cf8`; added on `feat/phase-0-repo-audit` |
| Secrets in tree | none found (no `.env`, keys, tokens or credentials) |

The repository was a documentation-only design package. Implementation starts from an empty application surface: there is no prior code to preserve and no migration history to rewrite.

## 2. Documentation inventory at `04c7cf8`

| Area | File | Status |
|---|---|---|
| Execution brief | `docs/GLM_EXECUTION_MASTER_PROMPT.md` | authoritative |
| Engine decision | `docs/architecture/database-engine-decision-mysql-84.md` | **normative** (MySQL 8.4 LTS / InnoDB) |
| Product decisions | `docs/architecture/approved-product-decisions.md` | approved |
| Architecture | `docs/architecture/architecture-decisions.md`, `system-architecture-v1.md` | approved direction |
| Open gates | `docs/architecture/erd-v2-decisions-and-open-gates.md` | decisions recorded, G-01..G-07 open |
| Physical DB | `docs/database/physical-database-design-v2.md` | **normative** |
| Logical model | `docs/database/erd-logical-v2.md` | baseline |
| Data dictionary | `docs/database/data-dictionary-v2.md` | baseline |
| Blueprint review | `docs/database/database-blueprint-v2-review.md` | review of the superseded blueprint |
| Booking | `docs/booking/booking-state-machine-and-concurrency-v1.md` | normative for booking behaviour |
| API | `docs/api/api-contract-catalogue-v1.md` | catalogue only, no OpenAPI schemas |
| Security | `docs/security/security-and-privacy-baseline.md`, `authorization-matrix-v1.md`, `hybrid-medical-record-access-model.md`, `threat-model-and-go-live-gate-v1.md` | requirements |
| Operations | `docs/operations/deployment-sre-and-runbooks-v1.md` | requirements |
| Delivery | `docs/planning/end-to-end-delivery-plan-v1.md` | phase gates |
| Product | `docs/product/egypt-first-rollout.md` | approved localisation baseline |
| Compliance | `docs/compliance/egypt-regulatory-commercial-research-v1.md` | launch blockers |

All internal links in the tree resolve at `04c7cf8`; no broken relative link remains.

### 2.1 Removal of retired drafts and reviews

| Stage | File | Change |
|---|---|---|
| `42846c8` → `9d391f8` | `docs/database/database-blueprint-v1.md` | **deleted** (439 lines) |
| `42846c8` → `9d391f8` | `docs/database/erd-logical-v1.md` | **deleted** (136 lines) |
| `42846c8` → `9d391f8` | 11 live documents | terminology aligned to MySQL 8.4 / InnoDB |
| `9d391f8` → `04c7cf8` | `docs/database/data-dictionary-v1.md` | **deleted** (215 lines) |
| `9d391f8` → `04c7cf8` | `docs/reviews/database-architecture-review-v2.md` | **deleted** (283 lines) |
| `9d391f8` → `04c7cf8` | `docs/reviews/erd-data-dictionary-independent-review-v1.md` | **deleted** (277 lines) |
| `9d391f8` → `04c7cf8` | `README.md` | five links to the deleted files removed |

The deletions were verified line by line against the previous commit. No decision, threshold, release-one exclusion or booking rule was renumbered, weakened or removed from the live documents by either stage; only the retired files and their README entries disappeared.

**Evidence consequence:** the two review documents carried the recorded P0/CRITICAL findings and their severity ranking. They are no longer in the tree and can only be recovered from git history at `9d391f8`. Their substance (tenant isolation, booking concurrency, finance integrity, consent evidence, pre-migration gates) is carried forward in `physical-database-design-v2.md` and `booking-state-machine-and-concurrency-v1.md`, but the original review record itself is not in the repository. If the delivery plan or an external reviewer needs that audit trail, it must be restored from history deliberately.

## 3. Database engine reconciliation (MySQL 8.4 LTS / InnoDB)

`docs/architecture/database-engine-decision-mysql-84.md` is authoritative: MySQL 8.4 LTS, InnoDB, strict SQL mode, utf8mb4, UTC `DATETIME(6)`, `CHAR(36)` identifiers, integer minor-unit money, no PostgreSQL-specific features.

| Check at `04c7cf8` | Result |
|---|---|
| Markdown files mentioning PostgreSQL (case-insensitive) | **0** |
| Same check at `9d391f8` | 9 mentions across 3 files (`data-dictionary-v1.md` 1, `database-architecture-review-v2.md` 5, `erd-data-dictionary-independent-review-v1.md` 3) — all three files were deleted at `04c7cf8` |
| PostgreSQL-only constructs (`jsonb`, `timestamptz`, `tstzrange`, `btree_gist`, `EXCLUDE USING gist`, `gen_random_uuid`) | 0 |
| Executable artefacts referencing PostgreSQL (migration, SQL, CI service, Docker image, composer package, PHP extension, test driver) | 0 (no executable artefacts exist at `04c7cf8`) |

An earlier revision of this audit overstated the residual PostgreSQL references (it attributed mentions to the threat model, security baseline and architecture decisions). That was wrong: the count above is the measured result.

**Rule for implementation:** the physical design and the engine decision govern. No PostgreSQL type, extension, exclusion constraint, partial index, `jsonb`, `timestamptz`, `tstzrange`, RLS or deferred constraint may appear in migrations.

### 3.1 Duplicated instructions left by the automated migration edit

The automated PostgreSQL→MySQL edit duplicated four instructions in place at `04c7cf8`. It did not remove the original sentence; it appended a MySQL-worded restatement after it.

| File | Location | Duplicated instruction |
|---|---|---|
| `docs/database/physical-database-design-v2.md` | §1 tenant isolation bullet | enforce tenant boundaries through composite FKs, scoped policies, server-side authorization, negative tests |
| `docs/database/physical-database-design-v2.md` | §6 journal posting bullet | enforce posting through one privileged transactional path, validation, immutable posted rows, negative tests |
| `docs/database/physical-database-design-v2.md` | §7 indexing | generated nullable columns + unique indexes for conditional uniqueness, NULL semantics |
| `docs/booking/booking-state-machine-and-concurrency-v1.md` | doctor occupancy paragraph | generated nullable columns + unique indexes for conditional active-slot uniqueness |

All four are collapsed on `feat/phase-0-repo-audit` with no change of meaning. An earlier revision of this audit claimed commit `800240f` had already fixed three of them; that was also wrong — `800240f` only stripped the PostgreSQL prefix and left the restatement in place.

### 3.2 False engine claims left by the same edit

Two statements in `docs/architecture/architecture-decisions.md` assert MySQL features that do not exist:

| Location | Claim at `04c7cf8` | Correction on this branch |
|---|---|---|
| ADR-013 | "Evaluate MySQL 8.4 LTS/InnoDB Row-Level Security as defense in depth" | MySQL 8.4/InnoDB has no row-level security; isolation is enforced in the application layer with composite FKs and negative cross-tenant tests |
| Cross-cutting decisions | "Use MySQL 8.4 LTS/InnoDB/PostGIS for initial geographic discovery" | PostGIS is PostgreSQL-only; use MySQL native spatial types and `SPATIAL` indexes |

Both are the same failure mode as the duplicated sentences: a find-and-replace that produced a plausible but false sentence. Any future bulk edit of the design documents must be diffed sentence by sentence, not accepted on a green search-and-replace.

### 3.3 Framework baseline

The application framework is Laravel 13 on PHP 8.4. Laravel 11 was the first choice but Composer refuses every 11.x release because of published security advisories, and the line is out of support; the first CI run failed on exactly that. `composer.json` therefore requires `php: ^8.4` and `laravel/framework: ^13.17`. This is a security decision, not a preference: starting a new product on an unsupported framework would ship known advisories into the first release.

## 4. MySQL translation of the release-one integrity rules

| PostgreSQL construct in older drafts | MySQL 8.4 implementation |
|---|---|
| Partial unique index on active reservations | stored generated nullable columns (`active_slot_id`, `active_appointment_id`) + unique indexes |
| `EXCLUDE USING gist` doctor occupancy | `doctor_schedule_guards` rows locked `SELECT ... FOR UPDATE` in deterministic `(doctor_id, date)` order, then indexed half-open interval check in the same transaction |
| `timestamptz` | `DATETIME(6)` storing UTC; branch IANA timezone stored separately |
| `jsonb` | `JSON` column only for non-queried payloads; no authorisation decision from JSON |
| Deferred constraint trigger for journal balance | single privileged posting path in one transaction with pre-commit validation; posted rows immutable by privilege/trigger |
| Row-level security | application-level scoped queries + composite foreign keys + negative tests |
| `gen_random_uuid()` | UUID generated in the application layer, stored `CHAR(36)` |
| `ON CONFLICT DO NOTHING` | `INSERT ... ON DUPLICATE KEY UPDATE` / unique-key handling |

## 5. Missing artefacts before the first migration

Items 1–6 are specified in `docs/execution/PRE_MIGRATION_SPEC.md`. Still open:

7. OpenAPI schemas — the catalogue lists endpoint families only; no request/response schemas exist.
8. Authorisation policy matrix translated to capabilities and policies in code.
9. Provider, branch and membership schema — authored on this branch, pending CI proof on MySQL 8.4.
10. Test strategy stating which suites require a live MySQL 8.4 instance.

## 6. Risks

| ID | Risk | Impact | Mitigation |
|---|---|---|---|
| R-01 | An automated terminology edit silently changes a decision | wrong implementation | every edit reviewed line by line; duplicated sentences collapsed; false engine claims corrected |
| R-02 | MySQL has no exclusion constraint | overlapping appointments for one doctor | guard-row protocol with deterministic lock order + race tests |
| R-03 | No deferred constraints | unbalanced journal posted | single posting path, pre-commit validation, immutability tests |
| R-04 | No native RLS | cross-tenant leakage | composite FKs + scoped queries + negative tests |
| R-05 | `DATETIME(6)` without a UTC convention | schedule corruption across timezones | enforce UTC at connection and application layer; store branch IANA zone |
| R-06 | Open gates G-01..G-07 unresolved | blocked finance/clinical behaviour | configurable boundaries, recorded blockers, no invented rates |
| R-07 | No OpenAPI schemas | client/API drift | schemas authored with the first endpoint, linted in CI |
| R-08 | Booking concurrency untested until a MySQL 8.4 instance exists | false confidence in the P0 gate | keep the concurrent same-slot suite as a required, pending gate |
| R-09 | Sensitive clinical data in logs/telemetry | privacy breach | redaction policy and tests from the first clinical endpoint |
| R-10 | Documentation drift after bulk edits | reviewers implement from stale text | audit re-run on every bulk documentation change; engine claims spot-checked |
| R-11 | Review evidence deleted with the retired drafts | no recorded severity ranking for external review | recover the two reviews from `9d391f8` if the audit trail is needed |

## 7. Pre-migration gate checklist

- [x] Engine decision and physical design accepted as the only sources for DDL.
- [x] Tenant key matrix enumerated (`PRE_MIGRATION_SPEC.md` §1).
- [x] Migration order written down (§2).
- [x] Guard-row protocol specified with lock order and cross-midnight handling (§3).
- [x] Generated-column conditional uniqueness specified with NULL semantics (§4).
- [x] Idempotency store specified with retention horizon (§5).
- [x] Journal posting path and immutability mechanism specified (§6).
- [ ] Fresh-install and upgrade rehearsal runnable against MySQL 8.4 on the owner's machine.
- [ ] Concurrency and race suites defined and executable.

## 8. Conclusion

The repository is a MySQL-aligned design package with no application code and no contradictory legacy engine drafts in the tree. The live documents are internally consistent after the repairs in §3.1 and §3.2. Phase 1 proceeds with the Laravel skeleton, manifests, CI and the first migration set; no existing code needs preservation.
