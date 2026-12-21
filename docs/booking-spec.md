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

## The confirmation call: the authority for this step

The booking is not final when the patient makes it. It stays **booked** and keeps its slot
closed across the whole platform until the call centre decides. The call centre's screen
lists the day's booked appointments from 00:00 in the branch's own time, and each one is
answered with one of three buttons: **confirm**, **not confirmed**, **cancel**.

| State | Who sets it | The slot | Reception sees |
| --- | --- | --- | --- |
| `booked` | the booking itself | closed | "بانتظار الاتصال" |
| `confirmed` | call centre, `booking` grant | closed | a confirmed row |
| `not_confirmed` | call centre, `booking` grant | closed | a not-confirmed row |
| `cancelled` | call centre, `booking` grant, or the patient | **freed** | nothing to attend |

The rules, as the product settled them:

1. **The right to confirm is a capability, not a job title.** `booking` is what opens the
   call-centre screen and its three buttons. No role name, no job title, no
   `provider_supervisor` shortcut: a member without the grant is refused by the API and
   does not see the screen.
2. **Only a cancellation frees the slot.** Confirm and not-confirmed both leave the slot
   closed exactly as booked left it. The patient's own cancellation keeps its current
   behaviour and frees the slot too.
3. **Confirmed and not-confirmed both reach reception**, and both are attended the same
   way: a patient who does not turn up is a normal no-show and the slot is released, the
   same as a confirmed patient who does not attend. The no-show transition frees the
   slot through `CapacityRelease`, and it is the desk's to record.
4. **Reception's list follows the call centre's action.** The desk's day shows the
   confirmation state of every row, so the list it works is the list the calls produced.
5. **Two employees cannot decide the same visit at the same moment.** The decision is a
   compare-and-set on `confirmation_state`: the write carries the state it read, and a
   write that finds a different state writes nothing and is refused with `409
   confirmation_already_decided`. The row keeps the decision that landed first, and the
   audit trail carries one line for it. Two tests hold this: a second employee deciding a
   visit the first one decided, and a double press on the same button.

### Who works the call centre's tabs

The tabs, the claim and the three buttons are the `booking` grant's. Whether reception
reads these tabs, and whether it may claim and decide or only read, is still open: the
screen reads two lists in `ui/src/lib/permissions.ts` (`CALL_VIEW_CAPABILITIES` and
`CALL_CLAIM_CAPABILITIES`), and those two are the whole switch. Adding `operations` to the
first lets the desk read the tabs; adding it to the second lets the desk claim and decide.
The API keeps the `booking` grant on the claim and the decisions regardless, so opening
the read for the desk is a UI change and opening the actions is a grant.

### The capability split

| Screen | Capability | Not held |
| --- | --- | --- |
| Call centre (`/app/calls`) | `booking` | operations, finance |
| Reception desk (`/app/desk`) | `operations` + `finance` | `booking` |

The split is enforced by the API and mirrored by the nav and the screens: a member sees
the screens their grants open and nothing else. Member creation offers a preset
(reception → operations + finance, call centre → booking) as a convenience in the form
only; nothing is gated on it, and the grants remain the authority.

### The call lists: one owner per call

A call centre has several employees working the same day, and each of them works a list of
their own. The model, as the product owner chose it, is an owner on the visit with an
explicit claim:

- `confirmation_owner_user_id` on the appointment, null until an employee takes the call.
- The call-centre screen is three tabs: **طلبات الحجز**, the shared queue of bookings
  nobody has claimed; **كل الطلبات**, every booking this employee may see with its state;
  and **قائمتي**, the calls he claimed. A row another employee claimed appears in no tab
  and in no count, so no employee reads another's list.
- A call is taken with an explicit **استلام المكالمة** action, not by opening the row:
  a list someone is browsing is not a list someone is working. The claim is the same
  compare-and-set the decision uses - the write carries "unclaimed" as the state it read -
  so two employees pressing استلام on the same patient cannot both win, and the loser is
  refused with `409 claim_taken` and told the call is already someone else's.
- The three decision buttons answer a call that is the employee's own. An unclaimed visit
  answers `409 claim_required` and a visit a colleague holds answers `403 not_your_call`.
- A cancellation releases the claim with the state: nobody is calling a visit that is off
  the books.
- A booking is decided once: only a `booked` visit takes a decision, and anything else
  answers `409 confirmation_already_decided`.
