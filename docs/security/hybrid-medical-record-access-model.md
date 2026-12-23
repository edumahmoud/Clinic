# ClinicFlow — Longitudinal Medical Record Access Model

**Owner decision (22 Dec 2026):** only the patient and authorized doctors may read the medical file. Supervisors, clinic administrators, platform administrators, reception, and booking employees have no access. No generic capability or break-glass path may bypass this product rule.

## Core model
One longitudinal patient record, composed of a patient medical profile, immutable visit-note chains, and patient/visit-linked attachments. Every entry retains its patient, origin provider/branch, clinical author, and timestamps.

## Access dimensions
Every clinical request validates:
1. Authenticated active user and patient identity.
2. Patient ownership, or an active treating relationship for a doctor.
3. Provider and branch ownership of the source visit.
4. For records originating elsewhere: explicit, active, patient-granted consent scoped to the receiving doctor/provider and purpose.
5. Requested operation and attachment visibility.
6. Current consent status at every request; revocation blocks future reads.
7. Audit event for sensitive reads, searches, uploads, downloads, amendments, and exports.

## Role boundaries
| Actor | Access |
|---|---|
| Patient | Own longitudinal record |
| Treating doctor | Patient record within active care relationship |
| Other doctor | Denied until explicit patient consent is granted |
| Provider supervisor | Denied |
| Clinic administrator | Denied |
| Booking employee / reception | Denied |
| Platform administrator | Denied |

## Attachments
Images and PDFs are stored privately, never on public URLs. Attachments may be patient-level or linked to one visit/medical note. Every list and download re-evaluates authorization and logs access. Download URLs are short-lived and cannot be used to enumerate records.

## Audit and revocation
Log actor, patient, provider, resource, action, purpose, policy result, timestamp, and request/trace ID. Do not log medical payloads. Revocation blocks all new reads and link minting; signed URLs must have a short lifetime.

## Required negative tests
- Patient A cannot access Patient B.
- A doctor without a current treating relationship cannot read the file.
- Another-provider doctor is denied until consent, and denied again after revocation.
- Supervisor, clinic admin, platform admin, reception, and booking employee are denied regardless of capability grants.
- Patient attachments and visit attachments are inaccessible to unauthorized actors.
