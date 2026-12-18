# ClinicFlow — Phase 2 (in progress): identity and tenancy

**Status:** partially delivered on `feat/phase-0-repo-audit`
**Date:** 2026-12-18
**Source:** `docs/GLM_EXECUTION_MASTER_PROMPT.md` §12, Phase 2 — "Authentication, sessions, capabilities, provider tenancy, branches, memberships, doctor affiliation and verification."

---

## 1. What is delivered

| Item | State | Evidence |
|---|---|---|
| Doctor schema | done | `database/migrations/2026_12_18_000003_create_doctor_tables.php`: `doctor_profiles`, `doctor_credentials`, `doctor_affiliations`, with composite `(provider_id, branch_id)` foreign key and one affiliation per provider/doctor |
| Capability resolution | done | `app/Authorization/ProviderAccess.php`: active membership + active grant whose effective window covers now, provider-wide or single-branch scope |
| Provider onboarding | done | `app/Services/ProviderOnboarding.php`: provider + first membership + supervisor grant in one transaction |
| Tenant isolation tests | done | `tests/Database/ProviderAccessTest.php`, `tests/Database/ProviderOnboardingTest.php`: cross-tenant denial, expiry, revocation, suspension, branch scope, rollback |
| Authentication endpoints | **not started** | see §3 |
| Reference data (`countries`, `currencies`, `specialties`) | **not started** | see §3 |

## 2. Rules the code enforces

1. A grant only resolves through an active membership in the same provider. A membership in provider A can never reach provider B's rows, because every grant query is filtered by `provider_id` before the membership join.
2. Expired (`ends_at <= now`), not-yet-started (`starts_at > now`) and revoked (`revoked_at` set) grants resolve to nothing.
3. A branch-scoped grant applies only to that branch; it is not a provider-wide grant.
4. A suspended membership disables every grant attached to it without deleting history.
5. Onboarding is atomic: a provider without a supervisor, or a membership without a provider, cannot exist.

## 3. Not delivered in this pass, and why

| Item | Reason | What it needs |
|---|---|---|
| Authentication endpoints (register, login, logout, me) | The transport is a product decision, not a technical detail: the repository ships a `sessions` table (session auth) while the mobile client will need tokens. Choosing one silently would be an invented decision. | Owner decision: session cookies for the API, or a token table (Sanctum-style) for mobile clients. Then the endpoints, rate limiting and the `last_authenticated_at` update. |
| Policies and gates wired to Laravel's Gate | `ProviderAccess` exists and is tested, but wiring it into HTTP middleware without the endpoints above would be scaffolding with nothing to protect. | The endpoints first, then a `provider.access` gate that reads `ProviderAccess`. |
| Doctor affiliation endpoints and verification workflow | The schema and its constraints exist; the workflow needs the verification rules (who verifies, what evidence) that the design documents leave open. | The open gates G-01..G-07 answers, or an explicit interim rule from the owner. |
| Reference data (`countries`, `currencies`, `specialties`) | Migration group 01 in `PRE_MIGRATION_SPEC.md`; nothing depends on it yet, and seeding real specialty data is domain content, not code. | A decision on the specialty taxonomy source. |

## 4. Next

Phase 3 (marketplace and scheduling) depends on providers, branches and doctor affiliation being readable through authorized endpoints, so the authentication transport decision is the immediate blocker for finishing Phase 2.
