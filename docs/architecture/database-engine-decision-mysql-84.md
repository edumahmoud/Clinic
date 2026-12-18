# Database Engine Decision — MySQL 8.4 LTS / InnoDB

**Status:** Approved project decision  
**Effective:** 2026-12-18  
**Scope:** All ClinicFlow application environments, migrations, integration tests, concurrency tests, CI database services and production database topology.

## Decision
ClinicFlow uses **MySQL 8.4 LTS with InnoDB** as its sole transactional database for runtime and integration/concurrency tests. Redis remains cache/queue/rate-limit infrastructure only and is never booking, payment, consent or authorization truth.

## Why
- First-class Laravel support and mature InnoDB transactional behavior.
- Row-level locking, foreign keys, unique/check constraints and generated columns support the required integrity model.
- The project can meet atomic booking and tenant isolation requirements with explicit MySQL-specific protocols.
- The choice is based on the selected Laravel stack, operational simplicity, and the documented MySQL-specific integrity protocols.

## Required MySQL-specific design
1. Engine: InnoDB; strict SQL mode; utf8mb4; UTC database/session convention.
2. Identifiers: UUID in CHAR(36) ASCII/binary collation unless a documented BINARY(16) conversion strategy is selected.
3. Instants: UTC DATETIME(6); preserve IANA timezone separately for schedules.
4. Money: integer minor units (BIGINT) plus ISO currency; never FLOAT/DOUBLE.
5. Tenant isolation: provider_id on provider-owned rows, composite unique keys and composite foreign keys, server-side scoped authorization and cross-tenant negative tests. Tenant isolation is enforced through MySQL composite foreign keys, scoped repository/query policies, server-side authorization, and negative cross-tenant tests.
6. Conditional uniqueness: generated nullable columns plus unique indexes where appropriate; verify NULL behavior.
7. Booking slot capacity: SELECT ... FOR UPDATE on the authoritative slot row, idempotency claim and reservation transition in one short transaction.
8. Doctor overlap across branches/providers: stable doctor/date guard rows; create them safely; lock every affected doctor/date in deterministic order; query indexed active half-open UTC intervals including buffers; insert/update within the same transaction. Cross-midnight bookings lock all touched dates. Every booking, reschedule, cancellation, expiry, block-time and schedule mutation uses this shared protocol.
9. Never use Redis as the sole lock or source of booking correctness. No network/PSP/notification call inside booking transaction.
10. Use MySQL 8.4/InnoDB-supported indexes, constraints, triggers, and explicit transaction protocols; account for implicit DDL commits and metadata locks.
11. Journal balancing and immutability must be enforced through a narrowly privileged transactional posting path, DB privileges/triggers as appropriate, and negative tests; MySQL has no deferred constraint trigger.
12. Migrations must account for implicit DDL commits and metadata locks; use expand/backfill/validate/contract and forward-fix planning.

## Required verification before implementation is considered sound
- Fresh MySQL 8.4 schema install and upgrade rehearsal.
- At least 100 concurrent attempts for one capacity-one slot; exactly one active winner.
- Cross-provider/branch/doctor FK mismatch rejection.
- Doctor overlap race tests across different clinics and across midnight.
- Booking vs expiry/approval/cancel/reschedule/payment race tests.
- Test with the same MySQL version/engine in local, CI and staging; SQLite is not acceptable for DB semantics or concurrency tests.
- Measure lock waits, deadlocks, query plans, pool saturation and throughput under realistic hot-slot skew.

## Documentation precedence
This decision and docs/database/physical-database-design-v2.md are authoritative for database engine and physical behavior. Keep the active documentation set aligned with this decision and the MySQL physical design; remove obsolete database-engine drafts that could misdirect implementation.

## GLM execution instruction
Use this decision immediately. Audit every repository file, manifest, Docker/Compose file, CI workflow, package, migration and test for database-engine consistency. Reconcile conflicts, then implement with MySQL 8.4/InnoDB. Do not pause for another product-owner approval.