# Phase 9 — Staff management and provider onboarding

Scope: a provider that exists but has nobody in it cannot operate, and the only
membership the platform could create was the founder's. This pass adds the routes a
supervisor needs to build a team, and the route that lets a signed-in user register a
provider at all.

## Routes

| Method | Route | Guard |
| --- | --- | --- |
| POST | `/api/v1/providers` | `auth:sanctum` |
| GET | `/api/v1/providers/{provider}/members` | `auth:sanctum` + `provider.access` + `provider.staff` |
| POST | `/api/v1/providers/{provider}/members` | same |
| PATCH | `/api/v1/providers/{provider}/members/{membership}` | same |
| POST | `/api/v1/providers/{provider}/members/{membership}/suspend` | same |
| POST | `/api/v1/providers/{provider}/members/{membership}/activate` | same |

`provider.staff` is a new gate: an active `provider_supervisor` role grant in that
provider, **or** the `staff` capability, resolved through `ProviderAccess` from the
database. It runs after `provider.access`, so the caller is already an active member; a
booking employee who is a member of the provider still gets 403.

The `staff` capability (owner decision on Q-09) is how a provider delegates people
management without handing over finance, collection or clinical work. A delegate may
hire and change roles, but only a supervisor may grant the `provider_supervisor` role
or the `staff` capability itself, and only a supervisor may demote, suspend or
reactivate a supervisor's membership — otherwise a delegate could widen its own
authority or remove the administrator who delegated to it (403 `supervisor_required`).

## Invariants

1. **No self-granting.** A supervisor cannot grant themselves a capability, nor the
   supervisor role, nor reactivate themselves — 403 `self_change`. The matrix says no
   user may grant themselves roles or scope, and editing your own row is exactly that.
   Reducing your own role or suspending yourself is a step-down rather than a grant,
   so it is allowed while someone else can still run the provider.
2. **The last supervisor stays.** Demoting or suspending the provider's only active
   supervisor is refused with 409 `last_supervisor`, and because a step-down is only
   allowed while another supervisor remains, this is the rule that stops a provider
   emptying its own administration. The check runs inside the transaction after the
   membership row is locked, so two concurrent demotions cannot both observe a second
   supervisor. Promoting a second supervisor is how a provider hands over.
3. **Suspension is immediate.** `ProviderAccess` resolves membership status on every
   request, so a suspended member's existing token gets 403 on the next call — no
   cache, no expiry to wait for.
4. **Tenant isolation.** Every read and write is scoped by `provider_id`; a membership
   identifier from another provider is a 404, and reaching another provider's staff
   routes is 403 at the gate.

## Onboarding

`POST /api/v1/providers` reuses the existing `ProviderOnboarding` service: provider,
membership and `provider_supervisor` grant in one transaction, so the founder can call
the staff routes immediately. The provider starts `pending`, which keeps it out of the
public marketplace until it is verified. `country_code` and `default_currency` are
upper-cased before validation, because the schema's CHECK constraints would otherwise
reject a lower-case input as a database error.

Adding a member requires an account that already exists (`email` or `user_id`):
inviting an address that has never signed up needs the notification layer, which is
not built.

## Not built

- Invitations to addresses without an account, and any email or in-app notice.
- Removing a membership entirely (suspend covers the operational need; a revoked
  membership row is kept for history).
- Branch-scoped staff lists: a grant may carry a branch, but the list returns every
  membership of the provider.
- Linking a `doctor` role to a `doctor_profiles` row. The role alone is granted here;
  the affiliation workflow is separate.
