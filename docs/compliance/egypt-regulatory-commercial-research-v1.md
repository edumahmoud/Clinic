# ClinicFlow — Egypt Regulatory & Commercial Design Research v1

**Research date:** 18 December 2026  
**Scope:** Egypt-first clinic/doctor marketplace; clinic-direct collection; configurable doctor commission; patient-authorized medical-history sharing.  
**Important:** This is engineering/product research, not a legal, tax, accounting, medical or CBE opinion. Obtain written Egyptian professional advice before production processing or payment launch.

## Executive decisions for product design

1. **Clinic-direct collections:** Adopted product model. Each clinic is the payee/merchant for its own appointment charge; payment is processed by a licensed/acquiring payment provider directly to that clinic's merchant account. ClinicFlow must not receive, pool, store as a wallet, or redistribute clinic proceeds. Support this only where the PSP/acquirer contract explicitly supports the platform/marketplace and each clinic's sub-merchant/merchant onboarding model.
2. **Commission:** Adopt configurable, versioned bilateral commercial agreements. Do not select a universal rate or hard-code a percentage. Store the liable party, calculation basis, trigger, taxes/fees treatment, refund/cancellation treatment, invoice issuer, collection method, currency and effective period in each signed agreement. Snapshot the agreement at booking/charge. Recommended launch default: commission becomes due only on a completed appointment, with cancellations/no-shows handled by explicit agreement rules; collect separately by invoice/approved recurring debit/transfer, never silently net from clinic proceeds. This is a commercial recommendation, not a statutory rule.
3. **Medical-history sharing:** Adopt deny-by-default access to pre-existing history. Require prior, explicit, recorded patient authorization for the named doctor (and, where applicable, clinic), stated purpose, categories, duration and scope. Allow revocation; audit every read/export. Booking or affiliation is not permission. Keep a narrowly controlled emergency/break-glass pathway only where Egyptian law and clinical policy authorize it; it must be reason-coded, logged, reviewed and disclosed where legally permitted.
4. **Sensitive-data compliance gate:** Do not process real health records until counsel/DPO confirms the controller/processor roles, applicable PDPC licenses/permits, approved consent method, security controls, retention, rights handling, breach process and cross-border hosting/transfer permissions.
5. **Tax/accounting gate:** Clinic is the intended issuer/merchant for clinic consultation revenue, subject to its actual legal/tax status. Platform commission is a separate B2B service supplied under the platform-clinic/doctor agreement and must have a documented invoice/tax treatment. Do not assume VAT exemption, invoice issuer or tax rate from the fact the service is medical.

## Sources and verified points

### A. Personal data and health records
- Egypt Personal Data Protection Law No. 151/2020 and its Executive Regulations issued by Ministerial Decree No. 816/2025 (published 1 November 2025) are the governing framework identified in the research.
- The official PDPC portal identifies health data (physical, mental, psychological or genetic), children's data, biometric and financial data as sensitive categories.
- The regulations/legal update describe purpose limitation, prior informed consent, retention limits, electronic records of consent and processing, controller/processor licensing or permits, data-subject rights and breach reporting.
- Al Tamimi's Egypt legal update (4 February 2026) summarizes a 72-hour notification to the Center for ordinary breaches and immediate notification for sensitive-data/national-security cases; it also describes informing affected data subjects within three working days of Center notification. Confirm exact triggers, recipient and clock with counsel against the official Arabic regulation.
- The same legal update describes cross-border storage, transfer, sharing or processing as requiring a license/permit and adequacy/safeguard conditions. Therefore a foreign cloud region cannot be selected casually.
- Baker McKenzie (7 October 2026) reports the one-year transition period after publication of the 2025 Regulations expired 31 October 2026. Treat this as a now-current launch blocker, and confirm directly with PDPC/counsel whether any entity-specific transition or enforcement relief applies.

Sources:
- PDPC laws and regulations: https://pdpc.gov.eg/en/laws-regulations
- PDPC overview of sensitive data: https://pdpc.gov.eg/en/laws-regulations
- Al Tamimi, 4 Feb 2026: https://www.tamimi.com/our-knowledge/publications/general/Articles/from-policy-to-practice-egypt-issues-executive-regulations-of-the-personal-data-protection-law/
- Baker McKenzie, 7 Oct 2026: https://www.bakermckenzie.com/id/insights/egypt-personal-data-protection-law-update
- Chambers Egypt Data Protection 2026: https://practiceguides.chambers.com/practice-guides/data-protection-privacy-2026/egypt/

### B. Medical confidentiality and patient rights
- Egypt's Patient Care and Medical Responsibility Law No. 13/2025 includes professional confidentiality duties and exceptions, including disclosure on the patient's request/consent and specified legally recognized circumstances.
- The product's prior-permission default is compatible as a stricter ordinary workflow, but cannot eliminate statutory exceptions or lawful clinical treatment needs.
- Emergency access must not become a general staff bypass. It needs policy/legal approval, minimum necessary scope, break-glass reason, immutable audit, retrospective review and controls against abuse.

Sources:
- Law text / Official Gazette copy surfaced by SIS: https://hrightsstudies.sis.gov.eg/media/29334/قانون-المسي-ولية-الطبية.pdf
- Law No. 13/2025 summary/text: https://www.mksegypt.org/public/index.php/ar/laws/24660

### C. Payment regulation
- CBE's June 2025 rules govern licensing/registration of Payment System Operators and Payment Service Providers under Central Bank and Banking System Law No. 194/2020; the CBE describes payment services broadly, including executing payment transactions and transfers.
- A marketplace must not assume that splitting, pooling, holding, routing or settling funds is unregulated merely because a licensed PSP is integrated.
- Clinic-direct model should use the clinic's own merchant relationship or an expressly approved sub-merchant arrangement where the acquirer/PSP confirms platform marketplace onboarding, settlement destination, refund/dispute responsibility, KYC and technical flow in writing.
- Do not build a ClinicFlow wallet, pooled balance, escrow, split-settlement or platform-operated payment service in release one without specialist CBE regulatory advice and required approvals.

Sources:
- CBE PSO/PSP licensing rules, 19 Jun 2025: https://www.cbe.org.eg/en/news-publications/news/2025/06/19/08/20/psos-and-psps-licensing-rules
- CBE payment systems oversight: https://www.cbe.org.eg/en/payment-systems-and-services/payment-systems-and-services-oversight
- CBE rules PDF: https://www.cbe.org.eg/-/media/project/cbe/listing/circulars/2025/june-2025/regulations-on-licensing-and-registration-for-payment-service-operators-and-payment-service-provider.pdf

### D. Tax invoices and receipts
- ETA describes e-invoicing for transactions between taxpayers and e-receipts for consumer transactions, according to applicable implementation phases.
- The clinic's tax status, transaction classification and mandatory ETA phase determine its invoice/receipt obligations. The platform's commission is a separate service transaction and should be accounted for separately.
- Do not hard-code a tax rate or declare medical consultation fees exempt without tax advice and the clinic's status/activity confirmation.

Sources:
- ETA e-invoicing/e-receipts user guide: https://invoicing.eta.gov.eg/content/
- ETA guidance on e-invoices/e-receipts: https://eta.gov.eg/en/node/1298

## Recommended commission agreement fields (configurable, no default rate)
- agreement_id, provider_id, doctor_id (optional), service_id (optional), version, status, signed_at, effective_from, effective_to
- commission_type: percentage | fixed | hybrid
- rate_bps and/or amount_minor + currency
- calculation_basis: consultation_fee_ex_tax | gross_collected | net_after_gateway_fee | other explicitly defined basis
- liable_party: doctor | clinic | other contractually defined party
- earning_trigger: appointment_completed | other agreed event
- cancellation/no_show/refund/chargeback treatment
- gateway_fee_bearer, tax treatment reference, invoice issuer and invoice reference
- collection_method: separate_invoice | approved_direct_debit | bank_transfer | other reviewed method
- dispute window, minimum amount, statement period, payment due date
- immutable snapshot attached to each charge/commission receivable

**Recommended operational default for launch:** calculate commission on the agreed professional consultation fee excluding separately stated taxes; do not subtract gateway fees unless the signed agreement explicitly says so. Earn on completed appointments. Treat cancellations, no-shows, refunds and chargebacks by explicit reason-specific rules. Invoice/collect the platform fee separately from clinic appointment proceeds. This default is a proposed contract template only; tax/accounting counsel must approve it.

## Required data model changes
- Replace ambiguous provider_settlements/provider_payouts for clinic appointment funds with provider-owned merchant accounts and provider collection reconciliation. Platform settlement/payout tables are not used for clinic proceeds in release one.
- Add commission_agreements and commission_agreement_versions; commission_assessments/receivables and commission_invoices/payments; preserve agreement snapshot and event references.
- Payment attempt/transaction must record clinic/provider merchant account and settlement destination identity, but never card credentials.
- Add patient consent evidence and sharing grant fields: named doctor, clinic/provider, purpose, data categories, granted_at, starts_at, expires_at, revoked_at, consent version, capture channel/evidence hash and policy version.
- Add access decision log and break-glass review workflow.
- Add compliance records for controller/processor role, license/permit references, approved purposes, retention schedule, transfer destinations, DPO and breach case references; do not store legal evidence in generic free-form metadata.

## Go-live blockers
1. Egyptian counsel confirms PDPL/Regulations applicability, controller/processor roles, PDPC license/permit and approved consent mechanisms.
2. DPO appointed/registered as required; processing records, DPIA, retention and data-subject request workflows operational.
3. Hosting/storage/backup/observability/support destinations reviewed for cross-border transfer; permits/adequacy safeguards obtained before health data leaves Egypt.
4. Payment acquirer confirms clinic-direct merchant/sub-merchant marketplace flow in writing for each clinic; KYC, refund, chargeback, settlement and platform commission collection are documented.
5. Egyptian tax advisor confirms clinic receipt/invoice and platform commission invoice/tax treatment.
6. Medical director approves emergency access, current-encounter access, record correction, signing and retention workflows.
7. Security and incident response tests, including breach escalation and audit immutability, pass.

## Limitations
This research does not establish the Clinic entity's legal role, any clinic's tax status, a specific gateway's contract permissions, a definitive VAT rate/exemption, PDPC license eligibility, or legal validity of a particular electronic consent UX. Those require case-specific review and written confirmation.
