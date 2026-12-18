# Phase 8 — Patient marketplace and the booking reference

Scope: what a patient needs before they can book at all. Until this pass, every
catalogue route was provider-scoped behind `provider.access`, so a patient — who is
not a member of any clinic — could not see a single offering.

## Routes

| Method | Route | Guard |
| --- | --- | --- |
| GET | `/api/v1/marketplace/providers` | `auth:sanctum` |
| GET | `/api/v1/marketplace/providers/{provider}/offerings` | `auth:sanctum` |
| GET | `/api/v1/marketplace/offerings/{offering}/availability?from&to` | `auth:sanctum` |

Only active providers appear. A suspended provider is a 404 on its offerings and on
its availability, so a clinic that is not operating disappears from the marketplace
instead of showing half its data. Availability here is advisory: the booking
revalidates the slot under the guard row, so a stale answer cannot double-book.

The catalogue in `docs/api/api-contract-catalogue-v1.md` also lists
`/marketplace/branches`, `/marketplace/doctors`, `/marketplace/specialties` and an
unfiltered `/marketplace/offerings`. They are not built yet: specialties depend on a
taxonomy the owner has not fixed (Q-01 family), and the brief for this pass named the
three routes above.

## Booking reference

Every appointment carries `booking_reference`: `CF-` plus six characters from
`ABCDEFGHJKLMNPQRSTUVWXYZ23456789` — no I, O, 0 or 1, so it can be read over the phone
and typed back correctly. The UUID stays the primary key and the reference is a unique
secondary column.

- Generated at booking, and a fresh one at reschedule (the new appointment is a new
  row).
- Backfilled for rows that existed before the column, which is why the migration adds
  it nullable, fills it, then makes it required.
- Returned by booking, cancel, reschedule, the staff transitions, and on replay — a
  replayed request reports the same reference as the first.

## Tests

`tests/Feature/MarketplaceApiTest.php`:

- a patient with no membership sees the provider list and its offerings (200);
- the marketplace requires a token (401);
- a suspended provider is not listed, and its offerings and availability are 404;
- availability returns the open slot and rejects a reversed range (422);
- two bookings get distinct references matching the format, the reference is what the
  row stores, and a replay returns the same one;
- the booking API returns the reference in its response.

## Not in this phase

- The front end (next), staff management of services and schedules, and the extra
  marketplace routes above.
