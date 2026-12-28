# ERD — الوضع الفعلي لقاعدة البيانات

مُولَّد من `information_schema` على قاعدة `defaultdb` (MySQL 8.4) في 2026-12-28. **78 جدول**. كل ما في هذا الملف مقروء من القاعدة نفسها: الأعمدة والمفاتيح والعلاقات، لا تصميم مقترح ولا رأي.

> المصدر: قراءة فقط (`information_schema`). لا كتابة ولا migration.

الرسم في كل مجال يعرض **العلاقات الداخلية للمجال فقط**؛ العلاقات العابرة للمجالات (مثل `appointments.branch_id → branches`) مذكورة كاملة في قاموس البيانات.

## فهرس المجالات

- **المستأجرون والفروع** — 6 جدول
- **الفريق والصلاحيات** — 10 جدول
- **المرضى والحسابات** — 11 جدول
- **الكتالوج والجداول** — 13 جدول
- **المواعيد والحجز** — 9 جدول
- **السجل الطبي والوصفات** — 10 جدول
- **المدفوعات والتحصيل** — 5 جدول
- **الإشعارات والـoutbox** — 8 جدول
- **البنية التحتية** — 6 جدول

## المستأجرون والفروع

```mermaid
erDiagram
  providers {
    char36 id
    char8 public_code
    varchar80 slug
    varchar20 status
  }
  branches {
    char36 id
    char36 provider_id
  }
  provider_display_tokens {
    char36 id
    char36 provider_id
    char36 branch_id
    char64 token_hash
    char36 created_by_user_id
  }
  provider_logos {
    char36 id
    char36 provider_id
  }
  provider_patterns {
    char36 id
    char36 provider_id
  }
  provider_messaging_credentials {
    char36 id
    char36 provider_id
    char36 updated_by_user_id
  }
  providers ||--o{ branches : "provider_id"
  branches ||--o{ provider_display_tokens : "branch_id"
  providers ||--o{ provider_display_tokens : "provider_id"
  providers ||--o{ provider_logos : "provider_id"
  providers ||--o{ provider_patterns : "provider_id"
  providers ||--o{ provider_messaging_credentials : "provider_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `providers` | 1 | 0 |
| `branches` | 1 | 1 |
| `provider_display_tokens` | 2 | 3 |
| `provider_logos` | 1 | 1 |
| `provider_patterns` | 0 | 1 |
| `provider_messaging_credentials` | 0 | 2 |

## الفريق والصلاحيات

```mermaid
erDiagram
  users {
    char36 id
    varchar254 email
    varchar20 phone
    varchar20 account_status
  }
  doctor_profiles {
    char36 id
    char36 user_id
    int_unsigned reference
    varchar60 slug
    varchar60 license_number
  }
  doctor_affiliations {
    char36 id
    char36 provider_id
    char36 doctor_profile_id
    char36 branch_id
    char36 specialty_id
  }
  doctor_credentials {
    char36 id
    char36 doctor_profile_id
  }
  provider_memberships {
    char36 id
    char36 provider_id
    char36 user_id
    char36 invited_by_user_id
  }
  provider_role_assignments {
    char36 id
    char36 provider_id
    char36 membership_id
    char36 branch_id
    char36 granted_by_user_id
  }
  provider_role_capabilities {
    char36 id
    char36 provider_id
  }
  provider_capability_assignments {
    char36 id
    char36 provider_id
    char36 membership_id
    char36 branch_id
    char36 granted_by_user_id
  }
  platform_role_assignments {
    char36 id
    char36 user_id
    char36 granted_by_user_id
  }
  provider_audit_log {
    char36 id
    char36 provider_id
    char36 actor_user_id
  }
  users ||--o{ doctor_profiles : "user_id"
  doctor_profiles ||--o{ doctor_affiliations : "doctor_profile_id"
  doctor_profiles ||--o{ doctor_credentials : "doctor_profile_id"
  users ||--o{ provider_memberships : "invited_by_user_id"
  users ||--o{ provider_role_assignments : "granted_by_user_id"
  provider_memberships ||--o{ provider_role_assignments : "provider_id,membership_id"
  users ||--o{ provider_capability_assignments : "granted_by_user_id"
  provider_memberships ||--o{ provider_capability_assignments : "provider_id,membership_id"
  users ||--o{ platform_role_assignments : "granted_by_user_id"
  users ||--o{ provider_audit_log : "actor_user_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `users` | 16 | 0 |
| `doctor_profiles` | 6 | 1 |
| `doctor_affiliations` | 3 | 4 |
| `doctor_credentials` | 0 | 1 |
| `provider_memberships` | 9 | 3 |
| `provider_role_assignments` | 9 | 3 |
| `provider_role_capabilities` | 0 | 0 |
| `provider_capability_assignments` | 19 | 3 |
| `platform_role_assignments` | 0 | 2 |
| `provider_audit_log` | 907 | 2 |

## المرضى والحسابات

```mermaid
erDiagram
  patients {
    char36 id
    char36 user_id
    varchar20 phone
  }
  patient_medical_profiles {
    char36 patient_id
    char36 updated_by_user_id
  }
  patient_photos {
    char36 id
    char36 patient_id
  }
  patient_login_codes {
    char36 id
    varchar20 phone
    char36 user_id
  }
  patient_registration_intents {
    char36 id
    varchar20 phone
    char36 provider_id
  }
  provider_patient_links {
    char36 id
    char36 provider_id
    char36 patient_id
  }
  user_avatars {
    char36 id
    char36 user_id
  }
  user_photos {
    char36 id
    char36 user_id
  }
  password_reset_tokens {
    varchar254 email
  }
  sessions {
    varchar255 id
    char36 user_id
    int last_activity
  }
  personal_access_tokens {
    bigint_unsigned id
    varchar191 tokenable_type
    varchar64 token
    datetime6 expires_at
  }
  patients ||--o{ patient_medical_profiles : "patient_id"
  patients ||--o{ patient_photos : "patient_id"
  patients ||--o{ provider_patient_links : "patient_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `patients` | 6 | 1 |
| `patient_medical_profiles` | 0 | 2 |
| `patient_photos` | 0 | 1 |
| `patient_login_codes` | 3 | 1 |
| `patient_registration_intents` | 4 | 0 |
| `provider_patient_links` | 0 | 2 |
| `user_avatars` | 3 | 1 |
| `user_photos` | 0 | 1 |
| `password_reset_tokens` | 0 | 0 |
| `sessions` | 0 | 1 |
| `personal_access_tokens` | 150 | 0 |

## الكتالوج والجداول

```mermaid
erDiagram
  service_categories {
    char36 id
    char36 provider_id
  }
  provider_services {
    char36 id
    char36 provider_id
    char36 category_id
  }
  specialties {
    char36 id
    char36 provider_id
  }
  specialty_photos {
    char36 id
    char36 specialty_id
  }
  service_photos {
    char36 id
    char36 provider_service_id
  }
  price_offers {
    char36 id
    char36 provider_id
  }
  doctor_service_branches {
    char36 id
    char36 provider_id
    char36 branch_id
    char36 doctor_profile_id
    char36 provider_service_id
  }
  doctor_schedules {
    char36 id
    char36 provider_id
    char36 branch_id
    char36 offering_id
    char36 created_by_user_id
  }
  doctor_schedule_rules {
    char36 id
    char36 provider_id
    char36 schedule_id
  }
  doctor_schedule_guards {
    char36 doctor_profile_id
    date service_date
  }
  schedule_exceptions {
    char36 id
    char36 provider_id
    char36 schedule_id
    char36 actor_user_id
  }
  doctor_occupancy_blocks {
    char36 id
    char36 doctor_profile_id
    char36 provider_id
    char36 appointment_id
  }
  appointment_slots {
    char36 id
    char36 provider_id
    char36 branch_id
    char36 offering_id
  }
  service_categories ||--o{ provider_services : "category_id"
  specialties ||--o{ specialty_photos : "specialty_id"
  provider_services ||--o{ service_photos : "provider_service_id"
  provider_services ||--o{ doctor_service_branches : "provider_id,provider_service_id"
  doctor_service_branches ||--o{ doctor_schedules : "provider_id,offering_id"
  doctor_schedules ||--o{ doctor_schedule_rules : "provider_id,schedule_id"
  doctor_schedules ||--o{ schedule_exceptions : "provider_id,schedule_id"
  doctor_service_branches ||--o{ appointment_slots : "provider_id,offering_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `service_categories` | 0 | 1 |
| `provider_services` | 4 | 2 |
| `specialties` | 5 | 1 |
| `specialty_photos` | 2 | 1 |
| `service_photos` | 2 | 1 |
| `price_offers` | 0 | 1 |
| `doctor_service_branches` | 9 | 3 |
| `doctor_schedules` | 17 | 3 |
| `doctor_schedule_rules` | 47 | 1 |
| `doctor_schedule_guards` | 0 | 1 |
| `schedule_exceptions` | 0 | 2 |
| `doctor_occupancy_blocks` | 13 | 2 |
| `appointment_slots` | 8638 | 2 |

## المواعيد والحجز

```mermaid
erDiagram
  appointments {
    char36 id
    char12 booking_reference
    char36 provider_id
    char36 branch_id
    char36 patient_id
    char36 doctor_profile_id
  }
  appointment_reservations {
    char36 id
    char36 provider_id
    char36 appointment_id
    char36 slot_id
    char36 patient_id
    char36 requester_user_id
  }
  appointment_status_history {
    char36 id
    char36 provider_id
    char36 appointment_id
    char36 actor_user_id
  }
  appointment_checkin_codes {
    char36 id
    char36 provider_id
    char36 appointment_id
    char64 code_hash
    char36 issued_by_user_id
    datetime6 expires_at
  }
  appointment_day_notices {
    char36 id
    char36 provider_id
    char36 appointment_id
  }
  appointment_reminders {
    char36 id
    char36 provider_id
    char36 appointment_id
  }
  appointment_reschedule_requests {
    char36 id
    char36 provider_id
    char36 appointment_id
    char36 requested_slot_id
  }
  booking_idempotency_records {
    char36 id
    char36 actor_user_id
    datetime6 expires_at
  }
  submission_tokens {
    char64 key
    timestamp created_at
  }
  appointments ||--o{ appointments : "provider_id,rescheduled_from_id"
  appointments ||--o{ appointment_reservations : "provider_id,appointment_id"
  appointments ||--o{ appointment_status_history : "provider_id,appointment_id"
  appointments ||--o{ appointment_checkin_codes : "provider_id,appointment_id"
  appointments ||--o{ appointment_day_notices : "appointment_id"
  appointments ||--o{ appointment_reminders : "appointment_id"
  appointments ||--o{ appointment_reschedule_requests : "provider_id,appointment_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `appointments` | 20 | 8 |
| `appointment_reservations` | 13 | 4 |
| `appointment_status_history` | 13 | 2 |
| `appointment_checkin_codes` | 0 | 2 |
| `appointment_day_notices` | 0 | 1 |
| `appointment_reminders` | 0 | 2 |
| `appointment_reschedule_requests` | 0 | 3 |
| `booking_idempotency_records` | 20 | 1 |
| `submission_tokens` | 0 | 0 |

## السجل الطبي والوصفات

```mermaid
erDiagram
  medical_records {
    char36 id
    char36 provider_id
    char36 appointment_id
    char36 patient_id
    char36 doctor_profile_id
    char36 corrects_record_id
  }
  medical_record_attachments {
    char36 id
    char36 provider_id
    char36 medical_record_id
    char36 uploaded_by_user_id
    char36 deleted_by_user_id
  }
  medical_record_access_log {
    char36 id
    char36 provider_id
    char36 appointment_id
    char36 actor_user_id
  }
  medical_orders {
    char36 id
    char36 provider_id
  }
  prescriptions {
    char36 id
    char36 provider_id
    char36 appointment_id
    char36 patient_id
    char36 doctor_profile_id
    char36 corrects_prescription_id
  }
  prescription_lines {
    char36 id
    char36 prescription_id
  }
  treatment_plans {
    char36 id
    char36 provider_id
    char36 patient_id
    char36 doctor_profile_id
    char36 branch_id
    char36 opened_by_user_id
  }
  treatment_plan_items {
    char36 id
    char36 provider_id
    char36 plan_id
    char36 provider_service_id
  }
  patient_medical_file_consents {
    char36 id
    char36 patient_id
    char36 provider_id
    char36 doctor_profile_id
    char36 doctor_user_id
    char36 granted_by_user_id
  }
  patient_medical_file_access_log {
    char36 id
    char36 patient_id
    char36 actor_user_id
    char36 provider_id
  }
  medical_records ||--o{ medical_records : "provider_id,corrects_record_id"
  medical_records ||--o{ medical_record_attachments : "provider_id,medical_record_id"
  prescriptions ||--o{ prescriptions : "corrects_prescription_id"
  prescriptions ||--o{ prescription_lines : "prescription_id"
  treatment_plans ||--o{ treatment_plan_items : "provider_id,plan_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `medical_records` | 0 | 4 |
| `medical_record_attachments` | 0 | 3 |
| `medical_record_access_log` | 0 | 2 |
| `medical_orders` | 0 | 0 |
| `prescriptions` | 0 | 5 |
| `prescription_lines` | 0 | 1 |
| `treatment_plans` | 0 | 5 |
| `treatment_plan_items` | 0 | 2 |
| `patient_medical_file_consents` | 0 | 5 |
| `patient_medical_file_access_log` | 7 | 3 |

## المدفوعات والتحصيل

```mermaid
erDiagram
  payment_obligations {
    char36 id
    char36 provider_id
    char36 appointment_id
    char36 plan_item_id
  }
  payment_transactions {
    char36 id
    char36 provider_id
    char36 obligation_id
    char36 actor_user_id
  }
  payment_obligation_status_history {
    char36 id
    char36 provider_id
    char36 obligation_id
    char36 actor_user_id
  }
  online_payment_intents {
    char36 id
    char36 provider_id
    char36 obligation_id
    varchar30 gateway
    varchar64 reference
    char36 created_by_user_id
  }
  online_payment_webhook_events {
    char36 id
    varchar30 gateway
    char36 provider_id
    char36 intent_id
  }
  payment_obligations ||--o{ payment_transactions : "provider_id,obligation_id"
  payment_obligations ||--o{ payment_obligation_status_history : "provider_id,obligation_id"
  payment_obligations ||--o{ online_payment_intents : "provider_id,obligation_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `payment_obligations` | 17 | 2 |
| `payment_transactions` | 6 | 2 |
| `payment_obligation_status_history` | 12 | 2 |
| `online_payment_intents` | 0 | 2 |
| `online_payment_webhook_events` | 0 | 0 |

## الإشعارات والـoutbox

```mermaid
erDiagram
  outbox_events {
    char36 id
    char36 provider_id
    varchar40 aggregate_type
    datetime6 processed_at
    datetime6 failed_at
  }
  notifications {
    char36 id
    char36 user_id
    char36 provider_id
    char36 outbox_event_id
  }
  notification_deliveries {
    char36 id
    char36 outbox_event_id
    char36 user_id
    varchar20 status
  }
  notification_broadcasts {
    char36 id
    char36 provider_id
  }
  notification_campaigns {
    char36 id
    char36 provider_id
  }
  device_tokens {
    char36 id
    char36 user_id
    varchar512 token
  }
  sms_opt_outs {
    char36 id
    varchar32 phone
  }
  user_notification_preferences {
    char36 id
    char36 user_id
  }
  outbox_events ||--o{ notifications : "outbox_event_id"
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `outbox_events` | 18 | 1 |
| `notifications` | 17 | 3 |
| `notification_deliveries` | 19 | 1 |
| `notification_broadcasts` | 0 | 1 |
| `notification_campaigns` | 0 | 1 |
| `device_tokens` | 4 | 1 |
| `sms_opt_outs` | 0 | 0 |
| `user_notification_preferences` | 12 | 1 |

## البنية التحتية

```mermaid
erDiagram
  migrations {
    int_unsigned id
  }
  jobs {
    bigint_unsigned id
    varchar255 queue
  }
  job_batches {
    varchar255 id
  }
  failed_jobs {
    bigint_unsigned id
    varchar255 uuid
    varchar255 connection
  }
  cache {
    varchar255 key
    bigint expiration
  }
  cache_locks {
    varchar255 key
    bigint expiration
  }
```

| الجدول | صفوف (تقديري) | مفاتيح خارجية |
|---|---|---|
| `migrations` | 82 | 0 |
| `jobs` | 0 | 0 |
| `job_batches` | 0 | 0 |
| `failed_jobs` | 0 | 0 |
| `cache` | 1088 | 0 |
| `cache_locks` | 0 | 0 |

