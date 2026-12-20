# Notification payload contract

Every notification carries `type` and the fields below. `type` names the event; the
rest of the payload depends on the event family.

## Appointment events

`appointment.booked`, `appointment.approved`, `appointment.rejected`,
`appointment.cancelled`, `appointment.rescheduled`, `appointment.checked_in`,
`appointment.started`, `appointment.completed`, `appointment.no_show`.

| field | meaning |
| --- | --- |
| `appointment_id` | the appointment the event belongs to |
| `booking_reference` | the code the patient shows at the desk |
| `status` | the appointment status after the event: `confirmed`, `checked_in`, `in_progress`, `completed`, `no_show`, `rescheduled`, `rejected`, `cancelled_by_patient`, `cancelled_by_provider`, `cancelled_by_platform` |
| `previous_status` | the status before the event, `null` on a new booking |
| `starts_at` | appointment start, ISO 8601 with the branch offset |
| `ends_at` | appointment end, ISO 8601 with the branch offset |
| `branch_id` | the branch the visit happens in |
| `doctor_profile_id` | the doctor the visit is with |
| `actor_role` | who moved the appointment: `patient`, `provider`, `platform` or `system` |

Who cancelled is read from `status` (`cancelled_by_*`) and `actor_role`. There is no
`cancel_reason_note` field: the reason stays in the appointment history, and the app
shows its own wording.

## Reminder

`appointment.reminder`, sent once per visit per configured offset (a centre defaults
to 24 and 2 hours before). Same shared fields, minus `previous_status` and
`actor_role`, plus:

| field | meaning |
| --- | --- |
| `hours_before` | the offset this reminder belongs to |
| `branch_name` | the branch name, ready to show |
| `doctor_name` | the doctor name, ready to show |

## Needs reschedule

`appointment.needs_reschedule`, when the doctor cannot keep the visit: carries
`appointment_id` and `starts_at`, so the app can offer a new time instead of a bare
cancellation.

## Payment events

`payment.recorded` and `payment.refunded`: `appointment_id`, `obligation_id`,
`amount_minor`, `currency`, `state`.

## Other events

`obligation.voided` and `medical_record.written` carry the id of what changed; the
visit screens do not read them.
