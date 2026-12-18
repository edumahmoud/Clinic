# ClinicFlow — Phase 3 schema (marketplace and scheduling)

**Status:** schema delivered, no endpoints and no booking logic
**Date:** 2026-12-18
**Tables follow:** `docs/database/data-dictionary-v2.md` (Marketplace and scheduling), `docs/database/physical-database-design-v2.md` §4.3, `docs/execution/PRE_MIGRATION_SPEC.md` §2 and §3

---

## 1. Text ERD

```
providers ──┬── provider_services            (service catalogue per tenant)
            └── branches ──┐
                           ├── doctor_service_branches  (the bookable offering)
            provider_services ─┘        │
                                        │
doctor_profiles ────────────────────────┘        (offering binds doctor + branch + service)
        │
        ├── doctor_schedules ── doctor_schedule_rules
        │                    └─ schedule_exceptions
        │
        ├── appointment_slots   (materialised time, capacity 1 in release one)
        └── doctor_schedule_guards   (one row per doctor per service date)
```

Every provider-owned table carries `provider_id`, declares `UNIQUE(provider_id, id)` and reaches its provider-owned parents through composite foreign keys. `doctor_profiles` and `doctor_schedule_guards` are doctor-scoped, not tenant-scoped, so they carry no `provider_id`.

## 2. Why each constraint exists

| Constraint | Table | Reason |
|---|---|---|
| `UNIQUE(provider_id, id)` | every provider-owned table | makes the tenant key usable as a composite foreign-key target; a single-column reference to a provider-owned parent is impossible |
| `UNIQUE(provider_id, service_code)` | `provider_services` | a clinic's own service code is its identifier in its catalogue; two clinics may reuse the same code |
| composite FK `(provider_id, branch_id) → branches(provider_id, id)` | `doctor_service_branches`, `appointment_slots` | an offering or a slot can never point at another tenant's branch, even if application code is wrong |
| composite FK `(provider_id, provider_service_id) → provider_services(provider_id, id)` | `doctor_service_branches` | same reason for services |
| composite FK `(provider_id, offering_id) → doctor_service_branches(provider_id, id)` | `doctor_schedules`, `appointment_slots` | schedules and slots belong to an offering of the same tenant |
| `UNIQUE(provider_id, offering_id, schedule_version)` | `doctor_schedules` | published schedule versions are immutable history; the same version cannot exist twice |
| `UNIQUE(provider_id, offering_id, schedule_version, starts_at)` | `appointment_slots` | one slot per offering, version and start instant — the database, not the generator, decides |
| `CHECK capacity = 1` | `appointment_slots` | release one is capacity-one; group sessions change this constraint, not the table shape |
| `CHECK ends_at > starts_at` | `appointment_slots`, `schedule_exceptions` | a slot or exception that ends before it starts is not a time window |
| `CHECK local_end > local_start` | `doctor_schedule_rules` | a weekly rule must describe a forward interval |
| `CHECK break_end > break_start`, break pair both-or-neither | `doctor_schedule_rules` | a half-specified break is a data error |
| `CHECK weekday BETWEEN 0 AND 6` | `doctor_schedule_rules` | ISO weekday range |
| `CHECK status IN (...)` | all state columns | an unknown state cannot be stored, so no consumer has to guess |
| `CHECK collection_policy IN ('online_required','pay_at_clinic','either')` | `doctor_service_branches` | the vocabulary comes from `payment_obligations.collection_policy` in the data dictionary |
| `PRIMARY KEY(doctor_profile_id, service_date)` | `doctor_schedule_guards` | exactly one guard row per doctor per service date: this is the row the booking transaction locks with `SELECT ... FOR UPDATE` |

## 3. How the guard row prevents doctor overlap

MySQL has no exclusion constraint for arbitrary time ranges. The design therefore serializes occupancy:

1. Compute the service date in the branch's timezone, then lock `doctor_schedule_guards(doctor_profile_id, service_date)` with `SELECT ... FOR UPDATE` (creating the row on first use).
2. Inside the same transaction, read the doctor's active occupancy for that window and refuse the booking if it overlaps.
3. Write the appointment, its occupancy block and its reservation, then commit.

Because every writer locks the same guard row first, two concurrent bookings for the same doctor and date queue behind each other instead of racing. The unique primary key is what makes "the same guard row" well defined.

## 4. Decisions recorded here

| # | Decision | Why |
|---|---|---|
| P3-01 | The bookable entity is `doctor_service_branches`, per the data dictionary, not a generic `offerings` table | the dictionary names it explicitly and the physical design's tenant matrix already uses it as the offering |
| P3-02 | "Allowed payment channels" is modelled as `collection_policy` with `online_required / pay_at_clinic / either` | that is the vocabulary the data dictionary already uses for payment obligations; inventing a second vocabulary would split one concept |
| P3-03 | Guard and slot identifier columns use the same `utf8mb4` charset as the tables they reference | the physical design sketch shows `ascii_bin` for these ids, but a foreign key requires matching charsets; consistency with `doctor_profiles.id` wins, and the ids are UUID strings either way |
| P3-04 | Service content uses `name_ar` and `name_en`, both required, plus optional `description_ar` / `description_en` | owner decision (Q-06): two columns, both searchable, not a JSON translation blob |
| P3-05 | An offering may be provider-wide: `doctor_service_branches.branch_id` is nullable, and a branch-specific row pins it | owner decision (Q-07): the provider-wide offering is the superset; branch distribution reuses the same table, so no later schema change is needed |
| P3-06 | A schedule exception applies immediately. There is no admin approval step: the generator honours every exception whose `approval_state` is not `rejected`, `approval_state` defaults to `approved`, and `config('scheduling.schedule_exceptions_require_approval')` stays off | owner decision on Q-08 (18 Dec 2026): exceptions take effect as soon as they are written; the flag survives only as the one place that boundary could move |
| P3-07 | A reservation blocks a slot only while its state is `active_hold`, `active_approval_request` or `confirmed`, enforced by a generated `active_slot_id` unique index | MySQL has no partial indexes; released, expired and completed history must not block the slot |
| P3-08 | A reservation in a waiting state must carry `expires_at`; a terminal state must not | a hold without a deadline is an unbounded capacity claim |

## 5. Not delivered, and why

| Item | Reason |
|---|---|
| `patients`, `appointments`, `appointment_reservations`, `doctor_occupancy_blocks` | delivered in `2026_12_18_000007_create_booking_tables.php` |
| `specialties` / `doctor_specialties` | migration group 01 in the pre-migration spec; the specialty taxonomy source is undecided (Q-01 family) |
| `schedule_generation_runs` | defined in the dictionary, but slot generation is Phase 3 logic, not schema; it lands with the generator |
| Endpoints and booking logic | out of scope for this pass by instruction: schema first |

## 6. Open questions

| # | Question | Current state |
|---|---|---|
| Q-06 | Service content localisation | **answered**: `name_ar` + `name_en`, both required, both searched (P3-04) |
| Q-07 | Provider-wide offering versus branch-bound offering | **answered**: provider-wide is allowed, branch is optional on the offering (P3-05) |
| Q-08 | `schedule_exceptions` approval: who approves an exception, and does an unapproved exception affect availability? | **answered** (18 Dec 2026): no approval step, an exception applies immediately (P3-06). Schema keeps `approval_state` so a workflow can be added later without a migration |
