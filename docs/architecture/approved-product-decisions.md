# ClinicFlow — Approved Product Decisions

**Approved:** 2026-12-18

## 1. Booking modes: both

ClinicFlow supports both instant booking and clinic-approval requests. The selected behavior is configurable for each doctor/service/branch offering.

- Instant: reservation is confirmed when all required business conditions are satisfied.
- Approval: request reserves capacity for a bounded period while awaiting clinic action; approval confirms, rejection/expiry releases.
- "Both" is a platform capability, not a booking row status. Persist the selected mode on each appointment as an immutable snapshot.

All modes use the same atomic capacity authority and idempotent booking service.

## 2. Payment channels: both

Support online payment and payment at the clinic. Each offering configures allowed methods; a patient selects one where both are enabled.

Appointment lifecycle and payment-obligation lifecycle are separate state machines. Online payment requires verified gateway confirmation. In-clinic payment is recorded by authorized branch staff with actor, amount, currency, method, time, and immutable correction/refund history.

A late gateway success after reservation expiry must enter reconciliation/compensation; it must never silently overbook.

## 3. Medical record: hybrid

The patient has one longitudinal medical record across the platform, with visibility-scoped entries and provider-originated private sections.

- Shared entries can be seen by the patient and authorized treating professionals according to policy.
- Provider-private entries are limited to the originating provider's authorized care team and patient access as legally/policy appropriate.
- Restricted clinical entries require additional explicit clinical permissions.
- Booking employees do not receive clinical access by default.
- Provider membership alone is not enough to read a patient's record.
- Access decisions consider patient identity, care relationship, provider scope, purpose, consent/legal basis, sensitivity, and emergency workflow.
- Signed clinical entries are immutable; corrections create versioned amendments.
- Sensitive reads, exports, amendments, and emergency access are audited.

## 4. Egypt-first

Initial rollout country is Egypt (`EG`), default currency `EGP`, locale `ar`, and branch timezone `Africa/Cairo`. The schema remains country/currency/timezone aware for future expansion.

## 5. Architecture and delivery guardrails

- Laravel modular monolith + MySQL 8.4 LTS/InnoDB transactional source of truth.
- One Flutter application for all roles; web application uses the same versioned API.
- Redis for cache/queues/rate limiting, never sole booking authority.
- Transactional outbox for reliable asynchronous side effects.
- No migrations or production code until ERD, data dictionary, state machines, and authorization matrix are reviewed.
