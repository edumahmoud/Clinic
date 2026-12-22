# Phase 10 — Longitudinal patient medical record

**Owner decision (22 Dec 2026):** the complete medical file is visible only to the patient and authorized doctors. Clinic reception, booking employees, provider supervisors, clinic administrators, and platform administrators must never read clinical content. No staff capability can override this rule.

## Scope
- Patient-level medical profile: blood group, chronic conditions, allergies, current medications, and emergency contact.
- Longitudinal visit history: every visit note and its corrections, with the author doctor and visit context retained.
- Attachments: images and PDF files for tests, imaging, and prescriptions; each attachment belongs either to the patient generally or to one specific visit.
- Entry points: appointment details in the doctor workflow and the patient's own mobile account. The patient app previews a verified doctor by centre public code and licence number before granting access.
- Private storage, expiring signed download URLs, and access audit records. Never expose clinical content in reception list/search/export endpoints.

## Access policy
- Patient: may read their own longitudinal file and manage patient-entered demographic/medical profile data.
- Doctor: may read/write the record only when an active treating relationship exists. A doctor may see records originating from another provider only after explicit, active patient consent scoped to that provider/doctor and purpose. The patient can list and revoke grants at any time; the purpose must match on each cross-provider read.
- All other roles: denied. This includes supervisors, clinic admins, platform admins, reception, and booking employees. No capability grant, role, or generic admin endpoint may bypass the clinical policy.
- Revocation prevents future reads and future signed-link minting. Allowed and denied file reads, consent previews/grants/revocations, uploads, downloads, corrections, and exports are audited with actor, provider, purpose, outcome, and timestamp without copying clinical payloads into logs.
- Patient access is identity-bound; never trust patient IDs supplied by the client without checking the authenticated patient's ownership.

## Data and integrity
- Patient medical profile is separate from the patient demographic row and is keyed by patient UUID.
- Visit notes remain append-only; corrections create new rows and preserve original authorship.
- Attachments accept only validated image/PDF content, are stored on private durable storage, and carry SHA-256 checksums, MIME, size, uploader, patient and optional appointment/record linkage.
- All provider-owned references use composite provider foreign keys. Cross-provider access requires an explicit consent grant and server-side policy evaluation.

## Required tests
- Patient A cannot read or mutate Patient B's file or attachments.
- Treating doctor can read their patient's longitudinal history and linked visit notes.
- Doctor without a treating relationship is denied.
- Doctor from another provider is denied until patient consent is granted; a purpose mismatch and revoked consent deny subsequent reads. The patient can preview only an active, verified doctor affiliated with the entered centre code.
- Supervisor, clinic admin, platform admin, reception, and booking employee are denied even if they hold all operational capabilities.
- Visit history includes corrections in chronological order and never mutates originals.
- Patient-level and visit-level image/PDF attachments can be uploaded, listed, and downloaded only by authorized patient/doctor readers; cross-provider attachment reads require the same active purpose-scoped consent.
- Signed links expire; direct storage paths are never public.
- Search/list endpoints return no medical fields to non-clinical roles.

