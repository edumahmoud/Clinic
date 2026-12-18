# Phase 11 — Outbox and in-app notifications

Scope, as the owner set it: a transactional outbox plus in-app notifications. The
delivery channel (email, SMS, push) comes later and is not built here.

## Two tables

`outbox_events` is written **inside the transaction that makes the change**. If the
booking rolls back, the event rolls back with it; an event exists exactly when the
change committed. Each row carries the event type, the aggregate it is about, a
payload, and the recipients **resolved at write time** — who the event is for is a
fact of the moment it happened, not of when it is delivered.

`notifications` is one delivery to one person, which is what the app reads. The unique
key `(user_id, outbox_event_id)` is what makes delivery idempotent: dispatching the
same row twice inserts nothing the second time.

The channel that comes later reads the same outbox rows. Nothing in this phase has to
change for it.

## Flow

1. A domain write happens (`BookingService`, `AppointmentHistory`, `ObligationService`,
   `MedicalRecords`).
2. In the same transaction, `Outbox::record()` inserts the event.
3. `outbox:dispatch` (scheduled every minute) turns pending rows into in-app
   notifications, under a row lock, and marks the row processed in the same
   transaction.

## Events

| Event | Written by |
| --- | --- |
| `appointment.booked` | a new appointment (`from_status` is null) |
| `appointment.cancelled` | any `cancelled_by_*` transition |
| `appointment.rescheduled` | a reschedule |
| `appointment.approved` / `rejected` | `pending_approval` → `confirmed` / `rejected` |
| `appointment.checked_in` / `started` / `completed` / `no_show` | the lifecycle transitions |
| `payment.recorded` / `payment.refunded` | a ledger entry |
| `medical_record.written` | the doctor writes the note |

Every accepted appointment transition passes through `AppointmentHistory::record`, so
the mapping lives in one place (`Outbox::eventForTransition`). A status that is not
news to a person (`expired`) maps to no event.

## Recipients

- The patient on the appointment, when their patient record has a user account.
- The front desk — the provider's active supervisors and the members holding the
  `staff` capability — for what the patient did (a new booking, a cancellation, a
  reschedule) and for a no-show. The desk's own actions are already in front of it.

An event with no recipients is not written at all.

## Routes

| Method | Route | Notes |
| --- | --- | --- |
| GET | `/api/v1/me/notifications?unread=1&per_page=20` | the caller's own inbox, newest first, with an `unread` count |
| POST | `/api/v1/me/notifications/{notification}/read` | 404 when it is not the caller's |
| POST | `/api/v1/me/notifications/read-all` | returns how many were marked |

No route takes a user id from the client.

## Not built

- Any external channel: email, SMS, push. The outbox is the seam where one plugs in.
- Templates and translated copy. The payload is structured data; the client renders
  the text.
- Retry with backoff for a failed delivery, and a dead-letter view. A row that fails
  keeps its `last_error` and stays pending.
- Notification preferences and quiet hours.
