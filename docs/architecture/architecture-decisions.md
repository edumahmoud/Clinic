# ClinicFlow — Architecture Decisions

**Status:** Accepted direction; implementation details remain subject to review.  
**Scope:** Initial platform architecture.

## ADR-001 — Marketplace product model

ClinicFlow is a marketplace connecting patients with independent doctors, clinics, and medical centers. A doctor may work across multiple providers and branches. A user may simultaneously be a patient and hold professional memberships elsewhere. Identity is therefore separate from provider membership and role assignment.

## ADR-002 — Laravel backend

Use Laravel with PHP versions supported by the selected Laravel release. Organize the backend by business domain and enforce module boundaries. Avoid putting business rules in controllers.

## ADR-003 — MySQL 8.4 LTS/InnoDB

MySQL 8.4 LTS/InnoDB is the transactional source of truth. Use foreign keys, explicit constraints, appropriate composite indexes and generated-column-based conditional unique indexes, and transactions. Consider partitioning only after measured table growth and query patterns justify it.

## ADR-004 — Unified Flutter application

Build one Flutter application for all user types. The server returns the user's authorized memberships and capabilities; the client adapts navigation and screens accordingly. Client-side hiding is not authorization.

## ADR-005 — Next.js web application

Use Next.js and TypeScript for the web experience. The web client consumes the versioned API and must not bypass server-side authorization.

## ADR-006 — Modular monolith first

Start with a modular monolith. Define module ownership, internal interfaces, and event contracts. Extract independently deployable services only when scale, team ownership, or reliability measurements justify doing so.

## ADR-007 — Atomic appointment booking

MySQL 8.4 LTS/InnoDB controls final availability and booking. Lock the relevant capacity/slot row inside a short transaction, validate availability, create the appointment, and update capacity atomically. Add database constraints as a final integrity barrier. Redis may accelerate reads but is never the booking authority.

For variable-duration appointments, store UTC start/end columns and prevent overlaps using stable doctor/date guard rows locked in deterministic order, followed by indexed active half-open interval checks inside the same InnoDB transaction. MySQL has no native range/exclusion constraint.

## ADR-008 — RBAC plus ABAC

Combine role-based permissions with contextual attributes such as provider, branch, assigned patient, appointment relationship, and clinical care relationship. Enforce policies on the server for every operation.

## ADR-009 — Full medical-record scope

The initial product includes core longitudinal patient data and clinical encounters, diagnoses, prescriptions, and attachments. Clinical access is separately authorized and audited. Platform administration does not grant unrestricted access to clinical content.

## ADR-010 — Redis for ephemeral and asynchronous workloads

Use Redis for cache, queue coordination, rate limiting, and short-lived ephemeral state where appropriate. Do not rely on Redis locks as the sole guarantee of booking correctness.

## ADR-011 — Transactional Outbox

Persist domain changes and corresponding outbox events in the same database transaction. Workers publish/process events after commit. Consumers must be idempotent; retries and dead-letter handling must be observable.

## ADR-012 — OpenTelemetry observability

Instrument API requests, database operations, queue jobs, and external integrations with trace context. Correlate request, appointment, payment, and event identifiers without placing sensitive clinical data or credentials in telemetry.

## ADR-013 — Provider and tenant isolation

Provider-owned resources must carry explicit ownership and scope. Every query and mutation must enforce tenant/provider membership and resource-level authorization. Enforce tenant isolation through composite foreign keys, provider-scoped query/repository policies, server-side authorization, and negative cross-tenant tests.

## Cross-cutting decisions

- REST API version prefix: `/api/v1`; publish OpenAPI contracts.
- Use private S3-compatible storage and short-lived signed access URLs.
- Use MySQL 8.4 LTS/InnoDB spatial POINT columns with an appropriate SPATIAL index for initial geographic discovery; evaluate a dedicated search engine only when justified by measured requirements.
- Use a payment state machine, idempotency keys, verified webhooks, and reconciliation.
- Use immutable financial events and auditable clinical corrections rather than silent mutation.
- Define workload assumptions and SLOs before capacity claims. Validate with load and concurrency tests.
