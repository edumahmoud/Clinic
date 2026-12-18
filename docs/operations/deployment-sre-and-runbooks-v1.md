# ClinicFlow — Deployment, SRE and Operations Blueprint v1

## 1. Environments
- Local: disposable MySQL 8.4/InnoDB/Redis/object storage emulators; synthetic data only.
- CI: ephemeral isolated services; no production secrets/data.
- Staging: production-like topology and masked/synthetic data; PSP sandbox.
- Production: separate cloud account/project, network, secrets, storage, database and observability tenancy. No shared credentials with staging.
- Environments are immutable deployments from signed commit/build artifact; infrastructure as code is required before production.

## 2. Reference topology
- CDN/WAF -> Next.js web and API ingress.
- Stateless Laravel API replicas behind load balancer.
- Separate queue worker pools by priority: booking/payment events, notifications, exports/reporting, file scanning.
- MySQL 8.4 LTS/InnoDB HA primary + replicas + point-in-time recovery using binary log archive; replicas only for stale-tolerant reads.
- Redis HA for cache/queues/rate limiting; loss must not violate booking correctness.
- Private object storage with quarantine and clean prefixes/buckets; malware scanning worker.
- Central secrets manager/KMS; OpenTelemetry collector; metrics/logs/traces; immutable audit archive where approved.

## 3. Deployment workflow
1. Pull request: formatting, static analysis, unit/integration tests, migration lint, SAST, dependency/secret scan, SBOM.
2. Build once; create immutable artifact and provenance; scan container; sign artifact.
3. Deploy to staging; apply expand-only migration; smoke + contract + synthetic booking/payment tests.
4. Canary production release; monitor error budget, DB locks, latency, queue age and payment reconciliation.
5. Roll forward or rollback application artifact. Schema rollback only if migration is explicitly reversible and no new writes make rollback unsafe.
6. Contract migration only after all old application replicas/workers are retired and backfill validated.
No direct manual production SQL; emergency changes require incident ticket, peer approval, backup and audit.

## 4. Secrets and identity
- Separate secret per environment and service; least privilege; rotate PSP/webhook/signing/KMS credentials.
- Never place secrets in repository, client bundle, build logs or support tickets.
- Database app role cannot own schema or bypass immutability triggers. Migration role is separate and time-bound.
- Queue workers have module-specific DB permissions where feasible; no interactive admin role.
- Break-glass cloud access MFA-protected, time-limited, approved and logged.

## 5. Observability
Metrics: request rate/error/latency by route template; booking success/conflict/expiry; slot lock wait/deadlock; doctor overlap invariant violations; PSP webhook verify/replay/late capture; reconciliation backlog; journal posting failures; consent allow/deny/revocation latency; file scan backlog; queue lag; DB pool saturation/replication lag; backup age.
Logs: structured, redacted, request ID, trace ID, actor class, provider pseudonymous ID, outcome and error code. No clinical content, credentials, OTP, payment tokens or raw request body.
Traces: W3C trace context; route/module/DB spans; attribute allow-list; never include patient name, diagnosis, prescription, access token, email/phone or file URL.
Alerts: booking error/oversell invariant, elevated 5xx, payment mismatch, late capture, consent-policy failure, suspicious clinical access/export, dead-letter queue, backup/binary log failure, DB saturation, storage/quota exhaustion.

## 6. SLO and error-budget process
Initial SLOs are provisional until load-tested: 99.9% monthly API availability; public search p95 500 ms; authenticated operational p95 400 ms; booking transaction p95 500 ms under agreed peak; payment webhook durable ack p95 2 sec; notification lag p95 60 sec. Define exclusions and measurement windows. Freeze risky releases when error budget is exhausted. Publish monthly reliability report.

## 7. Capacity and scale
- Load model must specify active providers/branches, searchable offerings, daily bookings, peak booking burst, hot-slot skew, concurrent users, read/write ratio, file volume and webhook burst.
- Test realistic skew: a popular doctor/slot can be much hotter than average. Measure lock queues, not only HTTP throughput.
- Scale API stateless replicas and worker pools independently; protect DB with pool limits and backpressure.
- Use read replicas only for directory and stale-tolerant reporting. Booking/consent/payment decisions read primary.
- Introduce partitioning, sharding or service extraction only after measured bottlenecks and an operational plan.

## 8. Runbooks
### Booking contention / lock spike
1. Check slot-lock wait and DB connection saturation.
2. Confirm no duplicate active reservation/occupancy invariant breach.
3. Apply API admission control and queue non-critical workloads.
4. Do not disable unique constraints and doctor/date guard-row locking protocol or switch booking authority to Redis.
5. Capture trace IDs, DB wait samples and affected slot/provider scope; resolve with forward fix.

### Payment mismatch / late capture
1. Preserve raw verified webhook envelope securely (redacted in logs) and provider reference.
2. Confirm merchant, amount, currency, attempt, reservation and event dedupe.
3. Never confirm expired booking or create duplicate journal.
4. Open reconciliation case; follow approved clinic/PSP refund or manual exception.
5. Reconcile PSP statement and journal; document approver.

### Suspected clinical data exposure
1. Page incident commander, security lead and DPO/legal contact.
2. Contain access/session/credential, preserve immutable audit and forensic evidence.
3. Determine affected patients, data classes, provider/processor and transfer locations.
4. Counsel/DPO determine statutory notifications and deadlines; never guess deadline.
5. Notify affected parties as legally required; remediate, rotate secrets and conduct postmortem.

### Database failover / restore
1. Declare incident and freeze risky writes if consistency uncertain.
2. Verify primary/failover timeline and binary-log/replication position.
3. Restore to isolated environment first for PITR; validate journal balance, bookings, consent and file references.
4. Promote only under documented failover protocol; prevent split-brain.
5. Run post-failover integrity checks and reconcile PSP events after recovery.

### Outbox/queue backlog
1. Identify consumer, queue age, retry and dead-letter counts.
2. Verify downstream health and idempotency; do not delete pending events.
3. Scale correct worker pool or pause poison-message consumer.
4. Replay after root cause with audited operator action; verify dedupe and aggregate version.

## 9. Disaster recovery
- Encrypted PITR and binary-log archive; separate account/region only if residency and cross-border permissions allow.
- RPO/RTO planning targets <=5 min / <=60 min; business owners must sign.
- Quarterly restore test; annual failover exercise; pre-release backup restore for risky migrations.
- Restore checklist includes account/auth, booking invariants, doctor occupancy, payment dedupe, journal balance, consent versions, audit chain and object checksums.
- Backups are subject to same access, residency, encryption and retention policy as primary data.
