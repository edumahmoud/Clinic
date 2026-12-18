# ClinicFlow — Security and Privacy Baseline

**Status:** Design requirements; legal and security review required before production.

## 1. Identity and authentication

- Use secure password hashing and verified account-recovery flows.
- Require MFA for privileged platform and provider-management accounts.
- Apply OTP expiry, attempt limits, resend throttling, and abuse monitoring.
- Support session/device visibility, revocation, and refresh-token rotation.
- Never log passwords, OTPs, access tokens, refresh tokens, or secrets.

## 2. Authorization

Use RBAC plus ABAC. Roles describe broad capabilities; contextual policies decide whether a user can act on a particular provider, branch, appointment, patient, or clinical record.

Every API request must enforce:
- Authentication and account status.
- Required capability.
- Provider/tenant membership and scope.
- Resource ownership or an explicitly authorized relationship.
- Patient consent and clinical-care context where applicable.

Do not rely on hidden UI controls or client-supplied role claims. Prevent IDOR and mass-assignment vulnerabilities with explicit resource binding and allow-listed input fields.

## 3. Medical data protection

Medical records are sensitive clinical data.

- Separate clinical permissions from booking/administrative permissions.
- Booking employees do not automatically receive access to full medical records.
- Doctors may access records only within an authorized care relationship and permitted scope.
- Patients can access their own records and authorized dependent records.
- Platform administrators do not receive unrestricted clinical access by virtue of their platform role.
- Emergency break-glass access requires a reason, elevated audit detail, and review.
- Record access, export, amendment, and deletion attempts must be audited.
- Signed clinical documents must not be silently overwritten; use correction/amendment workflows.
- Encrypt data in transit and at rest; use private object-storage buckets and short-lived signed URLs.
- Avoid placing clinical details in push notifications, analytics, logs, or tracing attributes.

## 4. Provider isolation

Every provider-owned entity must have an explicit provider/tenant scope or a documented path to one. Enforce scope in repository/query patterns and policies. Add cross-tenant negative tests. Enforce tenant isolation through MySQL composite foreign keys, scoped repository/query policies, server-side authorization, and negative cross-tenant tests.

## 5. API and infrastructure security

Threat-model against OWASP API Security Top 10, including broken object-level authorization, broken authentication, unrestricted resource consumption, and security misconfiguration.

- Validate request shape, size, and content type.
- Apply per-user, per-IP, and sensitive-operation rate limits.
- Configure CORS narrowly; protect browser state-changing flows against CSRF as applicable.
- Verify webhook signatures and replay protections.
- Use least-privilege service credentials and a secrets manager.
- Scan uploaded files for malware and restrict allowed formats and sizes.
- Keep dependencies and runtime images patched.
- Protect administrative actions with re-authentication where appropriate.

## 6. Audit and security events

Maintain append-only audit records for privileged actions and sensitive clinical access. Capture actor, action, target, provider scope, timestamp, outcome, correlation ID, and reason where required. Do not copy the full medical record into the audit payload.

Restrict audit-log access and monitor unusual access patterns, repeated authorization failures, export activity, and emergency access.

## 7. Privacy, retention, and legal review

Before production, obtain qualified Egyptian legal/privacy review covering applicable personal-data protection requirements, medical confidentiality, consent, retention, patient rights, breach response, and cross-border processing/storage. Define retention schedules by data category. Account deletion must not automatically erase records that must legally be retained; document lawful basis and access restrictions.

## 8. Required security tests

- Cross-tenant access attempts for every provider-owned resource.
- Patient-to-patient and unrelated-doctor access denial.
- Booking employee denial for clinical-only endpoints.
- Privilege escalation and stale-session tests.
- Webhook signature, replay, and duplicate-delivery tests.
- File access expiry and unauthorized download tests.
- Audit coverage tests for sensitive reads and writes.
- Rate-limit and resource-consumption tests.

This document is a baseline, not a certification or a substitute for a formal threat model, penetration test, or legal opinion.
