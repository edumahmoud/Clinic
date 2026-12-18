# ClinicFlow — Threat Model, Security Controls & Go-Live Gate v1

## 1. Assets and trust boundaries
Assets: patient identity/contact, sensitive health records, consent evidence, appointment schedule, clinic financial transactions, commission agreements, credential evidence, private files, authentication secrets, audit evidence.
Trust boundaries: public internet/CDN; web/mobile clients; Laravel API; MySQL 8.4/InnoDB; Redis; queue workers; PSP; SMS/email/push providers; object storage/scanner; admin/support staff; cloud provider/subprocessors.
Threat actors: unauthenticated attacker, malicious patient, compromised clinic employee, compromised doctor, malicious/overprivileged admin, stolen device/session, compromised dependency/worker, malicious uploaded file, PSP webhook replay/spoofing, insider/data exfiltration.

## 2. STRIDE / abuse-case register

| Threat | Example | Mandatory mitigation / test |
|---|---|---|
| BOLA/IDOR | Change appointment/patient/file UUID | Server-side ownership + composite tenant FK + negative tests for every resource |
| Privilege escalation | Client sends role=admin/provider_id | Server-derived actor/context; capability matrix; deny mass assignment |
| Cross-tenant leakage | Branch A references provider B offering | Composite FK matrix + direct SQL adversarial tests |
| Medical history disclosure | Doctor guesses patient ID | Named-recipient consent + care context + purpose/category scope + audit; deny by default |
| Insider misuse | Booking employee exports notes | No clinical capability; data-minimized DTOs; export controls and alerts |
| Consent replay/revocation race | Reuse old consent token after revoke | Versioned evidence; DB re-check; revocation event/cache invalidation; race tests |
| Booking oversell | Parallel booking requests | MySQL slot row lock + doctor/date guard-row serialization + indexed overlap checks; MySQL concurrency tests |
| Payment spoof/replay | Fake or duplicate webhook | Signature, timestamp, merchant, amount, currency, event ID dedupe, idempotent journal |
| Late capture | Payment succeeds after hold expiry | Reconciliation/refund path; never reacquire capacity implicitly |
| File malware/IDOR | Upload executable or guess object key | Quarantine, AV/CDR where supported, content sniffing, size limits, private bucket, authorized download |
| Session theft | Stolen refresh token | Rotation, reuse detection, device/session revocation, MFA privileged accounts |
| API resource exhaustion | Bulk search/export/OTP abuse | Per-user/IP/provider rate limits, quotas, pagination, async export, cost controls |
| SSRF/webhook abuse | User-controlled callback URL | No arbitrary outbound URLs; egress allowlist; webhook destinations are platform-configured |
| Queue poisoning | Malicious serialized payload | Signed/validated event schema, allow-listed payload, least-privilege worker, dedupe |
| Audit tampering | Admin deletes access event | Append-only DB role, restricted retention, immutable archive/WORM where lawful |
| PHI in telemetry | Trace includes diagnosis or token | Attribute allow-list, redaction tests, no request body capture for clinical routes |
| Supply-chain compromise | Vulnerable package/image | Lockfiles, SCA, SBOM, signed builds, patched base images, secret scanning |
| Backup leakage | Snapshot exposed | Encryption, separate account, least privilege, restore drills, residency/legal approval |

## 3. Authentication/session baseline
- Passwords hashed with Argon2id using framework-supported secure parameters; no reversible storage.
- MFA mandatory for platform admins and provider supervisors; step-up auth for role grants, exports, payouts/finance, signing and account recovery.
- Access token short-lived; refresh token opaque, hashed at rest, rotated every use; reuse revokes token family and alerts.
- OTP short TTL, attempt cap, resend cooldown, per-phone/IP/device throttles; never log OTP.
- Session inventory and remote revocation; secure, HttpOnly, SameSite cookies for browser session; CSRF protection on cookie-authenticated state changes.
- Generic auth errors; credential stuffing detection; breached-password screening where lawful.

## 4. Authorization and privacy enforcement
- RBAC + ABAC. Deny precedence: account/provider suspended > membership ended > assignment revoked > branch/resource scope > capability > operation-specific policy.
- Provider membership/doctor affiliation is not clinical authorization.
- Every file, search, export, background job and API read uses the same policy service.
- Booking employee sees only minimum data needed for booking/contact/payment.
- Platform admin has no default clinical access; support impersonation is prohibited for clinical content.
- Clinical consent exact match on patient + named doctor + provider + purpose + category + active period; no broad blanket access.
- Break-glass disabled until signed policy; if enabled, eligible clinician only, reason, minimum scope, short TTL, alert, retrospective review.
- Consent revocation blocks subsequent access; already disclosed/downloaded data cannot be technically recalled—this limitation is disclosed to patient.

## 5. API, network and data controls
- TLS 1.2+ in transit; encryption at rest for DB, object storage and backups; keys in KMS/secrets manager with rotation.
- Narrow CORS, CSP, security headers, CSRF, WAF, request body limits, schema validation, content-type enforcement.
- Rate limits: login/OTP, booking, search, consent, file upload/download, export, admin actions and webhooks; adaptive abuse controls.
- No card PAN/CVV; use hosted PSP checkout/tokenization and clinic merchant accounts.
- No secrets in repository, logs, mobile bundle, CI artifacts or source maps.
- Private storage only; short-lived signed URLs; virus scanning and immutable object checksum/version.
- Encrypt or pseudonymize analytics; no PHI to ad/analytics SDKs.

## 6. Audit and incident response
Append-only security audit for role changes, provider membership, booking overrides, consent create/revoke, clinical read/export/sign/amend, file access, payment reconciliation, commission agreement change, admin support and break-glass. Store actor, target, provider, action, outcome, reason, policy version, timestamp, trace ID. No clinical payload.
Incident severity matrix, on-call owner, containment, evidence preservation, legal/DPO notification assessment, patient communications, root-cause analysis and corrective action must be rehearsed. Regulatory notification deadlines must be verified by Egyptian counsel; do not hard-code an assumed deadline without signed compliance policy.

## 7. Privacy and regulatory release gates
- Egyptian counsel/DPO confirms controller/processor roles, PDPC registration/licence/permit applicability, lawful bases, consent capture, data-subject rights, retention, DPO obligations and breach process.
- Cross-border hosting, backup, logs, monitoring, support access and subprocessors mapped; required permits/adequacy safeguards obtained before any sensitive data transfer.
- PSP/acquirer confirms in writing that each clinic merchant/submerchant and marketplace referral model is supported; KYC, settlement, refunds, chargebacks and platform commission billing agreed.
- Egyptian tax advisor confirms clinic invoice/receipt and platform B2B commission tax treatment; no assumed exemption/rate.
- Medical director approves record categories, signing, amendments, current-encounter access, emergency pathway, retention and clinical responsibility.
- Minors/dependents disabled until guardian authority and age-specific privacy/clinical rules approved.

## 8. Security test gate
- Automated BOLA/BFLA/cross-tenant suite for all endpoints and object storage.
- Consent expiry/revocation race and cache invalidation tests.
- Booking 100+ concurrent workers, cross-slot doctor overlap, expiry/payment/cancel/reschedule races.
- Webhook signature/replay/amount/currency/merchant mismatch tests.
- File malware/quarantine/IDOR/URL expiry tests.
- Privilege escalation, MFA/session rotation/reuse, CSRF/CORS and rate-limit tests.
- SAST, dependency scan, secret scan, container scan, DAST and independent penetration test.
- Restore drill, audit immutability test and incident tabletop exercise.

**Go-live cannot be declared from design documents.** Require test reports, remediation evidence, counsel/DPO/PSP/tax/clinical sign-offs and production monitoring evidence.
