# Phase 7 — Payment obligations and the cash ledger

Scope: what a visit costs and what was actually taken for it. **No payment gateway
is involved and no money moves**: this is the record, and a gateway later posts into
the same ledger. Launch gates G-01 (merchant of record) and G-02 (commission) stay
closed and untouched.

## Tables

| Table | Purpose |
| --- | --- |
| `payment_obligations` | What the patient owes for one appointment, snapshotted at booking |
| `payment_transactions` | The append-only ledger of cash taken and given back |
| `payment_obligation_status_history` | Append-only record of every obligation state change |

Money is `BIGINT` minor units (piastres) everywhere. There is no float and no
decimal column: a currency amount that cannot be added exactly is a bug waiting to
happen.

`payment_obligations` carries `UNIQUE(provider_id, appointment_id)` — one obligation
per appointment in release one — plus the composite foreign key to `appointments`, so
an obligation can never point at another tenant's visit. `amount_minor` and
`price_minor` are copied from the offering at booking time: a later price change
never rewrites an obligation that already exists.

Both `payment_transactions` and `payment_obligation_status_history` reject `UPDATE`
and `DELETE` from `BEFORE` triggers, the same way the appointment history does.

## States and how they are reached

`unpaid` / `partially_paid` / `paid` / `refunded` / `void`, enforced by a `CHECK`.

The state is **derived from the ledger**, never set by hand:

| Net paid | State |
| --- | --- |
| 0, no refunds | `unpaid` |
| 0, at least one refund | `refunded` |
| less than the amount | `partially_paid` |
| the amount or more | `paid` |

`void` is a decision, not a derivation: only an `unpaid` obligation can be voided,
because voiding one that already has money against it would leave the ledger and the
obligation disagreeing. Money that was taken has to be refunded first.

## Decisions recorded here (approved by the owner, 18 December 2026)

| # | Decision | Why |
| --- | --- | --- |
| P7-01 | `void` is only reachable from `unpaid` | voiding an obligation that already has money against it would leave the ledger and the obligation disagreeing; money taken has to be refunded first |
| P7-02 | The obligation state is derived from the ledger, never set by hand | the ledger is the fact and the state is a summary of it, so a wrong state cannot drift away from the entries that justify it |
| P7-03 | A reschedule within the same offering keeps the original amount; a reschedule to a different offering closes the old obligation and opens a new one at the new price | the same service is the same agreement; a different service is a different price, and the old obligation must stay as history rather than be rewritten |
| P7-04 | A cross-offering reschedule is refused with `obligation_settled` once money was taken | the refund for the old service is a human decision, not something a reschedule may perform silently |

## Idempotency

`payment_transactions` carries `UNIQUE(obligation_id, idempotency_key_hash)`, and the
raw key is never stored — only its SHA-256. A repeated request with the same key
returns the first outcome with `replayed = true` and writes nothing; if two identical
requests race, the duplicate-key error is caught and answered the same way.

## Routes

| Method | Route | Guard |
| --- | --- | --- |
| GET | `/api/v1/me/appointments/{appointment}/obligation` | patient ownership |
| POST | `/api/v1/providers/{provider}/obligations/{obligation}/payments` | `provider.access` |
| POST | `/api/v1/providers/{provider}/obligations/{obligation}/refunds` | `provider.access` |
| POST | `/api/v1/providers/{provider}/obligations/{obligation}/void` | `provider.access` |

Recording requires an `Idempotency-Key` header (422 without one), `amount_minor` as a
positive integer and `method` in `cash`, `card`, `transfer`. A patient reading someone
else's obligation gets a 404, and a patient recording a payment gets a 403: money is
recorded by staff only.

Refusals are 409 with a reason: `obligation_not_found`, `obligation_void`,
`obligation_not_voidable`, `refund_exceeds_paid`.

## What the tests prove

`tests/Feature/PaymentObligationApiTest.php`:

- a booking creates an obligation from the price snapshot;
- changing the offering's price afterwards leaves the old obligation alone and the
  next booking picks up the new price;
- a cash payment marks the obligation `paid` with exactly one ledger entry and one
  history row;
- a full refund marks it `refunded` with a second entry;
- the same idempotency key twice records one entry and replays;
- a patient cannot record a payment (403), and reads only their own obligation (404
  for anyone else's);
- a partially paid obligation cannot be voided, an unpaid one can;
- the ledger refuses an `UPDATE`.

## Not in this phase

- Any gateway: no sessions, no webhooks, no card data, no provider accounts.
- Commission assessment (G-02) and merchant-of-record decisions (G-01).
- Refunds against a gateway, chargebacks, partial-refund policy, receipts.
- Gateway refunds, chargebacks and receipts for the closed obligation of a
  cross-offering reschedule: the old obligation is `void` with a history reason, and
  the refund itself is a Phase 7 money action a human records.
