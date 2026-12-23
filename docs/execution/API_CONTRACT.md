# ClinicFlow — HTTP API contract

**Base URL:** `/api/v1` · **Status:** implemented and covered by tests (see
`docs/execution/DECISIONS.md` for the decisions behind it)

This is the contract the clients build against: every route that exists today, what
it takes, what it returns, and every code it can return.

## Conventions

- **Auth.** Every route below except the three sign-in routes requires a bearer
  token: `Authorization: Bearer <token>`. A browser SPA may instead present the
  session cookie the same sign-in routes set.
- **Tenant.** Routes under `/providers/{provider}` answer **403** for a user who is
  not an active member of that provider. Routes under `/me` answer **404** for
  anything that does not belong to the caller.
- **Money** is always an integer in minor units (piastres). Never a float.
- **Booking reference.** Every appointment carries a short `booking_reference` such
  as `CF-7K3M9A` — `CF-` plus six characters from an alphabet without I, O, 0 or 1, so
  it can be read aloud. The UUID stays the key; the reference is what a person quotes.
  It is returned by every booking response and stays the same on replay.
- **Time** is UTC `DATETIME(6)` (`2027-06-01 09:00:00.000000`). Availability and
  scheduling take and return dates in the branch's timezone, stated in the response.
- **Idempotency.** `POST /appointments`, `/cancel`, `/reschedule`, payments and
  refunds accept an `Idempotency-Key` header. Booking and payment recording require
  it; repeating it returns the first outcome with `replayed: true` and writes nothing.
- **Errors.** Validation failures are `422` with Laravel's shape
  `{"message": ..., "errors": {"field": ["..."]}}`. Business refusals are `409` with
  a machine-readable `reason`.

| Code | Meaning |
| --- | --- |
| 200 | OK, replay, or a state change that created nothing |
| 201 | A new booking, reschedule, ledger entry or void |
| 401 | No token, or an invalid one |
| 403 | Authenticated but not allowed (wrong tenant, patient acting as staff, inactive account) |
| 404 | The resource does not exist, or does not belong to the caller |
| 409 | The domain refused, with a `reason` |
| 422 | Validation |
| 429 | Rate limited |

---

## 1. Authentication

### POST `/auth/register`

Creates an active account and signs it in. Rate limit: 10/minute per address.

```json
{"name": "Nour Hassan", "email": "nour@example.test", "phone": "+201234567890", "password": "correct-horse-battery"}
```

`phone` is optional (`^\+[1-9][0-9]{7,14}$`), `password` is at least 12 characters.
Email is stored lower-cased.

**201**

```json
{
  "user": {"id": "…", "name": "Nour Hassan", "email": "nour@example.test", "phone": "+201234567890", "account_status": "active", "last_authenticated_at": "2026-12-18T15:02:11+00:00"},
  "token": "12|plain-text-token",
  "token_type": "Bearer"
}
```

`422` on a duplicate email or a weak password.

### POST `/auth/login`

```json
{"email": "nour@example.test", "password": "correct-horse-battery"}
```

**200** — same body as register, and also sets the SPA session cookie.

| Code | When |
| --- | --- |
| 422 | Wrong credentials (`errors.email`) |
| 403 | The account is not active |
| 429 | 5 failures in a minute for that email + address |

### POST `/auth/token`

Same body as login; returns the same body **without** creating a session. For clients
that must not hold a cookie.

### GET `/auth/me`

**200** `{"user": {...}}` · **401** without a token.

### POST `/auth/logout`

Revokes the presented token and clears the session. **200** `{"status": "signed_out"}`.

---

## 2. Provider catalogue (member only)

### GET `/providers/{provider}`

```json
{"provider": {"id": "…", "display_name": "Nile Clinic", "status": "active", "branches": 2}, "viewer": {"id": "…"}}
```

### GET `/providers/{provider}/services`

```json
{
  "services": [{"id": "…", "service_code": "CONSULT", "name_ar": "استشارة", "name_en": "Consultation", "default_duration_minutes": 30}],
  "offerings": [{"id": "…", "service_id": "…", "doctor_profile_id": "…", "branch_id": "…", "booking_mode": "instant", "duration_minutes": 30, "price_minor": 25000, "currency": "EGP", "collection_policy": "pay_at_clinic"}]
}
```

An offering is what a patient actually books: a service, a doctor and (optionally) a
branch, with its own mode, duration and price.

### GET `/providers/{provider}/doctors/{doctor}/schedule`

Published schedule versions only; drafts are internal.

```json
{
  "doctor_profile_id": "…",
  "schedules": [{"id": "…", "offering_id": "…", "schedule_version": 1, "timezone": "Africa/Cairo", "rules": [{"weekday": 1, "local_start": "09:00:00", "local_end": "17:00:00", "break_start": null, "break_end": null}]}]
}
```

`weekday` is 1–7 (ISO, Monday first).

### GET `/providers/{provider}/availability?offering_id=…&from=2027-06-01&to=2027-06-30`

`from` and `to` are `Y-m-d` **in the branch's calendar**; the window is capped at 62
days. Only open slots with no live reservation are returned.

```json
{"offering_id": "…", "timezone": "Africa/Cairo", "from": "2027-06-01", "to": "2027-06-30", "slots": [{"id": "…", "starts_at": "2027-06-01 09:00:00", "ends_at": "2027-06-01 09:30:00"}]}
```

| Code | When |
| --- | --- |
| 404 | The offering does not belong to this provider |
| 422 | Missing field, `to` before `from`, window over 62 days |

---

## 3. Booking

These three routes carry the provider **inside the resource**, not the URL, because a
patient is not a member of the clinic they book at. The caller must be either the
patient on the record or an active member of that provider; anything else is 403.

### POST `/appointments`

Headers: `Idempotency-Key: <1–255 chars>` (required). Rate limit: 20/minute per user.

```json
{"slot_id": "…", "patient_id": "…"}
```

**201**

```json
{"status": "confirmed", "appointment_id": "…", "booking_reference": "CF-7K3M9A", "replayed": false}
```

`status` is the appointment's status: `confirmed`, `pending_approval` (approval-mode
offering) or `awaiting_payment` (online-required offering).

**200** — the same key repeated: the original result with `"replayed": true`.

| Code | `reason` |
| --- | --- |
| 409 | `slot_not_found`, `offering_not_found`, `slot_not_open`, `slot_already_reserved`, `doctor_busy`, `lock_wait_timeout`, `deadlock`, `idempotency_key_reused_with_different_payload` |
| 422 | Missing `slot_id`/`patient_id`, or a missing `Idempotency-Key` (`errors.idempotency_key`) |

A booking also creates the payment obligation, at the price the offering has at that
moment.

### POST `/appointments/{appointment}/cancel`

```json
{"reason": "travel plans changed"}
```

**200** `{"status": "cancelled_by_patient", "appointment_id": "…", "booking_reference": "CF-7K3M9A", "replayed": false}`

The actor is recorded in the status itself: `cancelled_by_patient`,
`cancelled_by_provider` or `cancelled_by_platform` depending on who asked. The
reservation is released, the occupancy block is released and the slot returns to
`open`, all in one transaction. Repeating the same cancellation replays it.

| Code | `reason` |
| --- | --- |
| 409 | `appointment_not_found`, `appointment_not_cancellable` |
| 422 | `reason` missing or shorter than 3 characters |

### POST `/appointments/{appointment}/reschedule`

```json
{"slot_id": "…"}
```

**201** `{"status": "rescheduled", "appointment_id": "<new appointment id>", "booking_reference": "CF-9QW2XZ"}`

The new appointment points at the old one through `rescheduled_from_id`, and the old
one becomes `rescheduled`. Same offering: the price the patient agreed to travels
with the move. Different offering of the same doctor: the old obligation is closed as
`void` and a new one is opened at the new price.

| Code | `reason` |
| --- | --- |
| 409 | `appointment_not_found`, `appointment_not_cancellable`, `slot_not_found`, `slot_not_open`, `slot_already_reserved`, `doctor_busy`, `reschedule_across_doctors`, `reschedule_across_booking_modes`, `reschedule_same_slot`, `obligation_settled`, `lock_wait_timeout` |

---

## 4. Public marketplace (any signed-in user)

No provider membership is needed: a patient is not a member of the clinic they book
at. What these routes never show is a provider that is not active — a suspended
provider is a **404**, not a partially hidden row.

### GET `/marketplace/providers?per_page=20`

```json
{"data": [{"id": "…", "display_name": "Nile Clinic", "provider_type": "clinic", "country_code": "EG", "default_currency": "EGP"}], "meta": {"total": 1, "per_page": 20, "current_page": 1, "last_page": 1}}
```

### GET `/marketplace/providers/{provider}/offerings`

```json
{"provider_id": "…", "services": [{"id": "…", "name_ar": "استشارة", "name_en": "Consultation", "default_duration_minutes": 30}], "offerings": [{"id": "…", "service_id": "…", "doctor_profile_id": "…", "branch_id": "…", "booking_mode": "instant", "duration_minutes": 30, "price_minor": 25000, "currency": "EGP", "collection_policy": "pay_at_clinic"}]}
```

**404** when the provider does not exist or is not active.

### GET `/marketplace/offerings/{offering}/availability?from=2027-06-01&to=2027-06-30`

Advisory only — booking revalidates the slot under the guard row, so a stale answer
here can never produce a double booking. Same window rules as the provider-scoped
availability: `Y-m-d` in the branch calendar, at most 62 days.

```json
{"offering_id": "…", "timezone": "Africa/Cairo", "from": "2027-06-01", "to": "2027-06-30", "slots": [{"id": "…", "starts_at": "2027-06-01 09:00:00", "ends_at": "2027-06-01 09:30:00"}]}
```

| Code | When |
| --- | --- |
| 404 | Unknown offering, or its provider is not active |
| 422 | Bad dates, or a window over 62 days |

## 5. The patient's own appointments

### GET `/me/appointments?scope=upcoming|past&per_page=15`

`scope` defaults to `upcoming`; `per_page` is capped at 50.

```json
{
  "data": [{"id": "…", "provider_id": "…", "branch_id": "…", "doctor_profile_id": "…", "offering_id": "…", "status": "confirmed", "starts_at": "2027-06-01 09:00:00.000000", "ends_at": "2027-06-01 09:30:00.000000", "duration_minutes": 30, "price_minor": 25000, "currency": "EGP", "rescheduled_from_id": null}],
  "meta": {"total": 1, "per_page": 15, "current_page": 1, "last_page": 1}
}
```

### GET `/me/appointments/{appointment}`

**200** `{"appointment": {...}}` · **404** when the appointment is not the caller's.

### GET `/me/appointments/{appointment}/obligation`

**200**

```json
{"obligation": {"id": "…", "appointment_id": "…", "amount_minor": 25000, "currency": "EGP", "collection_policy": "pay_at_clinic", "state": "unpaid"}}
```

**404** when it is not the caller's. A patient can read this and nothing else about
money: recording a payment is staff-only.

### Patient longitudinal medical file

The patient's own medical portal is the Flutter mobile app; there is no patient web
portal. Clinical content is readable only by the patient who owns the file and a
doctor with a current treating appointment relationship. Reception, booking employees,
supervisors, clinic administrators and platform administrators are denied even if they
hold operational or administrative capabilities.

#### GET `/me/medical-file`

Returns the patient's fixed medical profile and longitudinal visit history across
providers.

```json
{
  "patient": {"id": "…", "name": "…"},
  "profile": {
    "blood_group": "O+",
    "chronic_conditions": ["…"],
    "allergies": ["…"],
    "current_medications": ["…"],
    "emergency_contact_name": "…",
    "emergency_contact_phone": "+201000000000",
    "emergency_contact_relationship": "…"
  },
  "visits": [{
    "appointment_id": "…",
    "starts_at": "2027-06-01 09:00:00",
    "status": "completed",
    "doctor_profile_id": "…",
    "doctor_name": "…",
    "records": [{
      "id": "…",
      "diagnosis": "…",
      "notes": "…",
      "corrects_record_id": null,
      "created_at": "2027-06-01 09:30:00"
    }]
  }]
}
```

`profile` is `null` until the patient saves medical details. `visits` is ordered
newest first. The patient sees all their own visits; a doctor-scoped request below
contains only that doctor's visits within the provider.

#### PUT `/me/medical-file/profile`

Patient-owned update. Omitted fields are preserved; submitted arrays replace their
respective list.

```json
{
  "blood_group": "O+",
  "chronic_conditions": ["…"],
  "allergies": ["…"],
  "current_medications": ["…"],
  "emergency_contact_name": "…",
  "emergency_contact_phone": "+201000000000",
  "emergency_contact_relationship": "…"
}
```

**200** `{"saved": true}` · **403** when the patient does not own the profile ·
**422** for invalid blood group, list values or contact fields.

#### GET `/providers/{provider}/patients/{patient}/medical-file`

Doctor-only view. The doctor must have a current treating appointment relationship
with this patient at this provider. It returns the same profile and only the visits
belonging to that doctor in this provider. Cross-provider access remains denied until
a separate patient-granted consent and revocation workflow is implemented.

Every successful read and profile update appends an access-audit event. The access
log is append-only and contains metadata only, never medical content.

---

## 6. Provider operations (member only)

Guard: `provider.access` plus the `operations` capability (or the supervisor).

### GET `/providers/{provider}/appointments?status=&doctor=&from=&to=&per_page=25`

`from`/`to` are `Y-m-d` compared against the stored UTC timestamps; `per_page` is
capped at 100.

```json
{
  "data": [{"id": "…", "patient_id": "…", "branch_id": "…", "doctor_profile_id": "…", "offering_id": "…", "status": "confirmed", "starts_at": "…", "ends_at": "…", "booking_mode": "instant"}],
  "meta": {"total": 1, "per_page": 25, "current_page": 1, "last_page": 1}
}
```

### GET `/providers/{provider}/appointments/revision?from=&to=&branch_id=`

What changed in the day, as one short token, for a screen that polls while it works.
It answers about exactly the rows `GET /providers/{provider}/appointments` would return
to the same caller - same scope, same branch rule, same `booking` visibility - so a
screen never refreshes for a change it will not be shown.

```json
{"revision": "12:483920183:2026-12-21 09:31:02", "rows": 12}
```

The token is the row count, a checksum of the fields a screen draws (id, status,
confirmation state, confirmation owner) and the last write. The rows themselves are
fetched only when the token moves.

### POST `/providers/{provider}/appointments/{appointment}/{action}`

Guard: the `operations` capability (or the supervisor). A doctor without it gets 403.

`action` is one of `check-in`, `start`, `complete`, `no-show`. `approve` and `reject` are retired with the approval product and answer 404.

```json
{"reason": "doctor unavailable"}
```

`reason` is required for `reject` and `no-show` (3–255 characters) and optional
otherwise.

**200** `{"status": "<new status>", "appointment_id": "…", "booking_reference": "CF-7K3M9A"}`

| Action | From → to |
| --- | --- |
| `approve` | retired: not routed (legacy `pending_approval` rows only) |
| `reject` | retired: not routed (legacy `pending_approval` rows only) |
| `check-in` | `confirmed` → `checked_in` |
| `start` | `checked_in` → `in_progress`, and only once the visit's obligation is paid (G-06, collection first) |
| `complete` | `in_progress` → `completed` |
| `no-show` | `confirmed` → `no_show` |

| Code | `reason` |
| --- | --- |
| 409 | `transition_not_allowed` (any other from-state), `payment_not_collected` (`start` before the money is recorded), `no_show_too_early`, `appointment_not_found`, `lock_wait_timeout` |
| 422 | `reason` missing where required |

Rejection frees the slot. Completion and no-show close the reservation and the
occupancy block; the slot is not reopened because its time has passed.

### Branch scope

A capability grant may name a branch. `provider.capability` checks the `branch_id`
the request carries (query or body), and the provider's appointment list filters by
`branch_id`; a member whose grant is branch-scoped must send it, or the list answers
`403 branch_scope_required`.

### Booking refusals

`409 daily_limit_reached` when the doctor's day is full. `422 approval_mode_retired`
when an offering asks for `booking_mode: approval`; every booking is `instant`.

### Doctor daily limit

`PATCH /me/doctor` with `daily_appointment_limit` (1..200, or `null` to clear it).
`GET` and `POST /me/doctor` return it. The count is per doctor per branch-local day.

### Booking refusals

`409` with `reason` in `provider_not_active`, `branch_not_active`, `offering_not_active`,
`offering_not_effective`, `slot_already_reserved`, `slot_not_open`, `doctor_busy`.
A provider that is `suspended` or `closed` also denies its own staff on every route
under `/providers/{provider}` (403).

### POST `/providers/{provider}/obligations/{obligation}/payments`

Guard: the `finance` capability (or the supervisor).

Headers: `Idempotency-Key` (required).

```json
{"amount_minor": 25000, "method": "cash", "reason": "paid at the desk"}
```

`method` is `cash`, `card` or `transfer`. `amount_minor` is a positive integer.

**201** `{"state": "paid", "obligation_id": "…", "replayed": false}`
**200** — the same key repeated: `"replayed": true`, no second entry.

| Code | `reason` |
| --- | --- |
| 409 | `obligation_not_found`, `obligation_void` |
| 422 | Missing or non-positive `amount_minor`, unknown `method`, missing key |

### POST `/providers/{provider}/obligations/{obligation}/refunds`

Same request shape; the amount may not exceed what has actually been paid.

**201** `{"state": "refunded", "obligation_id": "…"}`

| Code | `reason` |
| --- | --- |
| 409 | `obligation_not_found`, `obligation_void`, `refund_exceeds_paid` |

### POST `/providers/{provider}/obligations/{obligation}/void`

```json
{"reason": "duplicate booking"}
```

**201** `{"state": "void", "obligation_id": "…"}` · **409** `obligation_not_voidable`
once any money has been recorded (`reason` is required, 3–255 characters).

### Obligation states

`unpaid` → `partially_paid` → `paid`, with `refunded` when the net paid returns to
zero and `void` when the obligation is closed without money. The state is derived
from the ledger (`payments − refunds`), never set by hand.

---

## 7. Provider onboarding and staff

### POST `/providers`

Any signed-in user. Creates the provider and its first supervisor in one transaction.

```json
{"provider_type": "clinic", "legal_name": "New Clinic LLC", "display_name": "New Clinic", "country_code": "EG", "default_currency": "EGP"}
```

**201** `{"provider": {"id": "…", "status": "pending"}, "membership": {"role": "provider_supervisor"}}`

`country_code` and `default_currency` are optional (defaults `EG` / `EGP`) and are
upper-cased. A `pending` provider is not listed in the marketplace.

### GET `/providers/{provider}/members`

Supervisor only. Every membership of the provider with its active grants.

```json
{"data": [{"membership_id": "…", "user": {"id": "…", "name": "…", "email": "…"}, "status": "active", "roles": ["provider_supervisor"], "capabilities": ["finance"], "starts_at": "…", "ends_at": null}]}
```

### POST `/providers/{provider}/members`

Supervisor or a member with the `staff` capability. The account must already exist.

```json
{"email": "doctor@clinic.test", "role": "doctor", "capabilities": ["clinical"], "branch_id": null}
```

`email` or `user_id` (one of them), `role` is `provider_supervisor`, `doctor` or
`booking_employee`, `capabilities` is any subset of `finance`, `collection`, `clinical`,
`staff`, `reports`, `operations`,
`branch_id` is optional and must belong to this provider.

**201** the member object above.

| Code | `reason` |
| --- | --- |
| 409 | `membership_exists` |
| 404 | `user_not_found`, `branch_not_found` |
| 403 | `supervisor_required` — granting the supervisor role or the `staff` capability needs a supervisor |
| 422 | missing `email`/`user_id`, unknown role or capability, unknown email |

### PATCH `/providers/{provider}/members/{membership}`

Supervisor or a member with the `staff` capability. `role` replaces the role;
`capabilities` replaces the whole set (an empty array clears it). Either field may be
omitted.

```json
{"role": "booking_employee", "capabilities": ["collection"]}
```

**200** the member object.

| Code | `reason` |
| --- | --- |
| 403 | `self_change` — a capability change or the supervisor role on the caller's own membership |
| 403 | `supervisor_required` — a `staff`-only delegate changing a supervisor's membership, or granting the supervisor role or `staff` capability |
| 409 | `last_supervisor` — the provider would be left without a supervisor (demoting yourself is allowed only while another supervisor remains) |
| 404 | `membership_not_found` |

### POST `/providers/{provider}/members/{membership}/suspend` · `…/activate`

Supervisor only, no body. **200** the member object with the new `status`. A suspended
member's existing token gets **403** on the next provider request. `409 last_supervisor`
when the target is the provider's only supervisor, including when you suspend yourself.
`activate` on your own membership is `403 self_change`.

---

## 8. The clinical note of one visit

One note per visit: a diagnosis, notes, or both. A correction is a new record that
points at the one it corrects; nothing is ever edited in place. Every read returns the
chain oldest-first with the newest as `current`.

### POST `/providers/{provider}/appointments/{appointment}/medical-record`

The appointment's doctor, who must be an active member of the provider.

```json
{"diagnosis": "Acute pharyngitis", "notes": "Rest and fluids; review in a week."}
```

**201** `{"appointment_id": "…", "current": {"id": "…", "diagnosis": "…", "notes": "…", "corrects_record_id": null, "created_at": "…", "doctor_profile_id": "…", "patient_id": "…"}, "records": [ … ]}`

| Code | `reason` |
| --- | --- |
| 403 | `not_the_appointment_doctor` |
| 409 | `medical_record_exists` — one original record per appointment |
| 404 | `appointment_not_found` |
| 422 | neither `diagnosis` nor `notes` has content |

### GET `/providers/{provider}/appointments/{appointment}/medical-record`

Staff only, with the `clinical` capability. **200** the same chain object ·
**403** `clinical_capability_required` · **404** `appointment_not_found`,
`medical_record_not_found`.

### POST `/providers/{provider}/medical-records/{record}/corrections`

The doctor who wrote the record, at any time. Same body as the write. **201** the chain
including the new correction · **403** `not_the_appointment_doctor` · **404**
`medical_record_not_found`.

### GET `/me/appointments/{appointment}/medical-record`

The patient on the appointment. **200** the chain · **403** `not_your_record` ·
**404** `appointment_not_found`, `medical_record_not_found`.

---

## 9. The signed-in user's inbox

Notifications are written by the outbox dispatcher from events recorded in the same
transaction as the change. Every route is scoped to the authenticated account; no user
id is accepted from the client.

### GET `/me/notifications?unread=1&per_page=20`

```json
{"data": [{"id": "…", "event_type": "appointment.booked", "provider_id": "…", "payload": {"appointment_id": "…", "booking_reference": "CF-7K3M9A", "status": "confirmed"}, "read_at": null, "created_at": "…"}], "meta": {"total": 1, "per_page": 20, "current_page": 1, "last_page": 1, "unread": 1}}
```

`event_type` is one of `appointment.booked`, `appointment.cancelled`,
`appointment.rescheduled`, `appointment.approved`, `appointment.rejected`,
`appointment.checked_in`, `appointment.started`, `appointment.completed`,
`appointment.no_show`, `payment.recorded`, `payment.refunded`, `obligation.voided`,
`medical_record.written`. The payload is data, not rendered text.

### POST `/me/notifications/{notification}/read`

**200** `{"id": "…", "read_at": "…", "changed": true}` · **404** `notification_not_found`
when the notification is not the caller's.

### POST `/me/notifications/read-all`

**200** `{"marked": 3}`.

---

## 10. Provider reports

All three take `from` and `to` (`YYYY-MM-DD`, required, `to >= from`) and optional
`branch_id` / `doctor_profile_id`. Guard: `provider.access` plus `provider.reports`
(the `reports` capability or the provider supervisor). A branch or doctor outside the
provider is a 404; a patient or a member without the capability is a 403. Every
response reports `"day_basis": "branch local day"` and the `timezone` used (`per
branch` when the report spans several): dates in the response are the branch's local
dates, and the range filters on them.

### GET `/providers/{provider}/reports/appointments`

```json
{"range": {"from": "2027-03-01", "to": "2027-03-31", "day_basis": "branch local day", "timezone": "per branch"}, "filters": {"branch_id": null, "doctor_profile_id": null}, "totals": {"appointments": 4, "by_status": {"completed": 2, "no_show": 1, "cancelled_by_patient": 1}}, "by_day": {"2027-03-01": 2, "2027-03-02": 2}, "by_doctor": {"…": 4}, "rows": [{"day": "2027-03-01", "doctor_profile_id": "…", "status": "completed", "appointments": 1}]}
```

### GET `/providers/{provider}/reports/revenue`

From the payment ledger, per currency.

```json
{"range": {"from": "2027-03-01", "to": "2027-03-31", "day_basis": "branch local day", "timezone": "per branch"}, "filters": {"branch_id": null}, "totals": [{"currency": "EGP", "collected_minor": 35000, "refunded_minor": 5000, "net_minor": 30000, "entries": 3}], "rows": [{"day": "2027-03-01", "branch_id": "…", "currency": "EGP", "collected_minor": 25000, "refunded_minor": 0, "net_minor": 25000, "entries": 1}], "basis": "payment ledger entries in the range; the obligation state is derived from them and is not reported as revenue"}
```

### GET `/providers/{provider}/reports/rates`

```json
{"counts": {"total": 4, "completed": 2, "no_show": 1, "cancelled": 1, "other": 0}, "no_show_rate": 0.3333, "cancellation_rate": 0.25, "definitions": {"no_show_rate": "no_show / (completed + no_show)", "cancellation_rate": "cancelled_by_* / all appointments in the range"}}
```

A rate is `null` when its denominator is zero.

---

## 11. Platform administration

Guard: `platform.admin`, an account-level grant (not a provider membership).

### GET `/platform/providers?status=pending&per_page=20`

```json
{"data": [{"id": "…", "legal_name": "…", "display_name": "…", "provider_type": "clinic", "country_code": "EG", "status": "pending", "created_at": "…", "verified_at": null, "members": 1, "branches": 1}], "meta": {"total": 1, "per_page": 20, "current_page": 1, "last_page": 1}}
```

### POST `/providers/{provider}/status`

```json
{"status": "active"}
```

`pending`, `active`, `suspended` or `closed`. **200** `{"provider_id": "…", "status": "active"}`
· **404** `provider_not_found` · **422** unknown status · **403** for anyone without the
platform grant, including the provider's own supervisor. `verified_at` is stamped on
`active` and cleared otherwise; the marketplace follows the status.

---

## 12. Not in this contract yet

The front end, payment gateway sessions and webhooks, notifications, invitations to
addresses without an account, staff management of services and schedules, and the
marketplace routes the catalogue also lists but
this pass did not build (`/marketplace/branches`, `/marketplace/doctors`,
`/marketplace/specialties`, `/marketplace/offerings` unfiltered) — the specialty
taxonomy is still open (Q-01 family).
