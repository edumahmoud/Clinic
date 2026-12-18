# Phase 13 — Platform administration

The owner's decision: a provider stays `pending` until the platform opens it, and
self-activation is closed in production. That needs someone on the platform side to
hold the authority, which did not exist.

## Platform authority

`platform_role_assignments` grants a role to an **account**, not to a provider: the
authorization matrix's Platform Admin is not a member of any clinic. One role,
`platform_admin`, with the same status/validity shape as every other grant, so an
expired or revoked row stops counting immediately.

The first grant is deliberately not an HTTP route — someone has to hold the authority
before it can be delegated — so it is an operator action:

```bash
php artisan platform:grant-admin someone@example.com
```

## Routes

| Method | Route | Guard |
| --- | --- | --- |
| GET | `/api/v1/platform/providers?status=pending` | `platform.admin` |
| POST | `/api/v1/providers/{provider}/status` | `platform.admin` |

The queue lists each provider with its legal name, type, country, status, when it was
created, how many active members and branches it has, and when it was verified.

`POST /providers/{provider}/status` takes `pending`, `active`, `suspended` or
`closed`; `verified_at` is stamped when it becomes active and cleared otherwise. The
marketplace follows: a suspended or pending provider is a 404 on its offerings and is
absent from the provider list.

## What changed for a clinic

`POST /providers/{provider}/status` used to be a supervisor action behind a config
switch (`providers.self_activation`). Both are gone: a clinic member gets 403 there
now, and the switch no longer exists. A clinic's own supervisor cannot make itself
visible in the marketplace.

## Tests

A provider supervisor is refused on both routes and the provider stays pending; an
expired platform grant is not authority; a platform admin reads the pending queue
(members and branches included), activates the provider and the marketplace serves its
offerings, suspends it and both the offerings and the listing disappear; an unknown
provider is a 404 and an unknown status a 422.
