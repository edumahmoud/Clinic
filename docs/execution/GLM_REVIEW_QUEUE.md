# ClinicFlow — review queue for GLM

**Created:** 2026-12-18
**Purpose:** the owner wants GLM involved as a reviewer and edge-case test author once its agent quota returns (after 02:00 local time). This file is the queue it works from. The implementing agent decides, pushes and verifies; GLM reviews and writes tests.

---

## 1. How the hand-off works

1. GLM reads this file and the phase document for the phase under review.
2. It writes findings and proposed tests **as a review note in the z.ai project chat**, not as commits. It never pushes to the repository.
3. The implementing agent checks every finding against the design documents and the database, then accepts, rejects with a reason, or escalates to the owner.
4. Only the implementing agent commits.

## 2. Review items, highest value first

| # | Item | Where | What GLM should check |
|---|---|---|---|
| G-1 | Tenant key matrix against the migrations | `PRE_MIGRATION_SPEC.md` §1 vs `2026_12_18_000002_create_provider_tenancy_tables.php`, `..._000003_create_doctor_tables.php` | every provider-owned table has `provider_id`, `UNIQUE(provider_id, id)` and composite foreign keys to provider-owned parents; no single-column reference to a provider-owned parent |
| G-2 | Guard-row protocol | `PRE_MIGRATION_SPEC.md` §3, `booking-state-machine-and-concurrency-v1.md` §6 | lock order is deterministic, cross-midnight service dates are handled, deadlock retry is bounded, and no read-then-write path can bypass the guard row |
| G-3 | Conditional uniqueness | `PRE_MIGRATION_SPEC.md` §4, `provider_role_assignments.branch_scope_key` | the sentinel-UUID generated column really collapses provider-wide grants; NULL semantics cannot be used to create duplicates |
| G-4 | Idempotency store | `PRE_MIGRATION_SPEC.md` §5 | HMAC scope/key hashing, 409 on replay with a different body, 90-day retention, and what happens when two requests arrive in the same millisecond |
| G-5 | Journal posting path | `PRE_MIGRATION_SPEC.md` §6 | one transactional path, pre-commit balance validation, immutability of posted rows, reversal-only corrections |
| G-6 | Authorization resolution | `app/Authorization/ProviderAccess.php` | expiry boundaries (`ends_at > now` vs `>=`), revoked vs suspended, branch scope, and whether a grant can be reached across tenants |
| G-7 | Onboarding atomicity | `app/Services/ProviderOnboarding.php` | partial-failure behaviour, duplicate provider creation, and whether the first supervisor grant is the only self-grant possible |

## 3. Edge-case tests GLM should write (for the implementing agent to run)

1. A grant that expires exactly at the requested instant.
2. A membership suspended while a request is in flight.
3. Two role grants for the same role, one provider-wide and one branch-scoped.
4. A provider whose only supervisor is revoked: who can onboard staff afterwards?
5. Booking the same slot from two connections in the same millisecond (Phase 4).
6. A deadlock during guard-row acquisition, and the retry that follows.
7. An idempotency key replayed with a different payload.

## 4. What GLM must not do

- No commits, no pushes, no branch creation.
- No new dependencies, frameworks or database engines.
- No frontend work.
- No invented business rules: an open gate (G-01..G-07 in `erd-v2-decisions-and-open-gates.md`) is a question for the owner, not a design decision for the reviewer.
