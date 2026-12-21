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

## The cycle the product approved

1. **The patient** books from the marketplace in the app: branch, speciality, doctor,
   service, slot.
2. **The call centre** books from `/app/book` in the web, for a patient the centre already
   has on file: same five steps, same API, same rules.
3. **The reception desk** does not book. It works today's queue: arrival, no-show, and
   sending the patient to the room.
4. A booking lands in three places at once: the doctor's schedule, the branch's queue for
   that day, and a financial obligation for the visit.
5. **The doctor** marks attendance on their own day and writes the diagnosis and orders.
6. **Payment is recorded at the visit.** There is no payment gateway for now: the patient
   sees the visit's price, pays at the centre, and the confirmation that the patient paid
   is the reception desk's, recorded on the visit itself when it is collected. The finance
   screen is for the ledger, the receipts and refunds - not the primary place a payment is
   confirmed.
7. **Reports** aggregate the result per branch.

## What the web does not do

- It does not book as the patient. A patient books in the app.
- It does not offer the booking screen to a member without the `booking` grant; the nav
  entry and the screen both follow the capability, and the API refuses regardless.
- It does not create a patient record from the booking screen. A new walk-in is registered
  at the desk first (`POST providers/{provider}/patients`), then booked.
