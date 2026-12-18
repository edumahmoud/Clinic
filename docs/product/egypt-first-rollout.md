# ClinicFlow — Egypt-First Product and Localization Baseline

**Decision status:** Approved product direction, 2026-12-18.  
**Initial launch market:** Egypt.  
**Long-term direction:** Keep the domain model extensible for additional countries without introducing multi-country operational complexity in the first release.

## 1. Product rollout

The first production market is Egypt. Initial onboarding, discovery, clinic operations, support, and operational policies should be optimized for Egyptian users and providers.

Do not hard-code Egypt into shared domain logic. Country-specific behavior belongs in explicit configuration/reference data so additional markets can be introduced through controlled rollout.

## 2. Locale and regional defaults

- Default user-facing language: Arabic (`ar`).
- Keep translation architecture ready for English (`en`) and additional locales.
- Default market timezone: IANA `Africa/Cairo`.
- Store instants in `DATETIME(6)` normalized to UTC, and retain the relevant IANA branch timezone for local schedules and display.
- Never store local wall-clock appointment times as if they were UTC instants.
- Use ISO 3166-1 alpha-2 country codes; Egypt is `EG`.

## 3. Phone numbers

- Normalize and store phone numbers in E.164 format.
- Egypt's calling code is `+20`; use it as the default country selection for Egyptian onboarding.
- Do not assume every user has an Egyptian number or strip leading digits using ad-hoc string rules.
- Validate numbers using a maintained phone-number metadata library and keep the original display form only if there is a clear product need.
- Phone verification state and verification timestamp are separate from the phone value.

## 4. Currency and money

- Initial market currency: Egyptian pound, ISO 4217 `EGP`.
- Every persisted monetary amount must carry an explicit currency code.
- Use integer minor units or a consistently documented exact-decimal representation; never use binary floating point for money.
- Do not assume all future currencies have two decimal places.
- Store the currency and applicable price/commission policy snapshot with financial transactions so historical values are not changed by later configuration edits.
- Tax, invoicing, withholding, and payment-provider treatment require a separate Egypt-specific finance/legal review before production.

## 5. Address and geography

The initial Egyptian address experience should support:
- Country (default `EG`).
- Governorate.
- City or administrative area.
- District/neighborhood where applicable.
- Free-form detailed address and optional building/floor/landmark fields.
- Map coordinates for discovery and navigation, where consent and product purpose permit.

Do not treat governorate/city labels as globally unique identifiers. Use country-scoped reference tables or stable external identifiers and preserve a user-readable address snapshot where needed.

## 6. Scheduling and public holidays

- Each clinic branch owns an IANA timezone; default new Egyptian branches to `Africa/Cairo`.
- Generate availability using branch-local schedules, then persist actual appointment instants in UTC.
- Model clinic-specific closures and date exceptions explicitly.
- Maintain a configurable holiday calendar by country/region; do not hard-code public holidays into recurring weekly schedules.
- A holiday calendar is an operational aid and must not automatically close a clinic unless the provider's policy says so.

## 7. Identity, clinical and legal readiness

Before launch, obtain qualified Egyptian legal and healthcare-compliance review for:
- Personal data and sensitive health-data processing.
- Patient notices, consent, guardian/dependent handling, and patient rights.
- Medical confidentiality and professional responsibilities.
- Medical record retention, correction, access, and disclosure.
- Doctor/clinic credential verification and required licensing evidence.
- Hosting location, cross-border transfers, subprocessors, and breach response.
- Electronic prescriptions, signatures, and any regulated integrations.
- Tax, invoicing, payment settlement, and refunds.

This document is a product/technical localization baseline, not legal advice or a compliance certification. Do not infer that a technical control alone satisfies a statutory obligation.

## 8. Database implications

The database design should:
- Include country code and currency code where relevant.
- Keep branch timezone explicit.
- Keep phone numbers normalized and country-aware.
- Scope geographic reference data by country.
- Preserve historical currency and pricing snapshots.
- Keep consent and legal-basis records versioned and auditable.
- Avoid single-country assumptions in enums, column lengths, and validation logic.

## 9. Release sequencing

### Egypt launch
- Egyptian Arabic as the default interface language.
- EGP as the initial active currency.
- Egyptian phone onboarding as the default path.
- Egypt governorate/city address reference data.
- Africa/Cairo branch timezone default.
- Egypt-specific operational, clinical, and legal review completed before production.

### Future market enablement
A new country requires an explicit readiness checklist covering locale, currency, phone validation, address/geography, timezone/holidays, provider verification, payment rails, privacy/legal obligations, support operations, and localized content. Country expansion must be configuration- and policy-led, not a fork of the application.
