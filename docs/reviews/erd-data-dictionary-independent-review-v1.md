> **Archived review record — historical baseline.** This document preserves the findings and review history as originally recorded. Its database-engine-specific implementation recommendations predate the accepted MySQL 8.4 LTS/InnoDB decision and are not implementation instructions. For current database behavior, follow [the MySQL engine decision](../architecture/database-engine-decision-mysql-84.md) and [the physical database design](../database/physical-database-design-v2.md). No product decisions, release-one scope, booking states, or hold durations are changed by this archive restoration.

# ClinicFlow — Independent ERD & Data Dictionary Review v1

**Review date:** 2026-12-18  
**Reviewed baseline:** current `main` logical ERD v1, Data Dictionary v1, Booking State Machine v1, Authorization Matrix v1, Hybrid Medical Record Access Model, approved product decisions, Database Blueprint v2, and security baseline.  
**Review type:** static design review only. No migrations, SQL prototype, application code, load test, legal opinion, or penetration test was performed.  
**Decision:** **NOT APPROVED for physical schema/migrations yet.** The logical direction is sound, but several integrity and lifecycle decisions conflict or remain underspecified.

## 1. Executive assessment

The design has a good foundation: provider tenant boundaries, separate appointment/payment lifecycles, PostgreSQL as booking authority, idempotency, versioned clinical entries, RBAC+ABAC, and outbox-based side effects.

However, the current ERD and dictionary are not yet a single internally consistent contract. The most important issues are:
- Reservation-to-appointment linkage is modeled in both directions and the ERD cardinality does not match the field definitions.
- Reservation state vocabulary differs between the booking specification and the v2 blueprint.
- Doctor overlap protection and group capacity are not yet represented by one unambiguous physical model.
- Provider membership, staff assignment, and capability assignment overlap without a canonical authorization source.
- The schedule-generation domain is incomplete: recurring availability, exceptions, closures, holidays, and schedule versioning are absent.
- The marketplace financial model is incomplete for provider commissions, settlement, payouts, gateway fees, refunds, and reconciliation.
- Hybrid-record access is directionally good, but consent, lawful basis, guardian authority, and record provenance need stronger normalized relationships.
- A few entities and relationships are missing from the ERD or dictionary, and some existing relationships are inaccurate.

This is a design review, not a claim that the platform is production-ready or proven to handle millions of daily users.

## 2. Findings by severity

### CRITICAL — Must resolve before physical schema

#### F-01. Circular and contradictory appointment/reservation linkage
**Evidence:** The ERD shows a one-to-one optional relationship between appointments and appointment_reservations. The dictionary puts nullable unique `appointment_id` on reservations and also puts `reservation_id` on appointments. The v2 blueprint puts `appointment_id` on reservations but describes appointment linkage without fully settling the owning FK.

**Risk:** Circular inserts, ambiguous ownership, inconsistent rows, and difficult lifecycle updates. A reservation may point to appointment A while appointment A points to reservation B unless composite constraints and transaction logic prevent it.

**Decision:** Use one canonical FK direction:
- `appointment_reservations.appointment_id NULL UNIQUE REFERENCES appointments(id)`
- Do **not** also store `appointments.reservation_id`.
- The appointment may be created first and reservation linked second in the same transaction, or reservation first with a deferred FK; select one insert sequence and test it.
- If one appointment can ever have multiple reservation generations due to reschedule/rebooking, model reservation history explicitly and do not assume a permanent 1:1 relationship. Recommended: one current capacity reservation per appointment, with old reservation rows retained as released history; therefore the relationship is appointment 1-to-many over lifecycle, with at most one active blocking reservation enforced transactionally.

Update the ERD cardinality to match.

#### F-02. Reservation state vocabulary conflicts
**Evidence:** Booking State Machine v1 uses `active_hold`, `active_approval_request`, `confirmed`, `released`, `expired`, `completed`. Database Blueprint v2 uses `reservation_kind = hold/approval_request/confirmed` plus `status = active/consumed/released/expired`. Data Dictionary uses `reservation_kind` and `reservation_status` without a definitive enum.

**Risk:** Different modules can count capacity differently, expire different states, or double-release capacity.

**Decision:** Adopt one reservation state field with exactly:
- `held` — temporary online-payment or checkout hold; blocking until expiry.
- `pending_approval` — clinic decision pending; blocking until approval deadline.
- `confirmed` — confirmed appointment; blocking for its future occupied interval.
- `released` — terminal, non-blocking.
- `expired` — terminal, non-blocking.
- `completed` — terminal historical state, non-blocking for future availability.

Remove `reservation_kind`; state already communicates the reservation purpose. Record expiry timestamps only for `held` and `pending_approval`. All state transitions go through one domain service. Do not use `consumed` unless a separate exact meaning is established.

#### F-03. Doctor overlap and group-session capacity are not reconciled
**Evidence:** `appointment_slots.capacity` permits values greater than one, while `doctor_time_reservations` is described as a capacity-one doctor exclusion guard. The dictionary includes a status field, while the v2 blueprint notes that partial exclusion predicates over mutable lifecycle status are problematic.

**Risk:** Either legitimate group appointments are blocked as overlaps, or two individual appointments overlap because the exclusion rule is scoped incorrectly.

**Decision:** Separate capacity resources from doctor occupancy:
- Every bookable offering/session has a `capacity_resource` identity.
- A group session has one resource with capacity N and multiple patient reservations.
- An individual doctor appointment claims a doctor occupancy interval with capacity one.
- A group session claims the doctor's time interval once for the session, not once per patient; patient reservations consume session capacity.
- The overlap rule must be global per doctor across providers/branches unless an explicitly approved concurrency policy allows parallel work.
- Prefer a dedicated active-blocking occupancy table whose rows exist only while blocking. Delete/release the blocking row in the same transaction and preserve lifecycle history in a separate history table. Prototype `btree_gist` + GiST exclusion on doctor ID and `tstzrange`; do not carry a mutable status column into the exclusion relation without a proven constraint design.

Group sessions remain out of launch scope until the product decision is made. The schema must not accidentally claim to support them before then.

#### F-04. No complete schedule/availability model
**Evidence:** ERD and dictionary jump from doctor-service-branch offering to appointment slots. No recurring weekly schedules, schedule exceptions, branch closures, holidays, leave, break periods, slot-generation batches, or schedule revision model is defined.

**Risk:** Slots cannot be reliably generated, edited, invalidated, or audited. A doctor leave or branch closure can leave stale slots bookable.

**Decision:** Add a schedule domain:
- `doctor_schedules` (doctor + offering + branch + timezone + effective interval + version/status)
- `doctor_schedule_rules` (weekday, local start/end, effective dates, recurrence rule)
- `schedule_exceptions` (leave, holiday, closure, extra hours, reason, actor, affected interval)
- `schedule_generation_runs` (schedule version, generated interval, status, idempotency)
- `appointment_slots` generated from a specific schedule version with immutable start/end snapshots.
- Define how existing bookings behave when a schedule is changed: never silently move/cancel an existing appointment.

The first release should choose pre-generated slots with a bounded rolling horizon unless a measured use case justifies on-demand materialization.

#### F-05. Tenant and role source-of-truth is ambiguous
**Evidence:** `provider_members`, `provider_staff_assignments`, and `doctor_clinic_memberships` all describe people connected to a provider. The authorization matrix relies on capabilities and active assignments, but the dictionary does not define the canonical permission-assignment model or how membership rows relate.

**Risk:** Stale or conflicting memberships can grant or deny access unpredictably; role revocation may not propagate consistently.

**Decision:** Define these distinct concepts:
- `provider_memberships`: canonical provider-level account membership/lifecycle.
- `provider_role_assignments`: scoped roles/capabilities and effective dates, referencing an active membership.
- `provider_staff_assignments`: employment/operational placement only; not an independent authorization grant.
- `doctor_clinic_memberships`: professional affiliation/credential relationship; not a general staff role.
- Branch scope belongs to the role assignment or a normalized assignment-scope child table.
- Authorization must require active membership **and** active role/capability assignment **and** resource scope.
- Remove duplicate role semantics from provider_members if roles are held in provider_role_assignments.

Platform roles remain separate in `user_role_assignments`.

### HIGH — Must resolve before implementation contract

#### F-06. Marketplace money flows are incomplete
**Evidence:** Payment obligations, attempts, transactions, and clinic collections exist. There is no canonical model for platform commission, provider payable balance, payout batches, payout transactions, gateway fee/tax allocation, or settlement reconciliation.

**Risk:** The marketplace cannot accurately explain who collected money, what fee was charged, what the platform earned, what the provider is owed, or what was paid out. Refunds and chargebacks may corrupt net balances if modeled as status overwrites.

**Decision:** Add a financial ledger as the source of truth:
- `financial_accounts` or typed account references for platform/provider/gateway/clearing accounts.
- `financial_journals` and immutable `financial_journal_lines` using balanced double-entry postings.
- `commission_rules` versioned by provider/service/effective period.
- `provider_settlements` and `provider_payouts` with external references and reconciliation state.
- Explicit gateway fee/tax facts linked to payment transaction and source evidence.
- Refund, reversal, chargeback, payout, and adjustment are compensating journal events; never edit historical postings.
- Payment gateway transaction and internal financial posting must be idempotent and reconcilable.

Do not implement a mutable provider balance as the accounting source of truth. A cached balance/read model is allowed if derived from immutable journal entries.

#### F-07. Patient dependents and guardian authority are incomplete
**Evidence:** `patients.user_id` is nullable and `patient_relationships` is listed, but there is no explicit dependent onboarding/identity lifecycle, proof evidence, age transition, or authority revocation model.

**Risk:** A nullable user ID alone cannot distinguish a dependent from an abandoned/unclaimed patient record. Guardian access could persist after authority expires or the patient becomes independently authorized.

**Decision:** Before launch choose one:
- Launch supports adults/self-managed patients only; dependent records deferred; or
- Add explicit dependent profile state, guardian verification evidence, authority scope, effective dates, review/expiry, revocation, and transition to self-managed account.
Do not allow a generic relationship row to grant full record access. Each action checks authority scope and applicable age/clinical policy. Obtain Egypt-specific legal review before final age rules.

#### F-08. Clinical content is both JSON and typed tables without ownership rules
**Evidence:** Dictionary describes `medical_record_entry_versions.content JSONB` and also typed diagnoses, allergies, prescriptions, observations, lab/imaging tables.

**Risk:** Duplicate truth: a diagnosis may exist in JSON and a typed table with different values; amendments, signatures, access scopes, and provenance become inconsistent.

**Decision:** Define a strict split:
- Typed tables are authoritative for structured clinical facts.
- Versioned entry content stores narrative text and structured document metadata only where needed.
- Every typed clinical fact references its source entry/version and encounter; no duplicate authoritative representation.
- A signed clinical document version is immutable; structured amendments create new versions/events with author, time, reason, and supersession.
- Define terminology/code systems, units, timezone semantics, authoring and verification status per clinical entity.

#### F-09. Consent/legal basis is not integrated into the data dictionary
**Evidence:** Consent records are listed in lookup/configuration entities but have no full field definition, versioning, subject, purpose, evidence, withdrawal, or legal-basis model.

**Risk:** Authorization cannot reliably distinguish consent from statutory/other lawful basis, and revocation semantics are unclear.

**Decision:** Add a dedicated `consent_records` / `consent_versions` model with patient, represented person/guardian, data subject, provider, purpose, scope, policy version, legal-basis category, evidence reference, effective time, withdrawal time, and actor. Consent is not the only possible legal basis; authorization policy must evaluate the applicable legal basis separately. Legal review is mandatory.

#### F-10. Appointment and payment transition combinations are underspecified
**Evidence:** Booking state machine allows `pending_approval`, `awaiting_payment`, and `confirmed`, but does not define every combination for approval + online payment, approval + pay-at-clinic, instant + online, instant + pay-at-clinic.

**Risk:** Payment may be collected before clinic approval without a clear refund policy, or appointment confirmation may happen before required payment/approval.

**Decision:** Define a product truth table before coding:
- Instant + pay-at-clinic: confirm reservation/appointment; obligation remains unpaid.
- Instant + online-required: create hold; confirm only after verified payment before hold expiry.
- Approval + pay-at-clinic: pending approval consumes bounded reservation; after approval, confirm with unpaid obligation.
- Approval + online payment: default recommendation is approval first, then issue a bounded payment window; if payment-first is required, explicitly define automatic refund on rejection/expiry and reconciliation.
Each transition must update appointment, reservation, payment obligation/attempt, history, and outbox atomically where internal state changes are coupled.

#### F-11. Missing operational entities and explicit relationships
Add/decide before schema freeze:
- doctor credential/license verification and evidence expiry (dictionary mentions but does not define full entity fields).
- patient contact verification and preferred contact channels.
- appointment cancellation/refund policy snapshot and cancellation/refund case linkage.
- notification preferences and delivery attempts (outbox event is not a delivery log).
- waitlist (only if in first-release scope).
- appointment check-in and encounter linkage rules.
- file scan/quarantine and download audit.
- support cases for admin support actions, with patient-data minimization.
- provider onboarding/verification lifecycle and branch operating status.

### MEDIUM — Important quality and maintainability improvements

#### F-12. ERD is incomplete and several cardinalities are inaccurate
- Add `patient_relationships`, provider role/capability assignments, schedule entities, financial journal/settlement entities, consent versions, and file/notification relations when approved.
- Show `doctor_time_reservations`, `booking_idempotency_records`, `payment_reconciliation_cases`, and `audit_events`.
- Correct appointment/reservation cardinality to match the selected FK.
- The current `USERS ||--o{ OUTBOX_EVENTS` relationship is misleading: outbox events are caused by aggregate/domain transactions and need not have a user actor. Link outbox to aggregate identity; store actor ID as nullable audit metadata where applicable.
- `payment_obligations` one-to-one with appointment is valid only while installments/additional charges are excluded. State that explicitly or model obligations 1-to-many.
- An encounter may relate to an appointment, but unplanned walk-in encounters must also be supported if clinic operations require them.

#### F-13. Data constraints and indexes are not specific enough
Before migrations, define:
- All composite unique keys required by composite FKs (provider/branch, provider/service, doctor/provider/branch/offering).
- Partial unique indexes for one active membership/assignment and one active reservation per relevant resource where needed.
- Unique gateway external references scoped by gateway + merchant account.
- Query indexes for appointment lists, provider/branch/date, doctor/date, patient timeline, active reservations/expiry, and reconciliation queues.
- Check constraints for amount >= 0, ends_at > starts_at, valid expiry ordering, allowed currency, and valid effective ranges.
- FK delete behavior per entity; never cascade-delete signed clinical or financial history.
- Explicit retention/archive strategy for high-volume audit/outbox/telemetry tables.

#### F-14. Identifier, localization, and money conventions need refinement
- `UUID` is acceptable, but choose UUIDv7 support based on the exact PostgreSQL/Laravel implementation; do not assume DB-native generation without verification.
- Localized names should use either normalized translation rows or a documented JSONB localization shape; do not mix conventions.
- Money in integer minor units is appropriate only when currency exponent is centrally defined. EGP can be stored in piastres; verify gateway rounding/fee rules and tax invoice rules.
- Never use float/double for money.
- Normalize and verify phone numbers; a phone number is not automatically a unique person identity in shared-family contexts.

#### F-15. N+1 and tracing goals are not yet measurable acceptance criteria
The current docs correctly mention eager loading, query budgets, OpenTelemetry, and avoiding sensitive telemetry, but no endpoint inventory, budgets, SLOs, or load model exists.

Add API read-model inventory and measurable budgets for directory search, appointment lists, dashboards, patient timeline, and booking availability. Trace propagation must include HTTP, queue, DB, and gateway boundaries with redaction tests. Do not log patient identifiers or clinical content as span attributes. Use opaque IDs only where approved and restrict telemetry access.

## 3. ERD / dictionary consistency corrections

| Area | Current mismatch | Required correction |
|---|---|---|
| Appointment ↔ reservation | FK appears on both tables; ERD says 1:1 | One FK direction and explicit reschedule cardinality |
| Reservation lifecycle | Two incompatible state vocabularies | One canonical enum/state machine |
| Doctor occupancy | Mutable status vs exclusion model | Dedicated active-blocking relation + separate history |
| Group capacity | Slot capacity >1 but doctor overlap capacity-one | Separate session capacity resource from doctor occupancy |
| Provider roles | Membership/staff/doctor affiliation overlap | Canonical provider membership + role assignment |
| Schedule | Slots have no schedule source/version | Add recurring rules, exceptions, generation and version |
| Medical content | JSONB plus typed tables | Typed facts authoritative; JSON only narrative/document metadata |
| Consent | Mentioned but not defined | Full versioned consent/legal-basis model |
| Outbox | User-to-outbox ERD edge | Aggregate-to-outbox relation; actor optional |
| Finance | Payment capture modeled; marketplace settlement absent | Double-entry journal, commission, settlement and payout |

## 4. Recommended release scope

To keep the first launch deliverable and safer:

### Include in first release
- Marketplace provider/doctor/branch/service directory.
- Doctor verification and provider affiliation.
- Individual appointments only; group sessions deferred.
- Instant and approval modes.
- Online and pay-at-clinic channels.
- Atomic slot reservation and cross-slot doctor overlap protection.
- Basic patient profile and self-managed patient account.
- Booking employee and provider supervisor operational workflows.
- Encounter, clinical notes, diagnoses, prescriptions, allergies and vital observations only after clinical schema review.
- Hybrid record sharing with explicit grants and audit.
- Financial journal, commission and provider settlement baseline if platform collects/splits money.
- Outbox, notifications, audit, observability and provider isolation.

### Defer unless explicitly required
- Group appointments.
- Dependent/minor patient accounts until guardian rules are approved.
- Insurance claims.
- E-prescription integration with external national systems.
- Lab/imaging integrations.
- Telemedicine/video consultation.
- Automated waitlist promotion.
- Cross-border providers/currency settlement.

## 5. Required decisions before ERD v2

1. Individual appointments only at launch? **Recommendation: yes.**
2. Dependent/minor accounts at launch? **Recommendation: defer until Egyptian legal/guardian workflow is approved.**
3. Approval + online payment order? **Recommendation: approval first, then payment window.**
4. Is platform the payment merchant/collector or does each provider collect directly? This changes settlement, tax, refunds, and ledger ownership.
5. Commission model: fixed/percentage/mixed, by provider/service, and effective-date policy.
6. Does a provider have one canonical membership with multiple branch assignments? **Recommendation: yes.**
7. Is provider supervisor allowed to approve bookings by default? **Recommendation: capability must be explicitly assigned, not implicit in title.**
8. Is a doctor allowed to serve overlapping virtual and physical appointments? **Recommendation: no by default; explicit concurrency policy only.**
9. What clinical content categories are mandatory at launch?
10. What retention, consent, patient access, and correction rules are approved by Egyptian counsel/clinical governance?

## 6. Implementation gates

Do not create production migrations until:
- ERD v2 and dictionary v2 resolve all Critical and High findings.
- Booking state truth table and reservation/doctor occupancy model are approved.
- Provider membership/capability model is approved.
- Financial ledger and merchant/settlement responsibility are decided.
- Guardian/dependent scope is decided.
- Clinical typed schema, consent/legal basis, retention and audit model are reviewed.
- PostgreSQL prototype passes oversell, doctor overlap, expiry, approval, payment race, reschedule and webhook replay tests.
- Threat model and negative authorization tests are written.

## 7. Review conclusion

**Current ERD v1 / Data Dictionary v1: REVISE — NOT APPROVED for migrations.**

The architecture direction should be retained. Do not discard the design or start implementation from scratch. Resolve the findings above, publish ERD v2 and Data Dictionary v2, then run a second review. The most urgent blockers are F-01 through F-05; financial, consent, clinical, and transition findings F-06 through F-11 are also required before the schema is frozen.
