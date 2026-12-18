# ClinicFlow — Complete System Architecture v1

**Product:** Egypt-first healthcare marketplace. **Architecture:** Laravel modular monolith, MySQL 8.4 LTS / InnoDB, Next.js web, one Flutter app for all roles, Redis queues/cache, private S3-compatible storage.

## 1. Product actors and interfaces
- Public visitor: discover providers/doctors/services/availability.
- Patient: registration, search, booking, payment choice, booking management, consent, longitudinal record.
- Platform Admin: marketplace configuration, provider verification, global taxonomy, support and finance oversight; no default clinical-record access.
- Provider Supervisor: only assigned provider/branches; staff, schedules, offerings, booking operations and permitted reports.
- Doctor: own profile/schedule, assigned care workflow, encounters and clinical records under valid authorization.
- Booking Employee: assigned branch booking/contact/payment-minimum operations; no diagnosis/notes/prescription access.
- Background services: narrow machine identities, never inherit interactive roles.

One Flutter app adapts navigation by active identity and server-resolved capabilities. Web portal uses same API. UI hiding is not security.

## 2. Logical architecture

```mermaid
flowchart TB
  P[Patient / Public] --> EDGE[CDN + WAF + Rate Limits]
  S[Clinic Staff / Doctor] --> EDGE
  A[Platform Admin] --> EDGE
  EDGE --> WEB[Next.js Web]
  EDGE --> MOB[Flutter App APIs]
  WEB --> API[Laravel API Gateway / Modular Monolith]
  MOB --> API
  API --> AUTH[Identity & Policy]
  API --> MOD[Domain Modules]
  MOD --> PG[(MySQL 8.4/InnoDB)]
  MOD --> REDIS[(Redis)]
  MOD --> OUT[Transactional Outbox]
  OUT --> WORK[Queue Workers]
  WORK --> PSP[Clinic PSP Accounts]
  WORK --> MSG[SMS / Email / Push]
  MOD --> OBJ[Private Object Storage + Malware Scan]
  API --> OBS[OTel / Metrics / Logs / Traces]
  WORK --> OBS
```

Start as a modular monolith. No microservices in release one. Extract only when measured throughput, independent scaling or team ownership requires it.

## 3. Backend module boundaries
Each module owns its tables and application services; cross-module writes go through explicit application interfaces/domain events.

| Module | Owns | Must not own |
|---|---|---|
| Identity & Access | users, sessions, MFA, memberships, roles, capabilities | clinical record content |
| Provider Marketplace | provider onboarding, branches, affiliations, credentials, public directory | booking truth |
| Catalogue | specialties, services, offerings, prices, booking policy | payments |
| Scheduling | schedule versions, rules, exceptions, slots, generation | appointment lifecycle |
| Booking | appointments, reservations, occupancy, state history, idempotency | gateway API calls inside transaction |
| Payments | obligations, attempts, verified PSP facts, in-clinic collections | platform-held clinic funds |
| Commission & Finance | agreements, assessments, receivables, invoices, double-entry journal | clinic payment settlement custody |
| Clinical Records | encounters, typed facts, versioned entries, consent, clinical access audit | booking employee workflow |
| Files | quarantine, scan, private object metadata, download authorization | public object exposure |
| Notifications | templates, delivery attempts, preferences | domain state authority |
| Compliance & Audit | security events, processing records, incidents, access audit | clinical payload duplication |
| Analytics | read models and aggregates | transactional decisions |

## 4. Core flows
### Booking
Client -> API auth/policy -> BookingService -> MySQL 8.4/InnoDB transaction: idempotency claim, slot lock, schedule check, expire stale claims, unique reservation, doctor occupancy guard-row serialization and overlap check, appointment/payment obligation/history/outbox -> commit. Worker then contacts PSP or sends notification. No external network call inside transaction. Cache can display availability but booking revalidates in MySQL 8.4/InnoDB.

### Clinic approval
Pending request reserves capacity for bounded 30 minutes. Authorized branch approver approves/rejects. Approval transaction updates appointment/reservation, histories and outbox. If online payment selected, checkout begins after approval with 10-minute hold. Rejection/expiry releases slot atomically.

### Instant booking
Pay-at-clinic: reserve + confirm in one transaction if policy allows, obligation remains unpaid. Online: reserve 10-minute hold, create checkout after commit, confirm only after verified success. Late success after expiry enters reconciliation/refund; never silently rebook.

### Clinical record
Patient authorizes named doctor/provider/purpose/categories/time. Every request checks current consent and clinical capability server-side. Current encounter access is separately scoped. Revocation blocks subsequent access. Signed record corrections create amendments, not overwrites.

### Direct clinic payment
Each clinic has PSP merchant/submerchant account. PSP settles directly to clinic under approved contract. ClinicFlow stores references and verified events only; no wallet/escrow/pooling/split payout. In-person collections are entered by authorized staff with receipt evidence. Commission is separate B2B agreement and receivable.

## 5. Web and mobile client structure
- Shared API contract, generated typed clients where practical.
- Arabic-first RTL; English LTR; locale-aware dates, phone and currency.
- Web areas: public marketplace, patient portal, clinic operations, doctor workspace, platform console.
- Flutter areas: public/patient, doctor, supervisor, booking employee, admin; active context explicitly selected and server-validated.
- Design system: accessible components, responsive layout, WCAG 2.2 AA target; no role-only client assumptions.
- Offline mode limited to non-sensitive cached public content; no offline clinical write/authorization or booking finalization.
- Push/SMS never include diagnoses, prescriptions or sensitive details.

## 6. API standards
- REST /api/v1; OpenAPI is contract source; JSON; ISO timestamps; explicit currency.
- Consistent errors: 400 validation, 401 unauthenticated, 403 forbidden, 404 concealed/not found per policy, 409 state/idempotency conflict, 422 business rule, 429 rate limit, 5xx retry-safe only with idempotency.
- Pagination cursor-based; max page size 100, lower for clinical endpoints.
- Idempotency-Key mandatory for booking, reschedule, payment initiation, clinic collection, refunds and commission assessment.
- Request IDs and W3C trace context; never log tokens, health payloads, OTPs or payment secrets.
- Version breaking changes via /v2 or explicit media/version policy; additive fields preferred.
- Webhooks are authenticated server-to-server endpoints, signature + timestamp + replay guard + event dedupe.

## 7. N+1 and performance controls
- Query catalogue per screen/API with explicit relation graph.
- Laravel eager loading / batched loaders; avoid per-row service queries.
- DTO/read projections for agenda, marketplace search and dashboards.
- Query-count budgets in feature tests; slow-query sampling and EXPLAIN review.
- Cursor pagination; no unbounded relation serialization.
- Redis for public search cache, rate limits and queue coordination only; invalidation versioned. Never cache consent as an unbounded allow decision.
- Analytics/reporting use asynchronous read models, not giant joins on booking transaction path.

## 8. Scale and resilience model
- Stateless web/API replicas behind load balancer; horizontal queue workers.
- MySQL 8.4/InnoDB primary with HA/failover and point-in-time recovery using binary logs; read replicas for stale-tolerant reads only.
- Redis HA for queues/cache/rate limiting, but correctness survives Redis loss.
- Outbox/inbox for at-least-once async processing.
- Circuit breakers/timeouts for PSP/SMS/email; retries only idempotent operations; dead-letter queues and operator replay.
- Autoscale by CPU, request latency, queue age/depth and DB connection pressure, not CPU alone.
- Capacity planning uses measured workload and booking hot-slot contention; do not claim millions/day until benchmark evidence.

## 9. SLOs to establish and validate
Initial targets (provisional, not achieved):
- Public discovery API p95 < 500 ms; authenticated operational API p95 < 400 ms excluding external PSP; booking transaction p95 < 500 ms under target load.
- Booking correctness: zero oversell/overlap in defined concurrency suite.
- API availability target 99.9% monthly after operational maturity.
- Queue notification lag p95 < 60 sec; payment webhook acknowledgement p95 < 2 sec after durable receipt.
- Recovery planning RPO <= 5 min and RTO <= 60 min for booking/payment core.
Each target must be tied to workload, instrumentation and load-test report.

## 10. Delivery sequence
1. Close P0 schema rules and regulatory blockers.
2. Physical MySQL 8.4/InnoDB prototype and tenant key matrix.
3. Identity/provider/catalogue/scheduling foundations.
4. Atomic booking and concurrency proof.
5. Clinic direct payments + commission agreement ledger.
6. Clinical records, consent, file controls and clinical governance.
7. Web and Flutter role experiences.
8. Observability, threat-model remediation, load and disaster recovery.
9. Controlled pilot with synthetic data, then legally approved limited real-data pilot.
10. General availability only after signed go-live checklist.
