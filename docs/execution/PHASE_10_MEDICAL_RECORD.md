# Phase 10 — The clinical note of one visit

Scope, as the owner set it (18 Dec 2026): a diagnosis and notes per doctor per visit.
Not a full medical history, no attachments, no labs or imaging.

## Shape

`medical_records` carries `provider_id`, `appointment_id`, `patient_id`,
`doctor_profile_id`, `diagnosis`, `notes`, `corrects_record_id` and `created_at`. At
least one of `diagnosis` / `notes` must be non-empty, enforced by a CHECK constraint as
well as by validation.

Integrity is in the schema, not only in the controller:

- `(provider_id, appointment_id)` is a composite foreign key to `appointments`, so a
  record can never point at another tenant's visit.
- A BEFORE INSERT trigger refuses a row whose doctor or patient is not the
  appointment's, and refuses a correction that corrects a record of a different
  appointment.
- One original record per appointment, through a generated
  `original_appointment_key` that is NULL on corrections (MySQL has no partial index).
- UPDATE and DELETE are refused by triggers: the table is append-only.

## Immutable, with corrections

A correction is a new row whose `corrects_record_id` points at the record it corrects.
The original text never changes, the whole chain is readable in order, and `current`
in every response is the newest row of the chain. There is no same-day window: the
author can correct at any time, because a clinical note that cannot be corrected later
is worse than one that carries its corrections with it.

## Who may do what

| Action | Rule |
| --- | --- |
| Write the note | the doctor on the appointment (`doctor_profiles.user_id` of the appointment's doctor), and an active member of the provider |
| Correct the note | the same doctor — nobody else, including a supervisor |
| Read as staff | an active member with the `clinical` capability; a supervisor has no default clinical access |
| Read as patient | the patient on the appointment, through `GET /me/appointments/{appointment}/medical-record` |

## Routes

| Method | Route | Who |
| --- | --- | --- |
| POST | `/api/v1/providers/{provider}/appointments/{appointment}/medical-record` | appointment doctor |
| GET | `/api/v1/providers/{provider}/appointments/{appointment}/medical-record` | staff with `clinical` |
| POST | `/api/v1/providers/{provider}/medical-records/{record}/corrections` | author doctor |
| GET | `/api/v1/me/appointments/{appointment}/medical-record` | the patient on the appointment |

## Not built

- Reading a patient's records across visits (a history view). The brief asked for one
  note per visit.
- Attachments, labs, imaging, prescriptions, and any signing workflow.
- Notification that a note was written (the outbox phase follows).
