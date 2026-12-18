# Phase 12 — Provider reports

Scope, as the owner set it: appointments, revenue from the ledger, and the no-show /
cancellation rates. Provider-scoped, behind a reports permission, patient refused.

## Routes

| Method | Route | Guard |
| --- | --- | --- |
| GET | `/api/v1/providers/{provider}/reports/appointments?from&to&branch_id&doctor_profile_id` | `provider.access` + `provider.reports` |
| GET | `/api/v1/providers/{provider}/reports/revenue?from&to&branch_id` | same |
| GET | `/api/v1/providers/{provider}/reports/rates?from&to&branch_id&doctor_profile_id` | same |

`provider.reports` is a new gate: the `reports` capability, or the provider
supervisor. The range is required and must run forwards; a `branch_id` or
`doctor_profile_id` that does not belong to this provider is a 404, so a filter
cannot be used to read another tenant's data.

## The three reports

**Appointments.** One grouped query over the provider's appointments in the range:
`date(starts_at)`, doctor, status. The response carries the flat rows plus the
totals by status, by day and by doctor, so a client can render any of them without a
second request.

**Revenue.** One grouped query over the **payment ledger** joined through the
obligation to the appointment for the branch: `sum(amount_minor)` per day, branch,
currency and entry type. Collected, refunded and the net difference are reported per
period and per currency. Currencies are never added together. The obligation's
`state` is derived from the ledger, so it is not what a report calls revenue.

**Rates.** Counts by status in one query, then the two rates:

- `no_show_rate` = no-shows / (completed + no-shows) — the visits that were supposed
  to happen.
- `cancellation_rate` = `cancelled_by_*` / every appointment booked in the range.

Both definitions are returned with the numbers, and both are recorded as decisions
(P12-03).

## Days are the branch's local days

A clinic's day is its own, not UTC. The aggregate runs per **UTC hour** in SQL, and
each hour is turned into a date in PHP through the branch's IANA `branches.timezone`
(default `Africa/Cairo`), so no MySQL timezone tables are needed and Egyptian daylight
saving is applied correctly. Each response reports `"day_basis": "branch local day"`
and the `timezone` it used (`per branch` when the report spans several).

The SQL window is widened by a day on each side and the exact local range is applied
after the conversion, so an appointment at 23:30 Cairo counts on that local day and
one at 00:30 on the next. That case is a test.

## Tests

The assertions are on the figures: four appointments across two branches in March
(two completed, one no-show, one cancelled) give `total 4`, `no_show_rate 0.3333`,
`cancellation_rate 0.25`; a March ledger of 25 000 paid, 5 000 refunded and a second
branch's 10 000 paid gives `collected 35000, refunded 5000, net 30000`, and
`20000` net for the branch filter. Also covered: an April appointment outside the
range, a member without the capability (403), a patient (403), another provider's
supervisor (403), a foreign branch (404), and a backwards range (422).

## Not built

- Charts, exports (CSV/PDF), and scheduled report emails.
- Revenue recognition: this reports cash collected, not earned revenue.
- Per-doctor financial splits and commission (G-02 is still closed).
- Branch-local day boundaries (Q-12).
