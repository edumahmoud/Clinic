# ClinicFlow — Data Dictionary v2

**Status:** Logical contract aligned to MySQL 8.4 LTS/InnoDB physical design; not SQL migrations. UUID identifiers stored as CHAR(36) ASCII/binary collation (or documented BINARY(16) strategy); UTC instants as DATETIME(6); money as BIGINT minor units plus ISO currency; closed, version-controlled enums.

## Shared conventions
- Provider-owned rows carry provider_id or are tenant-scoped by a composite FK to a provider-owned parent.
- Branch references use composite provider_id + branch_id constraints.
- Actor IDs are server-derived. Never trust client role/provider/actor claims.
- No float/double for money. Currency metadata defines minor-unit exponent.
- Metadata is allow-listed and never duplicates typed clinical/financial facts.
- RESTRICT deletes for appointments, clinical, financial, consent and audit history.

## Identity and provider

| Entity | Fields / purpose |
|---|---|
| users | id, normalized verified login identifiers, auth reference, account_status, contact verification timestamps, last_authenticated_at |
| user_role_assignments | id, user_id, global role_code, status, starts_at, ends_at, grantor; platform roles only |
| patients | id, nullable user_id only for future approved dependent workflow, display_name, DOB only if needed, minimum justified demographics, contact, locale, status |
| providers | id, provider_type, legal/display names, registration reference where lawful, country, default currency, status, verification |
| branches | id, provider_id, name, address, country, IANA timezone default Africa/Cairo, optional coordinates, status |
| provider_memberships | id, provider_id, user_id, status, starts_at, ends_at, inviter; unique provider/user; no role column |
| provider_role_assignments | id, membership_id, role/capability, optional branch scope, status, effective dates, grantor/revoker; canonical provider authorization source |
| provider_staff_assignments | id, provider, optional branch, user, staff category, assignment status, supervisor, effective dates; operational placement only |
| doctor_profiles | id, unique user_id, professional display name, biography, verification status/time/verifier |
| doctor_credentials | id, doctor, credential type, issuer, jurisdiction, restricted credential reference, issue/expiry, evidence file, verification state |
| doctor_clinic_memberships | id, doctor, provider, optional branch, affiliation and verification state, effective dates; not an authorization grant |
| specialties / doctor_specialties | stable specialty code/localized labels; join stores doctor, specialty, verification and evidence |

## Marketplace and scheduling

| Entity | Fields / purpose |
|---|---|
| provider_services | id, provider, service_code, localized name/description, default duration, status |
| doctor_service_branches | id, provider, branch, doctor, provider_service, booking_mode instant/approval, duration, buffers, price_minor/currency, allowed payment channels, effective dates, status |
| doctor_schedules | id, offering, schedule_version, IANA timezone, effective interval, status, creator; published versions immutable |
| doctor_schedule_rules | id, schedule, weekday, local start/end, effective dates, recurrence/break metadata; end after start |
| schedule_exceptions | id, schedule/offering, leave/closure/holiday/extra_hours/correction, interval, reason, actor, approval state |
| schedule_generation_runs | id, schedule version, generation horizon, idempotency key, status, generated count, failure details and timestamps |
| appointment_slots | id, provider, branch, offering, schedule version, starts/ends, capacity=1 in release one, status, generation run; immutable time snapshot |

## Booking

| Entity | Fields / purpose |
|---|---|
| appointments | id, patient, provider, branch, doctor, offering, optional slot, booking mode/channel snapshot, starts/ends, duration and price snapshots, status, cancellation policy snapshot, actor, rescheduled_from; **no reservation_id** |
| appointment_reservations | id, appointment_id, slot_id, patient, requester, state held/pending_approval/confirmed/released/expired/completed, expires_at only for held/pending approval; history retained |
| doctor_occupancy_blocks | id, doctor, appointment unique, occupied_start_utc, occupied_end_utc, status; indexed active occupancy rows; overlap prevented by locked doctor/date guard rows and transactional overlap check (serialized by MySQL doctor/date guard-row locks and transactional overlap checks) |
| doctor_occupancy_history | id, doctor, appointment, range, outcome, release time/reason/actor; append-only |
| appointment_status_history | id, appointment, from/to status, reason, actor, occurred_at, correlation_id; append-only |
| booking_idempotency_records | id, actor, operation, key_hash, request_fingerprint, result reference/snapshot, expiry; unique actor + operation + key hash |

## Payments and accounting

| Entity | Fields / purpose |
|---|---|
| payment_obligations | id, appointment unique in release one, provider, amount_minor, currency, collection_policy online_required/pay_at_clinic/either, obligation state, price/commission snapshot |
| payment_attempts | id, obligation, gateway, merchant account scope, external order/session/transaction refs, fingerprint, status, initiated/expiry/verified timestamps; no card PAN/CVV/secrets |
| payment_transactions | id, obligation, attempt, capture/refund/reversal/chargeback/fee type, amount/currency, gateway ref, idempotency identity, occurred/verified timestamps; append-only |
| clinic_collections | id, obligation, provider, branch, collector, amount/currency, method, receipt reference, status, collected_at; immutable fact |
| financial_accounts | id, owner type/id (platform/provider/gateway/clearing), account code, currency, status |
| financial_journals | id, source type/id, event type, idempotency key, currency, posting status, occurred/posted times, reversal_of |
| financial_journal_lines | id, journal, account, debit_minor, credit_minor, currency, provider attribution; exactly one side positive; posted journal balances per currency |
| commission_agreements | id, clinic/provider, doctor, optional service scope, liable_party, signed status, signed_at, effective interval, agreement reference |
| commission_agreement_versions | id, agreement, version, commission_type percentage/fixed/hybrid, rate_bps and/or amount_minor/currency, calculation_basis, tax/gateway-fee treatment, earning_trigger, cancellation/no-show/refund/chargeback rules, invoice issuer, collection method, dispute window, payment terms; immutable after activation |
| commission_assessments | id, agreement version snapshot, appointment/charge, trigger event, calculation inputs, amount_minor/currency, status, idempotency key; append-only assessment |
| commission_receivables | id, assessment, liable party, due date, balance/status; platform receivable separate from clinic appointment proceeds |
| commission_invoices / commission_payments | invoice and settlement references for separately billed/collected platform service fees; tax fields reference reviewed tax determination |
| provider_merchant_accounts | id, provider/clinic, PSP, merchant/submerchant reference, KYC state, settlement destination token/reference, enabled status, verification timestamps; no raw bank/card credentials |
| commission_rules (legacy conceptual alias) | replace with signed agreement versions; do not use an unsigned mutable global rate as the source of truth |
| provider_settlements / provider_payouts | **Deferred / not release one.** Clinic appointment proceeds settle directly from PSP to clinic merchant account; ClinicFlow does not create clinic payable balances or payout instructions. Any later platform-held funds product requires separate regulatory, contractual and architecture approval. |

Posted journals/lines are immutable. Refunds, chargebacks and fee corrections are compensating postings. Clinic appointment proceeds are not platform payout liabilities in release one. Commission is separately assessed and collected under signed agreement versions; no universal rate is assumed. See [Egypt Regulatory & Commercial Design Research v1](../compliance/egypt-regulatory-commercial-research-v1.md).

## Clinical record and consent

| Entity | Fields / purpose |
|---|---|
| encounters | id, patient, provider, branch, doctor, optional appointment, status, started/ended; walk-ins allowed |
| medical_record_entries | id, patient, origin provider/branch/encounter, entry type, visibility, sensitivity, status, author; metadata only |
| medical_record_entry_versions | id, entry, version_number, narrative/document content validated against versioned schema, author, signed_at, supersedes_version, amendment_reason; signed versions immutable |
| typed clinical facts | diagnoses, allergies, conditions, medication statements, prescriptions, observations, lab/imaging reports and immunizations; each references patient, encounter, source entry and source version; typed facts authoritative |
| patient_consents / consent_versions | **Canonical consent source:** patient, named doctor, provider, purpose, data-category allow-list, legal-basis reference, policy version, effective/expiry/revocation, actor; versions immutable |
| consent_evidence | immutable proof of the specific consent version: capture channel, timestamp, language, notice version, evidence hash/reference, withdrawal evidence; no reusable blanket consent |
| effective_record_grants | derived projection only, source consent version/scope ID, recipient/provider/purpose/category/period; never an independent authority and discarded/rebuilt from canonical consent |
| provider_record_access_grants | legacy conceptual name only; do not create a second independent grant authority in release one |
| patient_relationships (deferred) | patient, guardian user, relationship, authority scope, verification evidence, effective/expiry/revocation; no implicit unrestricted access |
| clinical_access_audit | actor, patient, provider, named doctor, resource, action, purpose, policy decision, consent/grant reference, break-glass reason, reviewer, request/trace ID, timestamp; no clinical payload in telemetry |

## Files, audit, events and notifications

| Entity | Fields / purpose |
|---|---|
| files | id, owner scope, private object key, MIME/size/checksum, scan state pending/clean/quarantined/rejected, uploader, created_at |
| file_access_audit | actor, file, action, purpose, policy decision, timestamp, request ID |
| audit_events | nullable actor, action, target, provider scope, reason, minimized before/after hashes, request ID, occurred_at |
| outbox_events | aggregate type/id, event type/version, idempotency key, minimized payload, publish state, attempts and timestamps; actor nullable |
| notification_deliveries | outbox event, recipient reference, channel, template version, provider message reference, status, attempts/retry/delivery timestamps |

## Physical constraints and index requirements
- Composite unique keys/FKs for provider-branch, provider-service, doctor-provider-branch and offering consistency.
- Unique provider membership per provider/user; scoped effective role assignments.
- Partial unique constraints for active blocking reservation per appointment and active slot capacity claim.
- MySQL 8.4/InnoDB doctor/date guard-row protocol: create stable guard rows for every affected doctor/service date, lock in deterministic order, then check indexed active half-open intervals (including buffers) before insert/update. No concurrency prototype is claimed until it is actually run.
- Index appointment lists by provider/branch + starts_at + status; patient + starts_at; doctor + starts_at.
- Index active holds by state + expires_at; outbox by publish state + available_at; reconciliation by state + created_at.
- Gateway external references unique by gateway + merchant account + reference kind/value.
- Checks: nonnegative amounts, end after start, positive capacity, valid expiry semantics, debit/credit exclusivity and valid effective intervals.
- Partition audit/outbox only after measured volume and retention policy.

## Compliance and operational records

| Entity | Fields / purpose |
|---|---|
| processing_compliance_records | controller/processor role, processing purpose/category, PDPC license/permit reference and validity, DPO reference, retention policy, transfer destination/permit, DPIA and review status; access restricted |
| data_subject_requests | subject, request type access/rectify/erase/restrict/object/withdraw, received/due/completed timestamps, verification and action evidence |
| security_incidents | incident reference, discovered_at, category, affected data classes, Center notification status/timestamps, subject notification status/timestamps, remediation and review; never store secrets |

## Deferred scope and gates
Group bookings, minors/dependents, insurance, telemedicine, external lab/imaging, waitlist automation and cross-border/multi-currency settlement are excluded from release one. Before migrations and before real patient data, confirm PDPC licensing/permits, DPO, consent capture approval, retention, data-subject rights, breach workflows, cross-border hosting/transfer permissions, clinic PSP merchant onboarding, commission contracts and tax invoice treatment, guardian policy and clinical terminology. This document does not claim legal compliance or production readiness.


## Physical design precedence and release-one overrides

The [Physical Database Design v2](physical-database-design-v2.md) is the implementation-level precedence for constraints and transaction behavior. In particular, provider_settlements/provider_payouts are deferred; consent evidence is canonical and effective grants are projections only; capacity-blocking states are held/pending_approval/confirmed; online holds are 10 minutes and approval holds 30 minutes; partial payments are excluded; adults only are supported; clinic-direct PSP collections never become platform payout liabilities. If a logical row above conflicts with this precedence section or physical design, the physical design governs and the dictionary must be updated before migrations.
