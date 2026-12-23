# ClinicFlow — Authorization Matrix v1

**Status:** Draft policy matrix for review; not a production permission configuration.  
**Model:** RBAC + ABAC. Role grants broad capability; resource scope and policy context decide each request.

## 1. Actors

- **Platform Admin:** operates marketplace configuration, platform support, provider onboarding and platform-level controls. No default clinical-record access.
- **Provider Supervisor:** manages only assigned provider(s) and authorized branches; operational oversight, staff assignments and reports.
- **Doctor:** manages own professional schedule and clinical work within active verified provider/branch membership and authorized care relationships.
- **Booking Employee:** handles front-desk workflow within assigned provider/branch; no default clinical note access.
- **Patient:** manages own profile, bookings, payments, consent and accessible medical record.
- **Verified Guardian:** acts for a dependent only within verified legal/consent scope and applicable age/clinical policy.
- **Background Service:** narrowly scoped machine identity; no interactive privilege inheritance.

The four operational roles requested for the first app experience are Platform Admin, Provider Supervisor, Doctor, and Booking Employee. Patient/Guardian are first-class actors because booking and medical-record ownership require them.

## 2. Legend

- **Own**: only own user/patient/doctor profile.
- **Assigned**: only provider/branch/resource assigned by an active membership.
- **Care**: only relevant patient and valid care relationship/purpose, consent/legal basis, sensitivity, and operation.
- **Scoped**: provider/branch scope plus explicit capability.
- **No**: denied by default.
- **Break-glass**: exceptional, time-limited, reasoned, alerted, and audited; not a routine permission.

## 3. Operational matrix

| Resource / action | Platform Admin | Provider Supervisor | Doctor | Booking Employee | Patient / Guardian |
|---|---|---|---|---|---|
| Marketplace public directory | Scoped platform config | Read | Read | Read | Read |
| Provider onboarding/status | Yes | Own provider request/status | No | No | No |
| Provider profile / branches | Platform support only | Assigned provider | Read assigned | Read assigned | Read public |
| Provider staff assignments | No routine edit; support workflow audited | Assigned provider | No | No | No |
| Doctor affiliation verification | Platform workflow | Request/see assigned | Own profile/docs | No | No |
| Doctor schedule | Support override only, audited | Assigned provider | Own schedule | Read availability | Read availability |
| Service catalogue / offering | Platform taxonomy only | Assigned provider | Assigned offering | Read assigned | Read public |
| Appointment search/list | Operational metadata only when support case requires | Assigned provider/branch | Own appointments | Assigned branch | Own/dependent |
| Create booking | No routine patient impersonation | Authorized operational action | For own care workflow if enabled | Assigned branch | Own/dependent |
| Approve/reject booking | No routine | Assigned provider/branch | Only if provider policy delegates | Only if explicitly delegated | No |
| Reschedule/cancel | Support override only with reason | Assigned provider/branch | Own appointment policy | Assigned branch policy | Own/dependent policy |
| Record in-clinic payment | No routine | Assigned provider/branch with finance capability | No by default | Assigned branch with collection capability | No |
| Payment reconciliation | Platform finance/support scope, no card secrets | Assigned provider finance scope | No | Limited status visibility | Own payment status |
| Provider financial reports | Platform aggregate/contractual scope | Assigned provider | Own permitted earnings view | No | Own receipts |
| Patient demographic profile | No general browsing; minimum support case | Minimum operational data | Care scope | Minimum booking/contact data | Own/dependent |
| Clinical record read | No | No | Only the doctor with an active treating relationship and valid patient consent where records originate elsewhere | No | Own record |
| Clinical record create/amend/sign | No | No | Treating doctor only, within the doctor's own care relationship | No | No; patient-submitted documents separately labeled |
| Clinical export/share | No | No | Treating doctor only, explicit consent and audit | No | Own record subject to policy |
| Consent/grant management | Platform policy config only | No blanket grant authority | Request/access according to policy | No | Own/dependent within authority |
| Clinical break-glass | No routine platform bypass | Only if clinically credentialed and approved | Eligible clinician only | No | No |
| Security audit logs | Platform security scope, minimized | Own provider operational audit | Own relevant audit subset | No | Access history view if product/legal policy supports |
| User suspension | Platform-level account controls | Provider membership/assignment suspension only | No | No | Own session logout/revoke |
| Roles and capabilities | Platform roles only | Provider scoped assignments | No self-grant | No | No |

## 4. Non-negotiable ABAC predicates

Every provider-scoped request must verify:
1. Authenticated account is active and session is valid.
2. Required capability is present and not expired/revoked.
3. User has active membership/assignment for the target provider and, where applicable, branch.
4. Target resource belongs to that provider/branch using server-loaded ownership, not client-supplied IDs.
5. Actor is permitted for the requested operation and current resource state.
6. Patient identity/dependent authority is valid where patient data is involved.
7. Clinical access additionally verifies care relationship or other documented lawful purpose, consent/legal basis, entry visibility/sensitivity, and clinical operation permission.
8. Break-glass is a separate policy path with strict conditions, short expiry, reason, alert, and review.

## 5. Separation of duties

- Provider membership does not imply clinical access.
- Booking employee does not inherit doctor or medical-record permissions.
- Provider Supervisor does not inherit doctor privileges merely by managing a clinic.
- Only the patient and an authorized treating doctor may read the longitudinal medical file; supervisors, clinic administrators, platform administrators, and booking employees are denied, without an operational or break-glass override.
- Platform Admin cannot read clinical content through generic admin endpoints.
- A user may hold multiple identities/assignments; the active context must be explicit and server-validated.
- No user can grant themselves roles, memberships, clinical scope, or guardian authority.
- Client-side route hiding is UX only; all checks are server-side.

## 6. Required negative authorization tests

1. Provider A supervisor cannot list or mutate Provider B records by changing IDs.
2. Branch A employee cannot access Branch B operational records unless assigned.
3. Booking employee cannot read diagnosis, prescription, clinical notes, or medical attachments.
4. Doctor with membership but no active care relationship cannot read a patient's clinical record.
5. Provider-private entry from Provider A is denied to Doctor B absent valid explicit basis.
6. Revoked/expired membership, assignment, grant, or guardian authority is denied immediately for new requests.
7. Platform Admin cannot use generic admin APIs to bypass clinical authorization.
8. Patient A cannot access Patient B or an unrelated dependent.
9. A doctor cannot approve a booking outside the configured delegation policy.
10. A collection employee cannot record payment for a different provider/branch.
11. A background job cannot widen scope based on payload fields; it loads authoritative ownership and uses least-privilege identity.
12. Unauthorized export and bulk enumeration are denied, rate-limited, and audited.

## 7. Open policy decisions

- Whether Provider Supervisor can approve/reject appointments by default or only with an explicit per-provider capability.
- Whether doctors can collect in-clinic payment in the first release.
- Whether a patient can directly download all clinical documents or must request selected categories.
- Guardian rules by age, legal authority, and sensitive-care categories under Egyptian law.
- Whether provider clinical director roles are required at launch, separate from supervisor.
- Exact platform support “break-glass” prohibition/exception policy; recommended default is no platform-admin clinical break-glass.

No matrix entry substitutes for Egyptian legal/clinical review or a formal threat model.