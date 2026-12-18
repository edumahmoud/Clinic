# ClinicFlow — End-to-End Delivery Plan and Acceptance Gates v1

**Purpose:** turn the approved product and architecture into a verifiable production system. This plan closes design defaults without pretending that implementation, legal compliance or load tests have already happened.

## 1. Release-one scope
Included: Egypt-first marketplace; patient registration (self-managed adults); provider/clinic/branch onboarding; doctor verification/affiliation; services and offerings; availability; instant + clinic approval booking; online + pay-at-clinic collection; clinic-direct merchant accounts; agreement-based platform commission; hybrid longitudinal medical record; patient-controlled prior-history sharing; four requested operational interfaces (admin, supervisor, doctor, booking employee); patient experience; Arabic-first and English-ready; audit, notifications and reporting.
Excluded: minors/dependents, group sessions, insurance, telemedicine, installment/partial payments, multi-currency settlement, waitlist auto-promotion, platform wallet/escrow/split payouts, cross-border provider operations and unapproved emergency access.

## 2. Phases and exit gates

| Phase | Deliverables | Exit criteria |
|---|---|---|
| 0. Governance | Product scope, decision log, legal/DPO/clinical/PSP/tax owners | Signed launch-gate register; no unresolved ownerless decisions |
| 1. Physical DB proof | MySQL 8.4/InnoDB prototype, tenant key matrix, DDL, state transitions | P0 tests pass; concurrency evidence attached |
| 2. Identity/provider | Auth, MFA, sessions, provider tenancy, memberships, capabilities, branches, doctor verification | BOLA/tenant negative tests pass |
| 3. Catalogue/scheduling | Services, offerings, versioned schedules, exceptions, slot generation | Idempotent generation; timezone and overlap tests pass |
| 4. Booking | Atomic booking, approval, expiry, cancel, reschedule, histories, outbox | 100+ concurrent same-slot requests: one winner; no doctor overlap |
| 5. Payments/finance | Clinic merchant onboarding, hosted checkout, webhook verify, clinic receipt, reconciliation, commission agreements/invoices, journal | Duplicate/replay/late-capture tests pass; ledger balanced |
| 6. Clinical records | Encounters, typed facts, versioned notes, consent, record sharing, file quarantine/signatures | Clinical authorization negative tests and revocation race pass |
| 7. Clients | Web portals + Flutter roles + patient UX; localization/accessibility | API contract parity, device/responsive/accessibility checks |
| 8. Operations/security | Observability, WAF, secrets, CI/CD, backups, incident runbooks | Independent pentest; no unresolved critical/high findings; restore drill |
| 9. Pilot | Synthetic test first; limited clinics with legal approvals | Signed operational, clinical, finance and privacy acceptance |
| 10. GA | Gradual rollout and support readiness | SLO/error budget stable, load capacity evidenced, rollback rehearsed |

## 3. Team workstreams and dependencies
- Product/PM: requirements, booking/cancellation policies, pricing, role workflows, acceptance criteria.
- Backend: Laravel modules, OpenAPI, database constraints, jobs/outbox, PSP adapters.
- Web: Next.js role portals and public marketplace.
- Mobile: Flutter app, role context, deep links, push and secure storage.
- Data/DB: schema, query catalogue, migration/restore, ledger integrity.
- Security/DPO/legal: PDPL, controller/processor, licensing, consent, cross-border, incident response.
- Clinical governance: record taxonomy, signing/amendment, emergency and retention policies.
- Finance/tax/PSP: merchant contracts, collection, commission invoice, VAT/e-invoice, reconciliation.
- SRE/QA: CI/CD, test automation, load, observability, backup/DR, penetration remediation.

## 4. Definition of Done for every endpoint/module
- OpenAPI contract and schema validation.
- AuthN/AuthZ policy and negative tests (wrong tenant, wrong role, wrong state).
- Input validation, mass-assignment allow-list, rate limits and abuse cases.
- Idempotency for side-effecting operations.
- DB constraints and transaction boundary documented.
- Audit/outbox behavior and PII/PHI redaction.
- Unit, integration, contract and end-to-end tests.
- Query-count/N+1 budget and pagination.
- Metrics, logs, traces, alerts and runbook.
- Accessibility/localization for user-facing surfaces.

## 5. Release acceptance criteria
### Booking
- 100+ concurrent claims for one capacity-one slot yield at most one active reservation.
- Same doctor cannot have overlapping occupied ranges across clinics.
- Hold expiry, approval, payment success, cancellation and reschedule races have deterministic outcomes.
- Duplicate idempotency key same body returns same result; changed body conflicts.
- No external call inside booking transaction.

### Tenant and access
- Cross-provider FK combinations fail in DB.
- Membership revocation blocks API/files/export/background paths.
- Booking employee and platform admin cannot access clinical content.
- Prior history requires valid patient grant; expiry/revocation blocks next request.
- Every clinical read/export/sign/amend is audited.

### Finance
- PSP webhook signature/replay/merchant/amount/currency validation.
- One payment channel per obligation; no duplicate collection.
- Late capture after expiry enters reconciliation.
- Journal balances per currency; posted entries immutable; reversals balance.
- No commission without signed agreement; agreement version snapshot immutable.

### Performance/reliability
- Workload profile agreed; k6/Gatling load report includes p50/p95/p99, throughput, DB locks/pool, queue age and error rate.
- No unbounded query; N+1 budgets enforced.
- Backup restore meets signed RPO/RTO.
- Queue and PSP failure modes recover without duplicate side effects.

### Security/privacy/clinical
- Independent penetration test and SAST/DAST/SCA; no unresolved critical/high findings at launch.
- Legal/DPO confirms applicable PDPC licenses/permits, roles, consent, rights, retention, transfer and breach procedures.
- PSP/acquirer written approval of clinic-direct flow.
- Tax advisor signs invoice/receipt and commission treatment.
- Medical director signs record taxonomy, consent, current encounter, amendments, emergency and retention policies.

## 6. Work tracking policy
Create one issue per deliverable with owner, dependencies, acceptance evidence and release gate. No issue is "done" because documentation exists; link test runs, review approvals, deployment evidence and operational owner. Track design-only vs implemented vs verified separately.
