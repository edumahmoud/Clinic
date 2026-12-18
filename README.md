# ClinicFlow

Healthcare marketplace connecting patients with independent doctors, clinics, and medical centers.

**Status:** Complete design package drafted; implementation, executable MySQL prototype, security/load testing, legal approvals and production deployment remain separate phases. This repository currently contains design documentation only; it does not contain application code or production database migrations.

**Initial market:** Egypt (`EG`), with an extensible design for future countries. See [Egypt-First Rollout Baseline](docs/product/egypt-first-rollout.md).

## Product scope

- Marketplace discovery for doctors, clinics, branches, specialties, and services.
- One Flutter application with role- and membership-aware experiences.
- Web portal using Next.js and TypeScript.
- Laravel API backed by MySQL 8.4 LTS (InnoDB).
- Instant and clinic-approval appointment booking.
- Patient medical records, encounters, diagnoses, and prescriptions in the initial product scope.
- Multi-provider operations with strict tenant and membership boundaries.

## Architecture direction

| Area | Decision |
|---|---|
| Backend | Laravel modular monolith |
| Database | MySQL 8.4 LTS (InnoDB) |
| Web | Next.js + TypeScript |
| Mobile | Flutter, one app for all roles |
| Cache and queues | Redis + Laravel Queues / Horizon |
| API | Versioned REST under `/api/v1`, documented with OpenAPI |
| Booking consistency | InnoDB transactions, row locks, generated-column unique constraints, idempotency |
| Authorization | RBAC + ABAC, enforced server-side |
| Events | Transactional Outbox and idempotent consumers |
| Observability | OpenTelemetry, metrics, structured logs, error monitoring |
| File storage | Private S3-compatible object storage |

Start with a modular monolith and explicit module boundaries. Extract services only when measured operational needs justify the additional distributed-systems complexity.

## Documentation

- [Database Blueprint v1](docs/database/database-blueprint-v1.md)
- [Database Engine Decision — MySQL 8.4 LTS/InnoDB](docs/architecture/database-engine-decision-mysql-84.md) — final engine decision and MySQL-specific booking/integrity rules.
- [Architecture Decisions](docs/architecture/architecture-decisions.md)
- [Security and Privacy Baseline](docs/security/security-and-privacy-baseline.md)
- [Egypt-First Rollout Baseline](docs/product/egypt-first-rollout.md)
- [Database Blueprint v2 Review](docs/database/database-blueprint-v2-review.md) — approved booking, payment, hybrid medical record, tenant integrity, performance, and observability corrections.
- [Approved Product Decisions](docs/architecture/approved-product-decisions.md) — instant/approval booking, online/in-clinic payment, and hybrid medical record.
- [Hybrid Medical Record Access Model](docs/security/hybrid-medical-record-access-model.md) — visibility scopes, authorization dimensions, role boundaries, and audit requirements.
- [Logical ERD v2](docs/database/erd-logical-v2.md) — corrected tenant, schedule, booking, occupancy, clinical and finance relationships.
- [Data Dictionary v2](docs/database/data-dictionary-v2.md) — canonical logical entities, fields, constraints and index requirements.
- [ERD v2 Decisions and Open Gates](docs/architecture/erd-v2-decisions-and-open-gates.md) — adopted decisions and unresolved legal/business/clinical launch gates.
- [Egypt Regulatory & Commercial Research v1](docs/compliance/egypt-regulatory-commercial-research-v1.md) — PDPL, medical confidentiality, CBE/PSP, ETA, commission policy and go-live blockers.
- [Logical ERD v1](docs/database/erd-logical-v1.md) — superseded draft; retained for audit history.
- [Data Dictionary v1](docs/database/data-dictionary-v1.md) — superseded draft; retained for audit history.
- [Authorization Matrix v1](docs/security/authorization-matrix-v1.md) — role boundaries and ABAC requirements.
- [Booking State Machine and Concurrency Plan v1](docs/booking/booking-state-machine-and-concurrency-v1.md) — lifecycle transitions, locking protocol, and MySQL/InnoDB test plan.
- [Database Architecture Review v2](docs/reviews/database-architecture-review-v2.md) — severity-ranked integrity, tenant isolation, booking concurrency, finance, consent, performance and pre-migration gates.
- [Independent ERD & Data Dictionary Review v1](docs/reviews/erd-data-dictionary-independent-review-v1.md) — findings, severity, consistency corrections, and migration approval gates.
- [Complete System Architecture v1](docs/architecture/system-architecture-v1.md) — modules, web/mobile clients, core flows, scalability and SLOs.
- [Physical Database Design v2](docs/database/physical-database-design-v1.md) — MySQL/InnoDB integrity, tenant key matrix, booking atomicity, ledger, consent, indexes and migration order.
- [API Contract Catalogue v1](docs/api/api-contract-catalogue-v1.md) — endpoint families, authorization and idempotency requirements.
- [Threat Model and Security Go-Live Gate v1](docs/security/threat-model-and-go-live-gate-v1.md) — STRIDE/abuse cases, security controls and release blockers.
- [Deployment, SRE and Runbooks v1](docs/operations/deployment-sre-and-runbooks-v1.md) — environments, CI/CD, monitoring, recovery and incident procedures.
- [End-to-End Delivery Plan v1](docs/planning/end-to-end-delivery-plan-v1.md) — phased execution, team workstreams and acceptance gates.


## Non-negotiable engineering guardrails

1. A booking must never be confirmed twice for the same capacity.
2. MySQL/InnoDB is the source of truth for appointment availability and booking.
3. Payment, webhook, and booking workflows must be idempotent and race-safe.
4. Tenant scope and authorization must be checked on every server-side operation.
5. Medical records are private clinical data; platform administration does not imply unrestricted clinical access.
6. Sensitive reads and writes must be auditable.
7. Never commit real patient data, secrets, access tokens, OTPs, or production credentials.
8. Do not claim high-scale readiness without workload definition, load tests, and measured SLOs.

## Current phase

**Phase 1 — MySQL 8.4/InnoDB foundation and architecture documentation.**

The schema documented here is a proposed design baseline, not an executable migration or production-ready schema. Before implementation, each module requires reviewed migrations, authorization rules, data-retention decisions, and automated tests.


## Implementation handoff

- [GLM Execution Master Prompt](docs/GLM_EXECUTION_MASTER_PROMPT.md) — the single authoritative execution brief for GLM to implement the system in this repository. Read it before making code changes.
