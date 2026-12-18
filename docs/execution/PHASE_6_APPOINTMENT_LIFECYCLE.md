# Phase 6 — Appointment lifecycle, patient and staff routes

Scope: the rest of the appointment lifecycle over HTTP — the patient's own lists,
the provider's operational list, and the staff transitions — plus the state machine
that decides which transitions are legal.

## The state machine

`App\Booking\AppointmentTransitions` holds the table from
`docs/booking/booking-state-machine-and-concurrency-v1.md`:

| Action | From | To |
| --- | --- | --- |
| `approve` | `pending_approval` | `confirmed` |
| `reject` | `pending_approval` | `rejected` |
| `check-in` | `confirmed` | `checked_in` |
| `start` | `checked_in` | `in_progress` |
| `complete` | `in_progress` | `completed` |
| `no-show` | `confirmed` | `no_show` |

`start` is not in the brief, but it is in the state machine: `completed` is only
reachable from `in_progress`, so a check-in alone could never finish a visit. Any
other pair of states is refused with `409 / transition_not_allowed` rather than
guessed at.

## Capacity semantics per transition

| Action | Reservation | Occupancy block | Slot |
| --- | --- | --- | --- |
| `approve` | `confirmed`, deadline cleared | stays `active` | stays `held` |
| `reject` | `released` | `released` | back to `open` |
| `check-in`, `start` | unchanged | unchanged | unchanged |
| `complete` | `completed` | `completed` | unchanged: its time has passed |
| `no-show` | `completed` | `completed` | unchanged: its time has passed |

Every transition runs in one transaction that takes the same doctor/date guard row a
booking takes, re-reads the appointment under that lock, applies the capacity change
and appends exactly one `appointment_status_history` row with the actor, role,
reason and time. The guard row is what keeps a rejection from racing a new booking
for the slot it is about to free.

## No-show policy

A no-show can only be recorded once the appointment start has passed by
`config('scheduling.no_show_grace_minutes')`, default `0` — the appointment time
itself. The grace period is a policy the owner sets; before the deadline the answer
is `409 / no_show_too_early`.

## Routes

| Method | Route | Guard |
| --- | --- | --- |
| GET | `/api/v1/me/appointments?scope=upcoming|past&per_page` | patient ownership |
| GET | `/api/v1/me/appointments/{appointment}` | patient ownership |
| GET | `/api/v1/providers/{provider}/appointments?status&doctor&from&to&per_page` | `provider.access` |
| POST | `/api/v1/providers/{provider}/appointments/{appointment}/{action}` | `provider.access` |

The patient routes resolve ownership through `patients.user_id`: another patient's
appointment is a 404, because whether it exists is not theirs to learn. The staff
routes sit behind `provider.access`, so a patient asking to check in their own
appointment gets 403, and so does a member of another provider.

`from` and `to` on the staff list are `Y-m-d` dates compared against the UTC
timestamps; per-branch timezone filtering is a follow-up, because the list spans
branches that may sit in different timezones.

## Tests

`tests/Feature/AppointmentLifecycleApiTest.php`:

- a patient lists only their own appointments, and reads their own but not another
  patient's (404);
- the provider list is closed to patients (403) and filters by status;
- staff approve a pending appointment (200, reservation confirmed with no deadline,
  one history row with `provider` as the actor);
- an illegal transition is `409 / transition_not_allowed` and changes nothing;
- reject needs a reason (422) and frees the slot;
- a patient cannot check in their own appointment (403), and neither can a member of
  another provider (403);
- check-in → start → complete walks the machine, and `complete` before `start` is a
  409;
- a no-show is refused before the appointment time and accepted after it.

## Not in this phase

- Payments: this is the last phase before the payment work, which stops for review.
- Waitlist promotion, approval expiry worker beyond the hold sweep.
- Per-branch timezone filtering on the staff list.
