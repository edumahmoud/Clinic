# ClinicFlow — ERD v2 Decisions and Open Gates

**Branch:** design/erd-dictionary-v2  
**Status:** proposed design decisions; unresolved matters remain explicit launch gates.

## Adopted technical decisions

| Topic | Decision |
|---|---|
| Tenant | Provider is tenant; branches are child scopes |
| Identity | User, patient, doctor profile, provider membership are separate |
| Provider authorization | Active membership + effective scoped role/capability |
| Booking authority | PostgreSQL transactions and constraints; Redis is not lock authority |
| Reservation | One canonical state machine; FK points from reservation to appointment |
| Doctor overlap | Separate active occupancy ranges with database exclusion |
| Scheduling | Versioned recurring rules, exceptions, generation runs and immutable slots |
| Release-one capacity | Individual appointments only; group sessions deferred |
| Payments | Appointment and payment obligation have independent lifecycles |
| Clinical record | Typed facts + versioned narrative/document entries |
| Finance | Immutable double-entry journals; settlements derived from postings |
| Outbox | Transactional aggregate-linked events; actor optional |
| Application architecture | Laravel modular monolith, PostgreSQL, Redis queues/cache, Next.js web, Flutter app for all roles |

## Release-one scope
Egypt-first, EGP, Arabic-first, Africa/Cairo branch timezone; provider/doctor/branch/service marketplace; individual appointments; instant and approval modes; online and pay-at-clinic options; self-managed adult patient accounts only; hybrid clinical record with explicit sharing and audited access.

## Unresolved launch gates — no invented assumptions

### G-01 Merchant of record / collection ownership
Decide whether platform collects as merchant/agent or providers collect directly. This controls gateway accounts, invoices, tax, refund and chargeback responsibility, settlement and legal contracts. Require Egypt-qualified legal/accounting review.

### G-02 Commission and settlement policy
Approve percentage/fixed/mixed calculation, calculation base (gross/net/tax/fees), provider/service overrides, effective dates, refund treatment, payout frequency/minimum and reconciliation. No payout automation until approved.

### G-03 Consent, legal basis and retention
Approve purpose taxonomy, lawful-basis categories, patient access/correction/export, retention/deletion, breach response, residency/cross-border processing and emergency access with Egypt-specific counsel and clinical governance. Consent is not assumed to be the only lawful basis.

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

## Engineering gates before migrations
1. Select PostgreSQL major version and prototype btree_gist exclusion constraints.
2. Concurrent tests: slot oversell, cross-slot doctor overlap, expiry/payment race, reschedule race, idempotency replay and webhook duplicates.
3. Finalize composite FK strategy and migration dependency order.
4. Define API read models and query budgets; test for N+1.
5. OpenTelemetry propagation/redaction tests across HTTP, queues, DB and gateway.
6. Tenant isolation and negative authorization test matrix.
7. Backup/restore/PITR, retention, incident response and SLOs.
8. Threat model and privacy impact assessment before real patient data.

## Approval boundary
ERD v2 and Data Dictionary v2 are a corrected design baseline on a review branch, not approved production migrations. No app code, migrations, production settings or deployments are changed by this documentation work.
