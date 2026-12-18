# Phase 5 — Booking API

Scope of this phase: the HTTP surface for the booking lifecycle that already
exists in `App\Booking`. No new domain behaviour was added; the controllers
authorise, validate and translate the service's result into a response code.

## Routes

All under `/api/v1`, all behind `auth:sanctum`.

| Method | Route | Guard | What it returns |
| --- | --- | --- | --- |
| GET | `providers/{provider}/services` | `provider.access` | The provider's active services and offerings |
| GET | `providers/{provider}/doctors/{doctor}/schedule` | `provider.access` | Published schedule versions with their weekly rules |
| GET | `providers/{provider}/availability?offering_id&from&to` | `provider.access` | Open slots in a window of branch-local dates |
| POST | `appointments` | `throttle:bookings` + patient-or-member | Atomic booking, `Idempotency-Key` header required |
| POST | `appointments/{appointment}/cancel` | `throttle:bookings` + patient-or-member | Cancellation with a mandatory reason |
| POST | `appointments/{appointment}/reschedule` | `throttle:bookings` + patient-or-member | Move to another slot |

## Why the booking routes are not provider-scoped

`provider.access` reads the provider from the route, and it answers one question:
"is this user an active member of this provider?" A patient is not a member of the
clinic they book at, so putting `provider.access` on the booking routes would make
patient self-booking impossible.

The provider is therefore resolved from the resource itself — the slot's
`provider_id`, or the appointment's — and the controller authorises one of two
things:

- the caller is the patient on the record (`patients.user_id`), acting as
  `patient`, or
- the caller is an active member of the provider that owns the record, acting as
  `provider`.

Anything else is a 403, which is the same answer a member of another provider gets.
The reads stay provider-scoped and keep the middleware, because a patient reading a
catalogue is a future patient-facing surface with its own rules (see "Not in this
phase").

## Validation

`CreateAppointmentRequest`, `CancelAppointmentRequest`, `RescheduleAppointmentRequest`
and `AvailabilityRequest` hold the rules:

- `slot_id` and `patient_id` must be UUIDs that exist; `reason` is 3–255 characters;
- `Idempotency-Key` is a required header of 1–255 characters on booking, checked in
  the request so a missing key is a 422 rather than a duplicate booking;
- availability dates are `Y-m-d`, `to` cannot precede `from`, and the window is
  capped at 62 days so one call cannot ask for a year of slots.

## Rate limiting

`throttle:bookings` is 20 writes per minute per authenticated user, not per address:
a clinic shares one address, and one patient retrying should not throttle the front
desk. The limiter is defined next to the existing `auth` limiter.

## Response codes

The controller returns the service's own verdict:

| Code | When |
| --- | --- |
| 201 | A booking or a reschedule created something new |
| 200 | A replay of the same idempotency key, or a cancellation |
| 401 | No token |
| 403 | Not the patient on the record and not a member of that provider |
| 404 | Slot, patient or appointment not found |
| 409 | The service refused: `slot_not_open`, `slot_already_reserved`, `doctor_busy`, `appointment_not_cancellable`, `lock_wait_timeout`, `deadlock`, `idempotency_key_reused_with_different_payload` |
| 422 | Validation, including a missing `Idempotency-Key` |

A conflict is a response, never an exception: the `reason` field carries the
machine-readable cause.

## Tests

`tests/Feature/BookingApiTest.php` runs against MySQL over HTTP:

- catalogue for a member, 401 without a token, 403 for a member of another provider;
- availability returns the open slot, and a reversed range is a 422;
- a patient books their own slot (201), the same key replays (200), a missing key is
  a 422, booking for someone else is a 403, a second booking of the same slot is a
  409 with a reason;
- a patient cancels their own appointment (200, slot back to `open`), a missing
  reason is a 422, someone else's appointment is a 403;
- a reschedule returns 201 with a new appointment id, and moving onto a taken slot
  is a 409;
- the doctor schedule lists published versions only.

## Decisions recorded here (approved by the owner, 18 December 2026)

| # | Decision | Why |
|---|---|---|
| P5-01 | The three reads are provider-scoped and carry `provider.access`; the three writes resolve the provider from the slot or the appointment and authorise either the patient on the record or an active member | a patient is not a member of the clinic they book at, so a hard `provider.access` gate on booking would make patient self-booking impossible; a stranger and a member of another provider both still get 403 |
| P5-02 | `throttle:bookings` is keyed per authenticated user, not per address | a clinic shares one address, and one patient retrying must not throttle the front desk |

## Not in this phase

- Patient-facing catalogue reads (`GET /me/appointments`, patient-scoped service
  browsing): those need their own guard, because a patient has no membership.
- Provider staff listing and managing appointments (`GET /providers/{provider}/appointments`).
- Approve, reject, check-in, start, complete and no-show transitions.
- Payment obligation snapshot and the payment-driven confirmation.
