# ClinicFlow — API Contract Catalogue v1

**Base:** /api/v1. **Auth:** short-lived access token + rotating refresh session; MFA for privileged roles. **Tenant:** provider/branch scope resolved server-side. **Format:** JSON, UTC ISO-8601, money in integer minor units + currency. This is a contract catalogue; exact OpenAPI schemas are to be generated and validated during implementation.

## Cross-cutting rules
- Never trust client-supplied actor, role, provider ownership, doctor affiliation or price. Load authoritative relationships server-side.
- Provider-scoped requests require active membership + effective capability + resource ownership.
- Clinical requests additionally require care context, purpose, record visibility and valid consent/legal basis.
- Idempotency-Key mandatory for POST booking, reschedule, payment initiation, in-clinic collection, refund request and commission assessment.
- Cursor pagination; max 100 records, max 25 for clinical records; server-side field allow-list.
- Return 404 rather than disclose existence where object-level policy requires concealment.
- Request/trace ID on every response; no PHI in errors or telemetry.

## Public marketplace
| Method | Route | Purpose / policy |
|---|---|---|
| GET | /marketplace/providers | Public active providers; filter/cursor |
| GET | /marketplace/providers/{provider} | Public profile |
| GET | /marketplace/providers/{provider}/branches | Public branches |
| GET | /marketplace/doctors | Verified discoverable doctors |
| GET | /marketplace/specialties | Taxonomy |
| GET | /marketplace/offerings | Published services/offering |
| GET | /marketplace/offerings/{offering}/availability | Advisory availability; booking revalidates in DB |

## Identity and profile
| Method | Route | Purpose / policy |
|---|---|---|
| POST | /auth/register | Self-managed adult patient registration only in R1 |
| POST | /auth/login | Rate-limited authentication |
| POST | /auth/refresh | Rotating refresh token; reuse detection |
| POST | /auth/logout | Revoke current session |
| GET | /auth/sessions | Own sessions/devices |
| DELETE | /auth/sessions/{session} | Revoke own session |
| POST | /auth/mfa/enroll | Privileged account MFA |
| GET/PATCH | /me | Own profile; explicit patch allow-list |
| POST | /me/verify-phone | OTP challenge |
| POST | /me/verify-phone/confirm | Verify OTP with attempt limits |

## Provider and staff operations
| Method | Route | Purpose / policy |
|---|---|---|
| POST | /providers | Provider application |
| GET/PATCH | /providers/{provider} | Platform reviewer or scoped provider capability |
| POST | /providers/{provider}/branches | Provider branch management |
| POST | /providers/{provider}/memberships/invitations | Supervisor capability |
| POST | /providers/{provider}/memberships/{membership}/suspend | Supervisor; cannot self-escalate |
| PUT | /providers/{provider}/memberships/{membership}/roles | Explicit capability grant; audited |
| POST | /providers/{provider}/doctors/{doctor}/affiliation | Verified affiliation workflow |
| POST | /providers/{provider}/services | Catalogue management |
| POST | /providers/{provider}/offerings | Doctor/service/branch offering |
| PUT | /providers/{provider}/offerings/{offering}/booking-policy | Booking mode, payment channels, duration and buffers |

## Scheduling
| Method | Route | Purpose / policy |
|---|---|---|
| POST | /providers/{provider}/schedules | Create draft version |
| POST | /providers/{provider}/schedules/{schedule}/publish | Validate/publish immutable version |
| POST | /providers/{provider}/schedules/{schedule}/exceptions | Leave/closure/extra hours |
| POST | /providers/{provider}/schedules/{schedule}/generate | Idempotent slot generation |
| GET | /providers/{provider}/agenda | Branch/doctor agenda with cursor |
| POST | /providers/{provider}/slots/{slot}/close | Authorized operational closure; cannot silently cancel existing appointment |

## Booking
| Method | Route | Purpose / policy |
|---|---|---|
| POST | /appointments | Atomic booking; slot lock + idempotency |
| GET | /appointments/{appointment} | Patient or scoped provider access |
| GET | /me/appointments | Own patient appointments |
| GET | /providers/{provider}/appointments | Scoped operational list |
| POST | /appointments/{appointment}/approve | Authorized approver |
| POST | /appointments/{appointment}/reject | Reason required; releases capacity atomically |
| POST | /appointments/{appointment}/cancel | Policy-checked; immutable actor/reason |
| POST | /appointments/{appointment}/reschedule | Atomic old/new resource lock order |
| POST | /appointments/{appointment}/check-in | Branch capability |
| POST | /appointments/{appointment}/start | Treating doctor capability |
| POST | /appointments/{appointment}/complete | Treating doctor capability |
| POST | /appointments/{appointment}/no-show | Authorized branch workflow + grace period |

## Payments and finance
| Method | Route | Purpose / policy |
|---|---|---|
| POST | /appointments/{appointment}/payment-attempts | Initiate with clinic merchant account after reservation |
| GET | /payment-attempts/{attempt} | Own/scoped status |
| POST | /webhooks/payments/{provider} | Signature + replay + merchant/amount/currency verification |
| POST | /appointments/{appointment}/clinic-collections | Authorized collector; one collection channel |
| POST | /clinic-collections/{collection}/corrections | Append compensating fact; never mutate original |
| GET | /providers/{provider}/finance/transactions | Scoped provider finance capability |
| GET | /providers/{provider}/finance/reconciliation | PSP vs clinic records |
| POST | /platform/commission-agreements | Platform finance/admin capability; signed agreement evidence |
| POST | /platform/commission-agreements/{agreement}/versions | Effective-dated immutable version |
| GET | /providers/{provider}/commission-statements | Provider/liable-party scope |
| POST | /platform/commission-assessments/{assessment}/invoice | Approved separate invoice workflow |

## Clinical record and consent
| Method | Route | Purpose / policy |
|---|---|---|
| GET | /me/medical-record | Patient own record |
| POST | /me/consents | Explicit versioned patient authorization |
| GET | /me/consents | Patient consent status |
| POST | /me/consents/{consent}/revoke | Immediate future-access revocation |
| GET | /patients/{patient}/record | Treating doctor only; every request evaluates consent/purpose/scope |
| POST | /encounters | Treating doctor with active clinical capability |
| POST | /encounters/{encounter}/entries | Versioned entry |
| POST | /record-entries/{entry}/sign | Re-auth + clinical signing capability |
| POST | /record-entries/{entry}/amendments | Append correction; no overwrite |
| POST | /record-entries/{entry}/attachments | Quarantine upload workflow |
| POST | /clinical-access/break-glass | Disabled until approved; eligible clinician only |

## Files, audit, support
| Method | Route | Purpose / policy |
|---|---|---|
| POST | /files/upload-intents | Private quarantine upload |
| POST | /files/{file}/complete | Verify checksum, scan state |
| GET | /files/{file}/download | Short-lived authorized download |
| GET | /me/clinical-access-history | Patient view subject to policy |
| GET | /platform/audit-events | Security admin scope; no clinical payload |
| POST | /platform/support-cases | Support workflow |
| POST | /platform/support-cases/{case}/actions | Re-auth + reason + least privilege |

## Standard error envelope
- 400 INVALID_REQUEST
- 401 UNAUTHENTICATED
- 403 FORBIDDEN
- 404 NOT_FOUND_OR_NOT_DISCLOSABLE
- 409 STATE_CONFLICT / IDEMPOTENCY_CONFLICT / CAPACITY_UNAVAILABLE
- 422 BUSINESS_RULE_VIOLATION
- 429 RATE_LIMITED with Retry-After
- 503 DEPENDENCY_UNAVAILABLE (retry only with same idempotency key)

No endpoint is considered implemented until OpenAPI schema, authorization tests, validation tests, idempotency behavior, audit coverage and contract tests exist.
