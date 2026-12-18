# ClinicFlow — Hybrid Medical Record Access Model

**Status:** Approved product direction; detailed policy and legal review required.

## Core model

One longitudinal patient record, composed of typed, versioned entries. Every entry has an origin provider/branch (when applicable), clinical author, sensitivity, and visibility classification.

Visibility classification is a policy input, not an authorization grant.

## Access dimensions

Every clinical read/write decision evaluates:
1. Authenticated user and active account.
2. Patient identity or valid guardian/dependent authority.
3. Provider and branch membership, active status, and assigned clinical role.
4. Active treating relationship or other documented lawful purpose.
5. Patient consent and applicable legal basis.
6. Entry visibility and sensitivity.
7. Operation requested: read, create, amend, sign, export, or share.
8. Emergency break-glass conditions, if invoked.

## Role boundaries

| Actor | Default access |
|---|---|
| Patient | Own longitudinal record, subject to applicable legal restrictions |
| Guardian | Authorized dependent record within verified authority and scope |
| Treating doctor | Relevant shared entries and own provider's permitted private entries |
| Other doctor | No access until an authorized care relationship/purpose exists |
| Clinic booking employee | Booking/contact/payment-minimum data only |
| Clinic administrator | Operational data; no automatic clinical access |
| Platform administrator | Platform operations; no unrestricted clinical access |
| Emergency clinician | Time-limited break-glass access with reason and enhanced audit |

## Provider-private entries

Provider-private means restricted to the originating provider's authorized care team. It does not mean invisible to the patient by default; patient access, withholding, and disclosure rules require clinical/legal policy decisions for the applicable jurisdiction.

## Sharing and revocation

Sharing grants are patient- and provider-scoped, time-bounded where appropriate, versioned, and revocable. Revocation blocks future access but does not erase prior lawful access or audit history. A grant does not override statutory duties or a separate denial policy.

## Audit

Log sensitive read, search, export, amendment, signature, and break-glass operations. Record actor, patient, provider, resource, action, purpose, policy result, timestamp, request/trace ID, and emergency reason. Do not log medical payloads.

## Required negative tests

- Employee in clinic A cannot read clinical entries from clinic A without clinical permission.
- Provider B cannot read provider-private entries from provider A by guessing IDs.
- Doctor with no active care relationship cannot read shared record content unless an explicit permitted sharing basis exists.
- Revoked/expired grant cannot authorize a new request.
- Patient A cannot access patient B or an unrelated dependent.
- Platform administrator cannot bypass clinical authorization through generic admin APIs.
- Break-glass access is time-limited, reasoned, alerted, and auditable.
