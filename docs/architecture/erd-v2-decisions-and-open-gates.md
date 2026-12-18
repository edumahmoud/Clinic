# ClinicFlow — ERD v2 Decisions and Open Gates

**Branch:** design/erd-dictionary-v2  
**Status:** proposed design decisions; collection ownership, configurable commission policy and patient-controlled record sharing have been decided at product level. Legal, accounting and clinical implementation details remain launch gates.

## Adopted technical decisions

| Topic | Decision |
|---|---|
| Tenant | Provider is tenant; branches are child scopes |
| Identity | User, patient, doctor profile, provider membership are separate |
| Provider authorization | Active membership + effective scoped role/capability |
| Booking authority | MySQL 8.4/InnoDB transactions and constraints; Redis is not lock authority |
| Reservation | One canonical state machine; FK points from reservation to appointment |
| Doctor overlap | Separate active occupancy ranges with database exclusion |
| Scheduling | Versioned recurring rules, exceptions, generation runs and immutable slots |
| Release-one capacity | Individual appointments only; group sessions deferred |
| Payments | Appointment and payment obligation have independent lifecycles |
| Clinical record | Typed facts + versioned narrative/document entries |
| Finance | Immutable double-entry journals; settlements derived from postings |
| Outbox | Transactional aggregate-linked events; actor optional |
| Application architecture | Laravel modular monolith, MySQL 8.4/InnoDB, Redis queues/cache, Next.js web, Flutter app for all roles |

## Release-one scope
Egypt-first, EGP, Arabic-first, Africa/Cairo branch timezone; provider/doctor/branch/service marketplace; individual appointments; instant and approval modes; online and pay-at-clinic options; self-managed adult patient accounts only; hybrid clinical record with explicit sharing and audited access.

## Research-backed decisions and implementation policy

- **Clinic-direct collection is the release-one model:** each clinic is the payee for its own charges using its own PSP merchant account or a PSP-approved sub-merchant arrangement. ClinicFlow does not pool, hold, wallet, split or pay out clinic proceeds. Written PSP/acquirer confirmation is mandatory.
- **Commission is agreement-driven:** platform admin configures a signed, versioned agreement per doctor/clinic/service as applicable. No default rate is imposed. Recommended contract template: percentage/fixed/hybrid; explicit liable party, calculation basis, tax and gateway-fee treatment, earning trigger, cancellation/refund/no-show/chargeback treatment, invoice issuer and separate collection method. Proposed operational default is completed appointment, consultation fee excluding separately stated taxes, gateway fee not deducted unless contract says so, and separate platform invoice/collection. This is a recommended commercial template, not a statutory rule.
- **Medical-history sharing defaults to deny:** prior explicit patient authorization is required for a named doctor and stated purpose/scope/time. Revoke capability and read/export audit are mandatory. Statutory and clinical exceptions, including emergencies, require narrow break-glass controls and legal/medical approval.
- **PDPL compliance is a launch blocker:** Law 151/2020 and Executive Regulations Decree 816/2025 cover sensitive health data, consent, licensing/permits, retention, rights, breach response and cross-border transfers. The reported one-year transition deadline ended 31 October 2026; verify the entity's current PDPC status with counsel before any real patient data is processed.
- **Tax is not hard-coded:** clinic invoice/receipt and platform commission invoice treatment depend on the taxpayer, transaction and ETA phase. No VAT rate or medical exemption is assumed.

## Unresolved launch gates — no invented assumptions

### G-01 Merchant of record / collection ownership — product decision recorded
**Decision:** Each clinic collects its own appointment payments directly. The platform does not collect clinic funds for later distribution.

**Design consequences:** Model provider-owned merchant/gateway configuration where supported; scope every payment attempt and transaction to the collecting provider/clinic and its merchant account; keep online and pay-at-clinic flows distinct; record clinic receipts; make refunds, disputes, invoices and reconciliation attributable to the collecting clinic. Do not model clinic proceeds as platform-held payable balances or run platform-to-clinic payouts for these transactions.

**Still requires Egypt-qualified legal/accounting review:** merchant-of-record identity, tax invoice issuer, gateway contracting/KYC, refund and chargeback responsibility, and whether the chosen gateway supports this provider-direct marketplace arrangement. The product decision does not establish legal status.

### G-02 Commission policy — product decision recorded
**Decision:** Commission remains configurable by the platform according to the agreement with each doctor; no universal fixed rate is assumed.

**Design consequences:** Support versioned, effective-dated agreements and configurable percentage/fixed/hybrid terms, with optional provider/service/doctor scope. Snapshot the applicable agreement and calculation inputs against the relevant booking/charge so later edits do not rewrite history. Expose the agreed amount/obligation clearly to the doctor and clinic.

**Still open before implementation:** calculation base (gross/net/tax/gateway fees), who invoices/collects the commission, treatment of cancellations/refunds/chargebacks, whether commission is charged to doctor or clinic, and reconciliation/collection schedule. Because clinics collect directly, do not assume automatic netting from clinic funds; commission collection needs a separately approved mechanism and contractual/accounting review.

### G-03 Patient record sharing and privacy — product decision recorded
**Decision:** A doctor may access a patient's medical history only after the patient has given prior, explicit permission for that sharing.

**Design consequences:** Use a patient-controlled, purpose- and recipient-scoped access grant/consent with clear scope, start/expiry, revocation and audit trail. Enforce authorization on every read/export (not only in the UI); default to deny; show the patient which doctor/clinic can access what; log sensitive access. A booking or doctor-clinic affiliation alone does not grant access to the patient's prior history.

**Still requires clinical/legal approval:** emergency/break-glass access, treatment-related records created during the current encounter, consent wording and proof, retention, correction/export, lawful-basis mapping, minors/dependents, and Egypt-specific privacy obligations. Prior permission is the product default; do not encode it as the only possible legal basis without counsel.

### G-04 Dependents and minors
Deferred. If enabled later, require verified guardian identity and relationship evidence, scoped authority, effective/expiry dates, revocation, age transition and clinical/legal exceptions. A relationship row never grants access by itself.

### G-05 Clinical governance
Clinical lead approves required typed facts, terminology, medication/prescription fields, allergy severity, units, signatures, amendments, authorship and visibility taxonomy. Developers must not invent clinical semantics.

### G-06 Appointment/payment transition
Default recommended truth table:
- Instant + pay at clinic: confirm appointment; obligation remains unpaid.
- Instant + online required: temporary hold; confirm only after verified payment before expiry.
- Approval + pay at clinic: bounded pending-approval reservation; approval confirms unpaid obligation.
- Approval + online required: approve first, then issue bounded payment window. Payment-first approval is excluded unless refund-on-rejection/expiry is explicitly approved.

### G-07 Capacity targets
Define peak concurrent booking attempts, active providers/branches, daily appointment volume, search QPS, API p95/p99, availability and recovery objectives. “Millions daily” is not a capacity claim until workload is defined and load-tested.

## Research reference
See [Egypt Regulatory & Commercial Design Research v1](../compliance/egypt-regulatory-commercial-research-v1.md) for source links, research date, proposed commission template, legal limitations and go-live blockers.

## Engineering gates before migrations
1. Validate MySQL 8.4/InnoDB guard-row booking concurrency and transactional constraints.
2. Concurrent tests: slot oversell, cross-slot doctor overlap, expiry/payment race, reschedule race, idempotency replay and webhook duplicates.
3. Finalize composite FK strategy and migration dependency order.
4. Define API read models and query budgets; test for N+1.
5. OpenTelemetry propagation/redaction tests across HTTP, queues, DB and gateway.
6. Tenant isolation and negative authorization test matrix.
7. Backup/restore/PITR, retention, incident response and SLOs.
8. Threat model and privacy impact assessment before real patient data.

## Approval boundary
ERD v2 and Data Dictionary v2 are a corrected design baseline on a review branch, not approved production migrations. No app code, migrations, production settings or deployments are changed by this documentation work. This design approval is not a legal compliance certification.
