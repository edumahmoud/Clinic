# Booking: the settled rules

This is the authority for booking in ClinicFlow. Where code and this file disagree, the
file wins and the code is the thing that changes.

## Who may book

**A patient, or a member holding the `booking` capability.** Nobody else.

The `booking` capability is granted **per member** by the centre's manager, like every
other capability (`finance`, `operations`, `clinical`, `staff`, `reports`, `collection`).
It is not a role and it is not a job title:

- The centre's phone line (the call centre) holds it.
- The reception desk does **not** hold it by role: `booking_employee` is one role for both
  the desk and the phone line, and the migration `add_job_title_to_memberships` says the
  job title is the name a clinic uses, not a permission. Matching on that text is
  therefore not a rule - the grant is.
- The supervisor does **not** hold it by role either. The supervisor's "every capability
  by role" shortcut is exactly what this rule must not inherit; a supervisor who takes
  bookings is granted `booking` explicitly like anyone else.

Enforced in `AppointmentController::actorRole()`: a member who is not the patient needs
`provider_capability` `booking` on the branch the slot belongs to. A refusal is
`403 booking_capability_required`.

## The ten rules

1. Only the patient or the call centre (`booking` grant) creates a booking.
2. The flow is branch → speciality → doctor → service → slot.
3. The price comes from the service at booking time.
4. Available slots come from the doctor's published week, honouring day-off and
   hours exceptions.
5. A per-doctor daily cap is counted in the **branch's** local time; a full day is closed
   with a clear message.
6. Confirmation is instant; there is no clinic approval step. (The only exception in the
   code is a service that requires online payment: it is held for ten minutes while the
   payment is made, then expires. Approval itself is retired.)
7. Booking is atomic: two people cannot take the same slot.
8. The price is fixed on the booking and never changes when the service price changes
   later.
9. The booking code is `CF-XXXXXX`.
10. Cancel and reschedule use the same path and the same rules.

Where each is implemented: `App\Booking\BookingService` (creation, price snapshot,
idempotency, daily limit inside the transaction with the slot row locked),
`App\Booking\SlotGenerator` + `App\Scheduling\Availability` (rules and exceptions),
`App\Booking\BookingReference` (`CF-` prefix), `App\Booking\AppointmentTransitions`
(cancel/reschedule share the lifecycle).

## Money: the settled shape

No payment gateway. The patient sees the visit's price in the app, pays at the centre, and
**reception confirms the payment at the desk** - that confirmation is what closes the
obligation. Finance reads the ledger, issues receipts and records refunds.

## The flow, as the product settled it

Two cases, one flow. The only difference is who makes the first booking.

**Case 1 - the patient books from the mobile app**

1. The patient picks a service or a doctor.
2. He opens "book appointment".
3. The available slots are listed.
4. He picks a slot.
5. The slot is marked booked platform-wide.
6. On the appointment's own day, from 00:00 in the branch's local time, that day's booked
   appointments appear in the call centre's list.
7. The call centre calls the patient and answers with one of three buttons: confirm,
   cancel, not confirmed.
8. The desk sees a confirmed booking as confirmed and an unconfirmed one as unconfirmed.
   A cancelled booking frees its slot again, platform-wide.

**Case 2 - the call centre books**

The same flow, except the call centre makes the first booking instead of the patient
(`booking` capability, `/app/book`). Everything after step 5 is identical.

## The confirmation call

The confirmation is **not** the approval step that was retired. That one asked the clinic
whether a booking would be honoured; this one is a phone call the call centre makes on the
day, to find out whether the patient is coming.

Its answer lives on the appointment in its own column, `confirmation_state`, because it is
not the visit's lifecycle - a visit is a booking until the desk arrives the patient:

| state | meaning |
| --- | --- |
| `booked` | the state every new booking starts in; nobody has called yet |
| `confirmed` | the call centre reached the patient and they are coming |
| `not_confirmed` | the patient did not answer, or would not confirm |
| `cancelled` | the booking was cancelled; the slot went back to the platform |

The two transitions are the `booking` capability's, on the visit's own branch, and the
supervisor does not hold them by role:

- `POST providers/{provider}/appointments/{appointment}/confirm-booking`
- `POST providers/{provider}/appointments/{appointment}/not-confirmed`
- cancelling reuses the booking path (`POST /api/v1/appointments/{appointment}/cancel`), so
  the call centre's cancel and the patient's cancel are one rule with one effect.

**The slot stays closed until the call centre decides, and only cancel frees it.**
`booked` holds the slot, `confirmed` holds it, `not_confirmed` holds it too - the visit is
still on the books and the time is still the patient's until somebody cancels it. Cancel
releases the reservation and reopens the slot in the same transaction
(`CapacityRelease::forAppointment`). The patient's own cancellation keeps that behaviour:
it frees the slot as well.

## The cycle around it

1. **The patient** books from the marketplace in the app.
2. **The call centre** books from `/app/book`, and on the day works the confirmation list.
3. **The reception desk** does not book. It works today's queue: arrival, no-show, and
   sending the patient to the room, and it reads confirmed and unconfirmed bookings apart.
4. A booking lands in three places at once: the doctor's schedule, the branch's queue for
   that day, and a financial obligation for the visit.
5. **The doctor** marks attendance on their own day and writes the diagnosis and orders.
6. **Payment is recorded at the visit.** There is no payment gateway for now: the patient
   sees the visit's price, pays at the centre, and **reception's confirmation at the desk**
   is what closes the obligation. The finance screen is for the ledger, the receipts and
   refunds - not the primary place a payment is confirmed.
7. **Reports** aggregate the result per branch.

## Money: the settled shape

No payment gateway. The patient sees the visit's price in the app, pays at the centre, and
reception confirms the payment at the desk - that confirmation is what closes the
obligation. Finance reads the ledger, issues receipts and records refunds.

## What the web does not do

- It does not book as the patient. A patient books in the app.
- It does not offer the booking screen to a member without the `booking` grant; the nav
  entry and the screen both follow the capability, and the API refuses regardless.
- It does not create a patient record from the booking screen. A new walk-in is registered
  at the desk first (`POST providers/{provider}/patients`), then booked.
