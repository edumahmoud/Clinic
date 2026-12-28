# قاموس البيانات — الوضع الفعلي

كل جدول في `defaultdb` (78 جدول) بأعمدته وأنواعه ومفاتيحه وعلاقاته، كما هو في القاعدة الآن. مُولَّد من `information_schema`.

## المستأجرون والفروع

### `providers`

**الغرض:** المركز نفسه: الاسم والبراندنج والمنطقة الزمنية وحالة التشغيل

**المفتاح الأساسي:** `id`
**فهارس فريدة:** `providers_public_code_unique`, `providers_slug_unique`
**فهارس:** `providers_status_index`
**قيود CHECK:** ((country_code = upper(country_code)) and (char_length(country_code) = 2)); ((default_currency = upper(default_currency)) and (char_length(default_currency) = 3)); (status in ('pending','active','suspended','closed'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `public_code` | char(8) | نعم | UNI |  |
| `provider_type` | varchar(20) | لا |  |  |
| `legal_name` | varchar(255) | لا |  |  |
| `display_name` | varchar(255) | لا |  |  |
| `name_ar` | varchar(255) | نعم |  |  |
| `name_en` | varchar(255) | نعم |  |  |
| `slogan` | varchar(160) | نعم |  |  |
| `opening_hours` | json | نعم |  |  |
| `slug` | varchar(80) | نعم | UNI |  |
| `phone` | varchar(20) | نعم |  |  |
| `address` | varchar(255) | نعم |  |  |
| `logo_size` | varchar(10) | لا |  | medium |
| `logo_position` | varchar(20) | لا |  | top_center |
| `brand_color` | varchar(7) | لا |  | #2d9189 |
| `secondary_color` | varchar(7) | نعم |  |  |
| `reminder_hours` | json | نعم |  |  |
| `logo_path` | varchar(512) | نعم |  |  |
| `registration_reference` | varchar(100) | نعم |  |  |
| `country_code` | char(2) | لا |  | EG |
| `default_currency` | char(3) | لا |  | EGP |
| `status` | varchar(20) | لا | MUL | pending |
| `verified_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |
| `no_show_after_minutes` | int unsigned | نعم |  |  |

### `branches`

**الغرض:** فروع المركز، لكل فرع توقيته وعنوانه

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس فريدة:** `branches_provider_id_code_unique`, `branches_provider_id_id_unique`
**قيود CHECK:** (((latitude is null) and (longitude is null)) or ((latitude between -(90) and 90) and (longitude between -(180; (status in ('active','suspended','closed'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `code` | varchar(40) | لا |  |  |
| `name` | varchar(255) | لا |  |  |
| `address_line` | varchar(255) | نعم |  |  |
| `phone` | varchar(32) | نعم |  |  |
| `opening_hours` | json | نعم |  |  |
| `city` | varchar(120) | نعم |  |  |
| `country_code` | char(2) | لا |  | EG |
| `timezone` | varchar(64) | لا |  | Africa/Cairo |
| `latitude` | decimal(10,7) | نعم |  |  |
| `longitude` | decimal(10,7) | نعم |  |  |
| `status` | varchar(20) | لا |  | active |
| `is_primary` | tinyint(1) | لا |  | 0 |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_display_tokens`

**الغرض:** رموز عامة لروابط عرض المركز قبل الدخول

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `branch_id → branches(id)`; `provider_id → providers(id)`; `created_by_user_id → users(id)`
**فهارس فريدة:** `provider_display_tokens_hash_unique`
**فهارس:** `provider_display_tokens_branch_foreign`, `provider_display_tokens_branch_index`, `provider_display_tokens_user_foreign`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `branch_id` | char(36) | لا | MUL |  |
| `label` | varchar(80) | لا |  |  |
| `token_hash` | char(64) | لا | UNI |  |
| `last_seen_at` | timestamp | نعم |  |  |
| `revoked_at` | timestamp | نعم |  |  |
| `created_by_user_id` | char(36) | نعم | MUL |  |
| `created_at` | timestamp | نعم |  |  |
| `updated_at` | timestamp | نعم |  |  |

### `provider_logos`

**الغرض:** شعار المركز، نسخة لكل بايتات (versioned)

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس فريدة:** `provider_logos_provider_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | UNI |  |
| `mime_type` | varchar(60) | لا |  |  |
| `byte_size` | int unsigned | لا |  |  |
| `bytes_base64` | longtext | لا |  |  |
| `transparent_bytes_base64` | longtext | نعم |  |  |
| `transparent_mime_type` | varchar(60) | نعم |  |  |
| `transparent_checksum` | varchar(64) | نعم |  |  |
| `transparent_byte_size` | int unsigned | نعم |  |  |
| `checksum` | char(64) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_patterns`

**الغرض:** نمط الخلفية/الزخرفة الخاص بالمركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس فريدة:** `provider_patterns_provider_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | UNI |  |
| `mime_type` | varchar(60) | لا |  |  |
| `byte_size` | int unsigned | لا |  |  |
| `bytes_base64` | longtext | لا |  |  |
| `checksum` | char(64) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_messaging_credentials`

**الغرض:** إعدادات قناة الرسائل الخاصة بالمركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`; `updated_by_user_id → users(id)`
**فهارس فريدة:** `provider_messaging_credentials_provider_unique`
**فهارس:** `provider_messaging_credentials_user_foreign`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | UNI |  |
| `gateway` | varchar(40) | لا |  | authevo |
| `api_key_ciphertext` | text | لا |  |  |
| `api_key_last4` | char(4) | لا |  |  |
| `base_url` | varchar(255) | نعم |  |  |
| `language` | varchar(8) | نعم |  |  |
| `updated_by_user_id` | char(36) | نعم | MUL |  |
| `created_at` | timestamp | نعم |  |  |
| `updated_at` | timestamp | نعم |  |  |

## الفريق والصلاحيات

### `users`

**الغرض:** حسابات الدخول (مرضى، أطباء، فريق، إدارة)

**المفتاح الأساسي:** `id`
**فهارس فريدة:** `users_email_unique`, `users_phone_unique`
**فهارس:** `users_account_status_index`
**قيود CHECK:** (account_status in ('pending','active','suspended','closed')); ((email is null) or (cast(email as char charset binary) = cast(lower(email) as char charset binary))); ((phone is null) or ((left(phone,1) = '+') and (char_length(phone) between 8 and 16)))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `name` | varchar(255) | لا |  |  |
| `email` | varchar(254) | نعم | UNI |  |
| `email_verified_at` | datetime(6) | نعم |  |  |
| `phone` | varchar(20) | نعم | UNI |  |
| `phone_verified_at` | datetime(6) | نعم |  |  |
| `photo_url` | varchar(512) | نعم |  |  |
| `password` | varchar(255) | نعم |  |  |
| `account_status` | varchar(20) | لا | MUL | pending |
| `locale` | varchar(10) | نعم |  |  |
| `theme` | varchar(10) | نعم |  |  |
| `accent` | varchar(16) | نعم |  |  |
| `password_change_required` | tinyint(1) | لا |  | 0 |
| `last_authenticated_at` | datetime(6) | نعم |  |  |
| `remember_token` | varchar(100) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_profiles`

**الغرض:** ملف الطبيب: التخصص ومدة الكشف والتحقق

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس فريدة:** `doctor_profiles_license_number_unique`, `doctor_profiles_reference_unique`, `doctor_profiles_slug_unique`, `doctor_profiles_user_id_unique`
**قيود CHECK:** ((card_color is null) or (card_color in ('#88D5C9','#F18357','#FAC372','#ADC865','#E25845','#C9452F'))); ((daily_appointment_limit is null) or (daily_appointment_limit between 1 and 200)); ((consultation_duration_minutes is null) or (consultation_duration_minutes between 5 and 240))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | لا | UNI |  |
| `reference` | int unsigned | نعم | UNI |  |
| `slug` | varchar(60) | نعم | UNI |  |
| `license_number` | varchar(60) | نعم | UNI |  |
| `license_authority` | varchar(120) | نعم |  |  |
| `specialty` | varchar(120) | نعم |  |  |
| `gender` | varchar(10) | نعم |  |  |
| `bio` | text | نعم |  |  |
| `photo_url` | varchar(512) | نعم |  |  |
| `consultation_duration_minutes` | smallint unsigned | نعم |  |  |
| `card_color` | varchar(7) | نعم |  |  |
| `verification_status` | varchar(20) | لا |  | verified |
| `daily_appointment_limit` | smallint unsigned | نعم |  |  |
| `verified_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_affiliations`

**الغرض:** انتماء الطبيب لتخصصات المركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,branch_id → branches(provider_id,id)`; `doctor_profile_id → doctor_profiles(id)`; `provider_id → providers(id)`; `provider_id,specialty_id → specialties(provider_id,id)`
**فهارس فريدة:** `doctor_affiliations_provider_doctor_unique`, `doctor_affiliations_provider_id_id_unique`
**فهارس:** `doctor_affiliations_branch_index`, `doctor_affiliations_doctor_foreign`, `doctor_affiliations_specialty_index`
**قيود CHECK:** ((ends_at is null) or (starts_at is null) or (ends_at > starts_at)); (status in ('invited','active','suspended','ended')); (verification_status in ('unverified','pending','verified','rejected'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `branch_id` | char(36) | نعم |  |  |
| `specialty_id` | char(36) | نعم |  |  |
| `status` | varchar(20) | لا |  | invited |
| `verification_status` | varchar(20) | لا |  | unverified |
| `starts_at` | datetime(6) | نعم |  |  |
| `ends_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_credentials`

**الغرض:** شهادات الطبيب وتراخيصه

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `doctor_profile_id → doctor_profiles(id)`
**فهارس:** `doctor_credentials_profile_index`
**قيود CHECK:** (status in ('pending','verified','rejected','expired')); ((expires_on is null) or (issued_on is null) or (expires_on > issued_on))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `credential_type` | varchar(40) | لا |  |  |
| `reference` | varchar(120) | لا |  |  |
| `issued_on` | date | نعم |  |  |
| `expires_on` | date | نعم |  |  |
| `status` | varchar(20) | لا |  | pending |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_memberships`

**الغرض:** عضوية المستخدم في المركز وحالته

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `invited_by_user_id → users(id)`; `provider_id → providers(id)`; `user_id → users(id)`
**فهارس فريدة:** `provider_memberships_provider_id_id_unique`, `provider_memberships_provider_id_user_id_unique`
**فهارس:** `provider_memberships_invited_by_foreign`, `provider_memberships_user_id_foreign`
**قيود CHECK:** ((ends_at is null) or (starts_at is null) or (ends_at > starts_at)); (status in ('invited','active','suspended','revoked'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `user_id` | char(36) | لا | MUL |  |
| `status` | varchar(20) | لا |  | invited |
| `job_title` | varchar(40) | نعم |  |  |
| `post` | varchar(32) | نعم |  |  |
| `starts_at` | datetime(6) | نعم |  |  |
| `ends_at` | datetime(6) | نعم |  |  |
| `invited_by_user_id` | char(36) | نعم | MUL |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_role_assignments`

**الغرض:** إسناد الأدوار داخل المركز (بنطاق فرع)

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,branch_id → branches(provider_id,id)`; `granted_by_user_id → users(id)`; `provider_id,membership_id → provider_memberships(provider_id,id)`
**فهارس فريدة:** `provider_role_assignments_provider_id_id_unique`, `provider_role_assignments_scope_unique`
**فهارس:** `provider_role_assignments_branch_index`, `provider_role_assignments_granted_by_foreign`
**قيود CHECK:** ((ends_at is null) or (starts_at is null) or (ends_at > starts_at)); (status in ('active','suspended','revoked')); (role in ('provider_supervisor','doctor','booking_employee','accountant'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `membership_id` | char(36) | لا |  |  |
| `role` | varchar(40) | لا |  |  |
| `branch_id` | char(36) | نعم |  |  |
| `status` | varchar(20) | لا |  | active |
| `starts_at` | datetime(6) | نعم |  |  |
| `ends_at` | datetime(6) | نعم |  |  |
| `granted_by_user_id` | char(36) | نعم | MUL |  |
| `revoked_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |
| `branch_scope_key` | char(36) | نعم |  |  |

### `provider_role_capabilities`

**الغرض:** القدرات الممنوحة لكل دور

**المفتاح الأساسي:** `id`
**فهارس فريدة:** `provider_role_capabilities_post_unique`
**فهارس:** `provider_role_capabilities_post_index`, `provider_role_capabilities_role_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `role` | varchar(40) | لا |  |  |
| `post` | varchar(32) | نعم |  |  |
| `capability` | varchar(40) | لا |  |  |
| `granted_by_user_id` | char(36) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_capability_assignments`

**الغرض:** قدرات ممنوحة مباشرة لعضوية

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,branch_id → branches(provider_id,id)`; `granted_by_user_id → users(id)`; `provider_id,membership_id → provider_memberships(provider_id,id)`
**فهارس فريدة:** `provider_capability_assignments_provider_id_id_unique`, `provider_capability_assignments_scope_unique`
**فهارس:** `provider_capability_assignments_branch_index`, `provider_capability_assignments_granted_by_foreign`
**قيود CHECK:** ((ends_at is null) or (starts_at is null) or (ends_at > starts_at)); (status in ('active','suspended','revoked')); (capability in (_latin1'finance',_latin1'collection',_latin1'clinical',_latin1'staff',_latin1'reports',_latin1

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `membership_id` | char(36) | لا |  |  |
| `capability` | varchar(40) | لا |  |  |
| `source` | varchar(20) | لا |  | role_default |
| `branch_id` | char(36) | نعم |  |  |
| `status` | varchar(20) | لا |  | active |
| `starts_at` | datetime(6) | نعم |  |  |
| `ends_at` | datetime(6) | نعم |  |  |
| `granted_by_user_id` | char(36) | نعم | MUL |  |
| `revoked_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |
| `branch_scope_key` | char(36) | نعم |  |  |

### `platform_role_assignments`

**الغرض:** أدوار على مستوى المنصة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `granted_by_user_id → users(id)`; `user_id → users(id)`
**فهارس فريدة:** `platform_role_user_role_unique`
**فهارس:** `platform_role_granted_by_foreign`
**قيود CHECK:** (role = 'platform_admin'); (status in ('active','suspended','revoked'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | لا | MUL |  |
| `role` | varchar(40) | لا |  |  |
| `status` | varchar(20) | لا |  | active |
| `starts_at` | datetime(6) | نعم |  |  |
| `ends_at` | datetime(6) | نعم |  |  |
| `granted_by_user_id` | char(36) | نعم | MUL |  |
| `revoked_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_audit_log`

**الغرض:** سجل تغييرات إعدادات المركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `provider_id → providers(id)`
**فهارس:** `provider_audit_log_actor_foreign`, `provider_audit_log_actor_index`, `provider_audit_log_entity_index`, `provider_audit_log_provider_time_index`
**قيود CHECK:** (actor_role in ('provider_supervisor','staff','doctor','platform','system'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `actor_user_id` | char(36) | نعم | MUL |  |
| `actor_role` | varchar(30) | لا |  |  |
| `action` | varchar(60) | لا |  |  |
| `entity_type` | varchar(40) | لا |  |  |
| `entity_id` | char(36) | نعم |  |  |
| `branch_id` | char(36) | نعم |  |  |
| `before_state` | json | نعم |  |  |
| `after_state` | json | نعم |  |  |
| `ip_address` | varchar(45) | نعم |  |  |
| `occurred_at` | datetime(6) | لا |  |  |

## المرضى والحسابات

### `patients`

**الغرض:** ملف المريض داخل المركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس فريدة:** `patients_user_id_unique`
**فهارس:** `patients_phone_index`
**قيود CHECK:** (status in ('active','inactive','merged'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | نعم | UNI |  |
| `display_name` | varchar(255) | لا |  |  |
| `birthdate` | date | نعم |  |  |
| `date_of_birth` | date | نعم |  |  |
| `phone` | varchar(20) | نعم | MUL |  |
| `email` | varchar(254) | نعم |  |  |
| `photo_url` | varchar(512) | نعم |  |  |
| `locale` | varchar(10) | لا |  | ar |
| `status` | varchar(20) | لا |  | active |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `patient_medical_profiles`

**الغرض:** بيانات طبية أساسية للمريض

**المفتاح الأساسي:** `patient_id`
**المفاتيح الخارجية:** `patient_id → patients(id)`; `updated_by_user_id → users(id)`
**فهارس:** `patient_medical_profiles_updater_fk`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `patient_id` | char(36) | لا | PRI |  |
| `blood_group` | varchar(8) | نعم |  |  |
| `chronic_conditions` | json | نعم |  |  |
| `allergies` | json | نعم |  |  |
| `current_medications` | json | نعم |  |  |
| `emergency_contact_name` | varchar(160) | نعم |  |  |
| `emergency_contact_phone` | varchar(20) | نعم |  |  |
| `emergency_contact_relationship` | varchar(80) | نعم |  |  |
| `updated_by_user_id` | char(36) | نعم | MUL |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `patient_photos`

**الغرض:** صورة المريض

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `patient_id → patients(id)`
**فهارس فريدة:** `patient_photos_patient_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `patient_id` | char(36) | لا | UNI |  |
| `mime_type` | varchar(60) | لا |  |  |
| `byte_size` | int unsigned | لا |  |  |
| `bytes_base64` | longtext | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `patient_login_codes`

**الغرض:** أكواد دخول المريض بلا كلمة مرور

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس:** `patient_login_codes_phone_index`, `patient_login_codes_purpose_index`, `patient_login_codes_user_foreign`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `phone` | varchar(20) | لا | MUL |  |
| `purpose` | varchar(20) | لا |  | sign_in |
| `user_id` | char(36) | نعم | MUL |  |
| `code_hash` | char(64) | لا |  |  |
| `attempts` | tinyint unsigned | لا |  | 0 |
| `delivery_status` | varchar(20) | نعم |  |  |
| `authevo_message_id` | varchar(120) | نعم |  |  |
| `delivery_checked_at` | datetime(6) | نعم |  |  |
| `failure_reason` | varchar(120) | نعم |  |  |
| `delivery_payload` | text | نعم |  |  |
| `expires_at` | datetime(6) | لا |  |  |
| `consumed_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `patient_registration_intents`

**الغرض:** طلبات تسجيل مريض قبل تأكيدها

**المفتاح الأساسي:** `id`
**فهارس:** `patient_registration_intents_phone_index`, `patient_registration_intents_provider_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `phone` | varchar(20) | لا | MUL |  |
| `name` | varchar(255) | لا |  |  |
| `birthdate` | date | نعم |  |  |
| `provider_id` | char(36) | نعم | MUL |  |
| `password_hash` | varchar(255) | لا |  |  |
| `code_hash` | char(64) | لا |  |  |
| `attempts` | tinyint unsigned | لا |  | 0 |
| `delivery_status` | varchar(20) | نعم |  |  |
| `authevo_message_id` | varchar(120) | نعم |  |  |
| `delivery_checked_at` | datetime(6) | نعم |  |  |
| `failure_reason` | varchar(120) | نعم |  |  |
| `delivery_payload` | text | نعم |  |  |
| `expires_at` | datetime(6) | لا |  |  |
| `consumed_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `provider_patient_links`

**الغرض:** ربط المريض بالمركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `patient_id → patients(id)`; `provider_id → providers(id)`
**فهارس فريدة:** `provider_patient_links_unique`
**فهارس:** `provider_patient_links_lookup`, `provider_patient_links_patient_foreign`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `patient_id` | char(36) | لا | MUL |  |
| `linked_by` | char(36) | نعم |  |  |
| `reason` | varchar(255) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `user_avatars`

**الغرض:** صورة حساب المستخدم

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس فريدة:** `user_avatars_user_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | لا | UNI |  |
| `mime_type` | varchar(60) | لا |  |  |
| `byte_size` | int unsigned | لا |  |  |
| `bytes_base64` | longtext | لا |  |  |
| `checksum` | char(64) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `user_photos`

**الغرض:** صور إضافية للمستخدم

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس فريدة:** `user_photos_user_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | لا | UNI |  |
| `mime_type` | varchar(60) | لا |  |  |
| `byte_size` | int unsigned | لا |  |  |
| `bytes_base64` | longtext | لا |  |  |
| `checksum` | char(64) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `password_reset_tokens`

**الغرض:** رموز إعادة تعيين كلمة المرور

**المفتاح الأساسي:** `email`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `email` | varchar(254) | لا | PRI |  |
| `token` | varchar(255) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `sessions`

**الغرض:** جلسات الويب

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس:** `sessions_last_activity_index`, `sessions_user_id_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | varchar(255) | لا | PRI |  |
| `user_id` | char(36) | نعم | MUL |  |
| `ip_address` | varchar(45) | نعم |  |  |
| `user_agent` | text | نعم |  |  |
| `payload` | longtext | لا |  |  |
| `last_activity` | int | لا | MUL |  |

### `personal_access_tokens`

**الغرض:** توكنات الـAPI

**المفتاح الأساسي:** `id`
**فهارس فريدة:** `personal_access_tokens_token_unique`
**فهارس:** `personal_access_tokens_expires_at_index`, `personal_access_tokens_tokenable_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | bigint unsigned | لا | PRI |  |
| `tokenable_type` | varchar(191) | لا | MUL |  |
| `tokenable_id` | char(36) | لا |  |  |
| `name` | varchar(191) | لا |  |  |
| `token` | varchar(64) | لا | UNI |  |
| `abilities` | text | نعم |  |  |
| `last_used_at` | datetime(6) | نعم |  |  |
| `expires_at` | datetime(6) | نعم | MUL |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

## الكتالوج والجداول

### `service_categories`

**الغرض:** تصنيفات الخدمات

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس فريدة:** `service_categories_provider_id_id_unique`, `service_categories_provider_name_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `name` | varchar(120) | لا |  |  |
| `sort_order` | int unsigned | لا |  | 0 |
| `is_active` | tinyint(1) | لا |  | 1 |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `provider_services`

**الغرض:** الخدمات التي يقدمها المركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `category_id → service_categories(id)`; `provider_id → providers(id)`
**فهارس فريدة:** `provider_services_provider_code_unique`, `provider_services_provider_id_id_unique`, `provider_services_provider_letter_unique`
**فهارس:** `provider_services_category_foreign`, `provider_services_category_index`
**قيود CHECK:** (default_duration_minutes between 5 and 480); (kind in ('direct','treatment','followup')); ((list_price_minor is null) or (list_price_minor >= 0))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `service_code` | varchar(40) | لا |  |  |
| `booking_letter` | char(1) | نعم |  |  |
| `booking_sequence` | int unsigned | لا |  | 0 |
| `category_id` | char(36) | نعم | MUL |  |
| `kind` | varchar(20) | لا |  | direct |
| `name_ar` | varchar(255) | لا |  |  |
| `name_en` | varchar(255) | لا |  |  |
| `description_ar` | varchar(500) | نعم |  |  |
| `description_en` | varchar(500) | نعم |  |  |
| `default_duration_minutes` | smallint unsigned | لا |  |  |
| `default_sessions` | smallint unsigned | نعم |  |  |
| `list_price_minor` | bigint | نعم |  |  |
| `currency` | char(3) | لا |  | EGP |
| `status` | varchar(20) | لا |  | active |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `specialties`

**الغرض:** التخصصات

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس فريدة:** `specialties_provider_id_id_unique`, `specialties_provider_name_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `name` | varchar(120) | لا |  |  |
| `sort_order` | int unsigned | لا |  | 0 |
| `is_active` | tinyint(1) | لا |  | 1 |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `specialty_photos`

**الغرض:** صور التخصصات

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `specialty_id → specialties(id)`
**فهارس فريدة:** `specialty_photos_specialty_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا |  |  |
| `specialty_id` | char(36) | لا | UNI |  |
| `mime_type` | varchar(60) | لا |  |  |
| `byte_size` | int unsigned | لا |  |  |
| `bytes_base64` | longtext | لا |  |  |
| `checksum` | char(64) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `service_photos`

**الغرض:** صور الخدمات

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_service_id → provider_services(id)`
**فهارس فريدة:** `service_photos_service_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا |  |  |
| `provider_service_id` | char(36) | لا | UNI |  |
| `mime_type` | varchar(60) | لا |  |  |
| `byte_size` | int unsigned | لا |  |  |
| `bytes_base64` | longtext | لا |  |  |
| `checksum` | char(64) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `price_offers`

**الغرض:** عروض الأسعار

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس:** `price_offers_window_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `name` | varchar(120) | لا |  |  |
| `kind` | varchar(10) | لا |  |  |
| `percent_off` | int unsigned | نعم |  |  |
| `amount_off_minor` | bigint | نعم |  |  |
| `scope` | varchar(10) | لا |  | all |
| `provider_service_id` | char(36) | نعم |  |  |
| `doctor_profile_id` | char(36) | نعم |  |  |
| `branch_id` | char(36) | نعم |  |  |
| `starts_at` | datetime(6) | لا |  |  |
| `ends_at` | datetime(6) | لا |  |  |
| `max_uses` | int unsigned | نعم |  |  |
| `used_count` | int unsigned | لا |  | 0 |
| `status` | varchar(20) | لا |  | active |
| `created_by_user_id` | char(36) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_service_branches`

**الغرض:** الخدمة كما يقدمها طبيب في فرع: السعر والمدة والحجز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,branch_id → branches(provider_id,id)`; `doctor_profile_id → doctor_profiles(id)`; `provider_id,provider_service_id → provider_services(provider_id,id)`
**فهارس فريدة:** `doctor_service_branches_identity_unique`, `doctor_service_branches_provider_id_id_unique`
**فهارس:** `doctor_service_branches_branch_index`, `doctor_service_branches_doctor_foreign`, `doctor_service_branches_doctor_index`, `doctor_service_branches_service_foreign`
**قيود CHECK:** (collection_policy in ('online_required','pay_at_clinic','either')); (duration_minutes between 5 and 480); ((effective_to is null) or (effective_from is null) or (effective_to > effective_from))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `branch_id` | char(36) | نعم |  |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `provider_service_id` | char(36) | لا |  |  |
| `booking_mode` | varchar(20) | لا |  |  |
| `duration_minutes` | smallint unsigned | لا |  |  |
| `buffer_before_minutes` | smallint unsigned | لا |  | 0 |
| `buffer_after_minutes` | smallint unsigned | لا |  | 0 |
| `price_minor` | bigint | نعم |  |  |
| `currency` | char(3) | لا |  | EGP |
| `collection_policy` | varchar(20) | لا |  |  |
| `effective_from` | datetime(6) | نعم |  |  |
| `effective_to` | datetime(6) | نعم |  |  |
| `status` | varchar(20) | لا |  | active |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_schedules`

**الغرض:** جداول عمل منشورة (نسخ)

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `branch_id → branches(id)`; `created_by_user_id → users(id)`; `provider_id,offering_id → doctor_service_branches(provider_id,id)`
**فهارس فريدة:** `doctor_schedules_doctor_branch_version_unique`, `doctor_schedules_offering_version_unique`, `doctor_schedules_provider_id_id_unique`
**فهارس:** `doctor_schedules_branch_foreign`, `doctor_schedules_created_by_foreign`, `doctor_schedules_doctor_branch_index`, `doctor_schedules_doctor_index`
**قيود CHECK:** ((effective_to is null) or (effective_from is null) or (effective_to > effective_from)); (status in ('draft','published','retired','superseded'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `branch_id` | char(36) | نعم | MUL |  |
| `offering_id` | char(36) | نعم |  |  |
| `doctor_profile_id` | char(36) | نعم |  |  |
| `schedule_version` | int unsigned | لا |  |  |
| `timezone` | varchar(64) | لا |  | Africa/Cairo |
| `effective_from` | datetime(6) | نعم |  |  |
| `effective_to` | datetime(6) | نعم |  |  |
| `status` | varchar(20) | لا |  | draft |
| `created_by_user_id` | char(36) | نعم | MUL |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_schedule_rules`

**الغرض:** قواعد الجدول الأسبوعية

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,schedule_id → doctor_schedules(provider_id,id)`
**فهارس فريدة:** `doctor_schedule_rules_provider_id_id_unique`
**فهارس:** `doctor_schedule_rules_lookup_index`
**قيود CHECK:** (((break_start is null) and (break_end is null)) or ((break_start is not null) and (break_end is not null) and; ((duration_minutes is null) or (duration_minutes between 5 and 240)); (weekday between 0 and 6)

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `schedule_id` | char(36) | لا |  |  |
| `weekday` | tinyint unsigned | لا |  |  |
| `local_start` | time | لا |  |  |
| `local_end` | time | لا |  |  |
| `duration_minutes` | smallint unsigned | نعم |  |  |
| `max_appointments` | smallint unsigned | نعم |  |  |
| `break_start` | time | نعم |  |  |
| `break_end` | time | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_schedule_guards`

**الغرض:** حمايات على الجدول

**المفتاح الأساسي:** `doctor_profile_id, service_date`
**المفاتيح الخارجية:** `doctor_profile_id → doctor_profiles(id)`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `doctor_profile_id` | char(36) | لا | PRI |  |
| `service_date` | date | لا | PRI |  |
| `created_at` | datetime(6) | نعم |  |  |

### `schedule_exceptions`

**الغرض:** استثناءات على الجدول (إجازات/تعديلات)

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `provider_id,schedule_id → doctor_schedules(provider_id,id)`
**فهارس فريدة:** `schedule_exceptions_provider_id_id_unique`
**فهارس:** `schedule_exceptions_actor_foreign`, `schedule_exceptions_lookup_index`
**قيود CHECK:** (approval_state in ('pending','approved','rejected')); (exception_type in ('leave','closure','holiday','extra_hours','correction')); (ends_at > starts_at)

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `schedule_id` | char(36) | لا |  |  |
| `exception_type` | varchar(20) | لا |  |  |
| `starts_at` | datetime(6) | لا |  |  |
| `ends_at` | datetime(6) | لا |  |  |
| `reason` | varchar(255) | نعم |  |  |
| `actor_user_id` | char(36) | نعم | MUL |  |
| `approval_state` | varchar(20) | لا |  | approved |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `doctor_occupancy_blocks`

**الغرض:** فترات انشغال الطبيب

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,appointment_id → appointments(provider_id,id)`; `doctor_profile_id → doctor_profiles(id)`
**فهارس فريدة:** `doctor_occupancy_blocks_appointment_unique`
**فهارس:** `doctor_occupancy_blocks_appointment_foreign`, `doctor_occupancy_blocks_overlap_index`
**قيود CHECK:** (status in ('active','released','completed')); (occupied_end > occupied_start)

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا | UNI |  |
| `occupied_start` | datetime(6) | لا |  |  |
| `occupied_end` | datetime(6) | لا |  |  |
| `status` | varchar(20) | لا |  | active |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `appointment_slots`

**الغرض:** الكراسي المتاحة للحجز (لقطات زمنية)

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,branch_id → branches(provider_id,id)`; `provider_id,offering_id → doctor_service_branches(provider_id,id)`
**فهارس فريدة:** `appointment_slots_offering_start_unique`, `appointment_slots_provider_id_id_unique`
**فهارس:** `appointment_slots_branch_start_index`, `appointment_slots_doctor_start_index`, `appointment_slots_status_start_index`
**قيود CHECK:** (capacity = 1); (status in ('open','held','booked','blocked','cancelled')); (ends_at > starts_at)

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `branch_id` | char(36) | لا |  |  |
| `offering_id` | char(36) | لا |  |  |
| `doctor_profile_id` | char(36) | نعم |  |  |
| `schedule_version` | int unsigned | لا |  |  |
| `starts_at` | datetime(6) | لا |  |  |
| `ends_at` | datetime(6) | لا |  |  |
| `capacity` | tinyint unsigned | لا |  | 1 |
| `status` | varchar(20) | لا |  | open |
| `generation_run_id` | char(36) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

## المواعيد والحجز

### `appointments`

**الغرض:** الزيارة: من، عند من، في أي فرع، وأي حالة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `provider_id,branch_id → branches(provider_id,id)`; `doctor_profile_id → doctor_profiles(id)`; `provider_id,offering_id → doctor_service_branches(provider_id,id)`; `patient_id → patients(id)`; `provider_id,plan_item_id → treatment_plan_items(provider_id,id)`; `provider_id,rescheduled_from_id → appointments(provider_id,id)`; `provider_id,slot_id → appointment_slots(provider_id,id)`
**فهارس فريدة:** `appointments_booking_reference_unique`, `appointments_provider_id_id_unique`
**فهارس:** `appointments_actor_foreign`, `appointments_branch_index`, `appointments_confirmation_index`, `appointments_confirmation_owner_index`, `appointments_doctor_foreign`, `appointments_doctor_index`, `appointments_offering_foreign`, `appointments_patient_foreign`, `appointments_patient_index`, `appointments_plan_item_index`, `appointments_rescheduled_foreign`, `appointments_slot_foreign`, `appointments_status_start_index`
**قيود CHECK:** (confirmation_state in ('booked','confirmed','not_confirmed','cancelled')); (booking_mode in ('instant','approval')); ((price_minor >= 0) and (currency = upper(currency)) and (char_length(currency) = 3))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `booking_reference` | char(12) | لا | UNI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `branch_id` | char(36) | لا |  |  |
| `patient_id` | char(36) | لا | MUL |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `offering_id` | char(36) | لا |  |  |
| `plan_item_id` | char(36) | نعم |  |  |
| `service_name_snapshot` | varchar(255) | نعم |  |  |
| `service_category_snapshot` | varchar(255) | نعم |  |  |
| `slot_id` | char(36) | نعم |  |  |
| `booking_mode` | varchar(20) | لا |  |  |
| `booking_channel` | varchar(20) | لا |  |  |
| `starts_at` | datetime(6) | لا |  |  |
| `ends_at` | datetime(6) | لا |  |  |
| `duration_minutes` | smallint unsigned | لا |  |  |
| `price_minor` | bigint | نعم |  |  |
| `original_price_minor` | bigint | نعم |  |  |
| `discount_minor` | bigint | نعم |  |  |
| `offer_id` | char(36) | نعم |  |  |
| `offer_label` | varchar(160) | نعم |  |  |
| `currency` | char(3) | لا |  |  |
| `status` | varchar(30) | لا |  | confirmed |
| `confirmation_state` | varchar(20) | لا |  | booked |
| `confirmation_updated_at` | datetime(6) | نعم |  |  |
| `confirmation_updated_by_user_id` | char(36) | نعم |  |  |
| `confirmation_owner_user_id` | char(36) | نعم |  |  |
| `late_cancelled_at` | datetime(6) | نعم |  |  |
| `late_rescheduled_at` | datetime(6) | نعم |  |  |
| `cancellation_policy` | varchar(40) | نعم |  |  |
| `actor_user_id` | char(36) | نعم | MUL |  |
| `rescheduled_from_id` | char(36) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `appointment_reservations`

**الغرض:** حجز مؤقت على الكرسي قبل تأكيد الزيارة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,appointment_id → appointments(provider_id,id)`; `patient_id → patients(id)`; `requester_user_id → users(id)`; `provider_id,slot_id → appointment_slots(provider_id,id)`
**فهارس فريدة:** `appointment_reservations_active_slot_unique`, `appointment_reservations_provider_id_id_unique`
**فهارس:** `appointment_reservations_appointment_index`, `appointment_reservations_patient_foreign`, `appointment_reservations_requester_foreign`, `appointment_reservations_slot_foreign`, `appointment_reservations_state_index`
**قيود CHECK:** (((state in ('active_hold','active_approval_request')) and (expires_at is not null)) or (state not in ('active; (state in ('active_hold','active_approval_request','confirmed','released','expired','completed'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا |  |  |
| `slot_id` | char(36) | لا |  |  |
| `patient_id` | char(36) | لا | MUL |  |
| `requester_user_id` | char(36) | نعم | MUL |  |
| `state` | varchar(30) | لا |  | active_hold |
| `expires_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |
| `active_slot_id` | char(36) | نعم | UNI |  |

### `appointment_status_history`

**الغرض:** تاريخ تغيّر حالة الزيارة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `provider_id,appointment_id → appointments(provider_id,id)`
**فهارس فريدة:** `appointment_status_history_provider_id_id_unique`
**فهارس:** `appointment_status_history_actor_foreign`, `appointment_status_history_appointment_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا |  |  |
| `from_status` | varchar(30) | نعم |  |  |
| `to_status` | varchar(30) | لا |  |  |
| `reason` | varchar(255) | نعم |  |  |
| `actor_user_id` | char(36) | نعم | MUL |  |
| `actor_role` | varchar(20) | نعم |  |  |
| `occurred_at` | datetime(6) | لا |  |  |
| `correlation_id` | varchar(64) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `appointment_checkin_codes`

**الغرض:** أكواد وصول المريض للمركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,appointment_id → appointments(provider_id,id)`; `issued_by_user_id → users(id)`
**فهارس فريدة:** `appointment_checkin_codes_hash_unique`
**فهارس:** `appointment_checkin_codes_appointment_index`, `appointment_checkin_codes_expiry_index`, `appointment_checkin_codes_issuer_foreign`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا |  |  |
| `code_hash` | char(64) | لا | UNI |  |
| `issued_by_user_id` | char(36) | نعم | MUL |  |
| `expires_at` | datetime(6) | لا | MUL |  |
| `used_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | لا |  |  |

### `appointment_day_notices`

**الغرض:** تنبيهات يوم الزيارة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `appointment_id → appointments(id)`
**فهارس فريدة:** `appointment_day_notices_appointment_id_unique`
**فهارس:** `appointment_day_notices_provider_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا | UNI |  |
| `sent_at` | datetime(6) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `appointment_reminders`

**الغرض:** تذكيرات الزيارة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `appointment_id → appointments(id)`; `provider_id → providers(id)`
**فهارس فريدة:** `appointment_reminders_once`
**فهارس:** `appointment_reminders_provider_foreign`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا | MUL |  |
| `hours_before` | smallint unsigned | لا |  |  |
| `sent_at` | datetime(6) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `appointment_reschedule_requests`

**الغرض:** طلبات تأجيل الزيارة ورد المركز

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,appointment_id → appointments(provider_id,id)`; `provider_id → providers(id)`; `provider_id,requested_slot_id → appointment_slots(provider_id,id)`
**فهارس:** `reschedule_requests_appointment_index`, `reschedule_requests_queue_index`, `reschedule_requests_slot_foreign`
**قيود CHECK:** (state in ('pending','approved','rejected','withdrawn'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا |  |  |
| `patient_id` | char(36) | لا |  |  |
| `requested_by_user_id` | char(36) | نعم |  |  |
| `current_slot_id` | char(36) | نعم |  |  |
| `requested_slot_id` | char(36) | لا |  |  |
| `current_starts_at` | datetime(6) | لا |  |  |
| `requested_starts_at` | datetime(6) | لا |  |  |
| `state` | varchar(20) | لا |  | pending |
| `decided_by_user_id` | char(36) | نعم |  |  |
| `decided_at` | datetime(6) | نعم |  |  |
| `decision_note` | varchar(255) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `booking_idempotency_records`

**الغرض:** منع تكرار الحجز بنفس المفتاح

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`
**فهارس فريدة:** `booking_idempotency_actor_operation_key_unique`
**فهارس:** `booking_idempotency_expires_index`
**قيود CHECK:** (result_status in ('confirmed','pending_approval','awaiting_payment'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `actor_user_id` | char(36) | لا | MUL |  |
| `operation` | varchar(40) | لا |  |  |
| `key_hash` | char(64) | لا |  |  |
| `request_fingerprint` | char(64) | لا |  |  |
| `result_reference` | char(36) | نعم |  |  |
| `result_status` | varchar(30) | لا |  |  |
| `expires_at` | datetime(6) | لا | MUL |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `submission_tokens`

**الغرض:** توكنات إرسال لمرة واحدة

**المفتاح الأساسي:** `key`
**فهارس:** `submission_tokens_created_at_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `key` | char(64) | لا | PRI |  |
| `action` | varchar(64) | لا |  |  |
| `actor_id` | char(36) | نعم |  |  |
| `created_at` | timestamp | نعم | MUL |  |

## السجل الطبي والوصفات

### `medical_records`

**الغرض:** السجل الطبي للزيارة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,appointment_id → appointments(provider_id,id)`; `provider_id,corrects_record_id → medical_records(provider_id,id)`; `doctor_profile_id → doctor_profiles(id)`; `patient_id → patients(id)`
**فهارس فريدة:** `medical_records_one_correction_unique`, `medical_records_original_unique`, `medical_records_provider_id_id_unique`
**فهارس:** `medical_records_appointment_index`, `medical_records_doctor_foreign`, `medical_records_patient_foreign`, `medical_records_patient_index`
**قيود CHECK:** ((coalesce(trim(diagnosis),'') <> '') or (coalesce(trim(notes),'') <> ''))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا |  |  |
| `patient_id` | char(36) | لا | MUL |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `diagnosis` | text | نعم |  |  |
| `notes` | text | نعم |  |  |
| `corrects_record_id` | char(36) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `original_appointment_key` | char(36) | نعم |  |  |

### `medical_record_attachments`

**الغرض:** مرفقات السجل الطبي

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `deleted_by_user_id → users(id)`; `provider_id,medical_record_id → medical_records(provider_id,id)`; `uploaded_by_user_id → users(id)`
**فهارس:** `medical_record_attachments_deleted_by_foreign`, `medical_record_attachments_record_index`, `medical_record_attachments_uploader_foreign`
**قيود CHECK:** ((byte_size > 0) and (byte_size <= 52428800))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `medical_record_id` | char(36) | لا |  |  |
| `appointment_id` | char(36) | لا |  |  |
| `filename` | varchar(255) | لا |  |  |
| `mime_type` | varchar(120) | لا |  |  |
| `byte_size` | bigint unsigned | لا |  |  |
| `disk` | varchar(40) | لا |  | local |
| `path` | varchar(500) | لا |  |  |
| `checksum_sha256` | char(64) | لا |  |  |
| `uploaded_by_user_id` | char(36) | لا | MUL |  |
| `created_at` | datetime(6) | لا |  |  |
| `deleted_at` | datetime(6) | نعم |  |  |
| `deleted_by_user_id` | char(36) | نعم | MUL |  |

### `medical_record_access_log`

**الغرض:** سجل من قرأ السجل الطبي

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `provider_id,appointment_id → appointments(provider_id,id)`
**فهارس:** `medical_record_access_actor_foreign`, `medical_record_access_actor_index`, `medical_record_access_appointment_index`, `medical_record_access_attachment_index`, `medical_record_access_note_index`
**قيود CHECK:** (result in ('allowed','denied')); (actor_role in ('doctor','staff','patient','platform'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا |  |  |
| `attachment_id` | char(36) | نعم |  |  |
| `medical_record_id` | char(36) | نعم |  |  |
| `actor_user_id` | char(36) | لا | MUL |  |
| `actor_role` | varchar(20) | لا |  |  |
| `purpose` | varchar(120) | نعم |  |  |
| `consent_provider_id` | char(36) | نعم |  |  |
| `occurred_at` | datetime(6) | لا |  |  |
| `result` | varchar(12) | لا |  | allowed |

### `medical_orders`

**الغرض:** الأوامر الطبية (أشعة/تحاليل)

**المفتاح الأساسي:** `id`
**فهارس:** `medical_orders_appointment_index`, `medical_orders_patient_index`
**قيود CHECK:** (type in ('lab','imaging','procedure')); (status in ('requested','completed','cancelled'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا |  |  |
| `patient_id` | char(36) | لا |  |  |
| `ordered_by_user_id` | char(36) | نعم |  |  |
| `type` | varchar(20) | لا |  |  |
| `title` | varchar(200) | لا |  |  |
| `notes` | text | نعم |  |  |
| `status` | varchar(20) | لا |  | requested |
| `visible_to_patient` | tinyint(1) | لا |  | 1 |
| `completed_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `prescriptions`

**الغرض:** الروشتة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `appointment_id → appointments(id)`; `corrects_prescription_id → prescriptions(id)`; `doctor_profile_id → doctor_profiles(id)`; `patient_id → patients(id)`; `provider_id → providers(id)`
**فهارس:** `prescriptions_appointment_fk`, `prescriptions_appointment_index`, `prescriptions_corrects_fk`, `prescriptions_doctor_fk`, `prescriptions_patient_fk`, `prescriptions_patient_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | لا | MUL |  |
| `patient_id` | char(36) | لا | MUL |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `instructions` | text | نعم |  |  |
| `corrects_prescription_id` | char(36) | نعم | MUL |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `prescription_lines`

**الغرض:** بنود الروشتة

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `prescription_id → prescriptions(id)`
**فهارس:** `prescription_lines_position_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `prescription_id` | char(36) | لا | MUL |  |
| `position` | smallint unsigned | لا |  |  |
| `drug_name` | varchar(200) | لا |  |  |
| `dose` | varchar(120) | نعم |  |  |
| `frequency` | varchar(120) | نعم |  |  |
| `duration` | varchar(120) | نعم |  |  |
| `quantity` | varchar(120) | نعم |  |  |
| `route` | varchar(60) | نعم |  |  |
| `instructions` | varchar(255) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `treatment_plans`

**الغرض:** خطة العلاج

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,branch_id → branches(provider_id,id)`; `doctor_profile_id → doctor_profiles(id)`; `opened_by_user_id → users(id)`; `patient_id → patients(id)`; `provider_id → providers(id)`
**فهارس فريدة:** `treatment_plans_provider_id_id_unique`
**فهارس:** `treatment_plans_branch_foreign`, `treatment_plans_doctor_foreign`, `treatment_plans_doctor_index`, `treatment_plans_opened_by_foreign`, `treatment_plans_patient_foreign`, `treatment_plans_patient_index`
**قيود CHECK:** (status in ('draft','active','completed','cancelled'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `patient_id` | char(36) | لا | MUL |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `branch_id` | char(36) | نعم |  |  |
| `status` | varchar(20) | لا |  | active |
| `opened_by_user_id` | char(36) | نعم | MUL |  |
| `opened_at` | datetime(6) | لا |  |  |
| `notes` | varchar(500) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `treatment_plan_items`

**الغرض:** بنود خطة العلاج (جلسات)

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,plan_id → treatment_plans(provider_id,id)`; `provider_id,provider_service_id → provider_services(provider_id,id)`
**فهارس فريدة:** `treatment_plan_items_provider_id_id_unique`
**فهارس:** `treatment_plan_items_plan_index`, `treatment_plan_items_service_foreign`
**قيود CHECK:** ((price_minor >= 0) and (currency = upper(currency)) and (char_length(currency) = 3)); (status in ('planned','in_progress','completed','cancelled')); (sessions between 1 and 60)

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `plan_id` | char(36) | لا |  |  |
| `provider_service_id` | char(36) | لا |  |  |
| `tooth_area` | varchar(60) | نعم |  |  |
| `price_minor` | bigint | لا |  |  |
| `currency` | char(3) | لا |  | EGP |
| `sessions` | smallint unsigned | لا |  | 1 |
| `status` | varchar(20) | لا |  | planned |
| `sort_order` | int unsigned | لا |  | 0 |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `patient_medical_file_consents`

**الغرض:** موافقات مشاركة الملف الطبي

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `doctor_profile_id → doctor_profiles(id)`; `doctor_user_id → users(id)`; `granted_by_user_id → users(id)`; `patient_id → patients(id)`; `provider_id → providers(id)`
**فهارس:** `patient_medical_consents_doctor_fk`, `patient_medical_consents_doctor_idx`, `patient_medical_consents_doctor_user_fk`, `patient_medical_consents_grantor_fk`, `patient_medical_consents_scope_idx`
**قيود CHECK:** (char_length(trim(purpose)) between 1 and 120); ((revoked_at is null) or (revoked_at >= granted_at))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `patient_id` | char(36) | لا | MUL |  |
| `provider_id` | char(36) | لا | MUL |  |
| `doctor_profile_id` | char(36) | لا | MUL |  |
| `doctor_user_id` | char(36) | لا | MUL |  |
| `granted_by_user_id` | char(36) | لا | MUL |  |
| `purpose` | varchar(120) | لا |  |  |
| `granted_at` | datetime(6) | لا |  |  |
| `revoked_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `patient_medical_file_access_log`

**الغرض:** سجل الوصول للملف الطبي

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `patient_id → patients(id)`; `provider_id → providers(id)`
**فهارس:** `patient_med_file_access_patient_idx`, `patient_medical_file_access_log_actor_user_id_foreign`, `patient_medical_file_access_log_provider_id_foreign`
**قيود CHECK:** (result in ('allowed','denied'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `patient_id` | char(36) | لا | MUL |  |
| `actor_user_id` | char(36) | لا | MUL |  |
| `provider_id` | char(36) | نعم | MUL |  |
| `action` | varchar(32) | لا |  |  |
| `occurred_at` | datetime(6) | لا |  |  |
| `purpose` | varchar(120) | نعم |  |  |
| `result` | varchar(12) | لا |  | allowed |

## المدفوعات والتحصيل

### `payment_obligations`

**الغرض:** المبلغ المستحق على الزيارة وسياسة التحصيل

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id,appointment_id → appointments(provider_id,id)`; `provider_id,plan_item_id → treatment_plan_items(provider_id,id)`
**فهارس فريدة:** `payment_obligations_appointment_unique`, `payment_obligations_plan_item_unique`, `payment_obligations_provider_id_id_unique`
**فهارس:** `payment_obligations_plan_item_index`, `payment_obligations_state_index`
**قيود CHECK:** ((appointment_id is null) <> (plan_item_id is null)); (payment_method in ('cash','online')); (state in ('unpaid','partially_paid','paid','refunded','void'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `appointment_id` | char(36) | نعم |  |  |
| `plan_item_id` | char(36) | نعم |  |  |
| `amount_minor` | bigint | نعم |  |  |
| `currency` | char(3) | لا |  |  |
| `collection_policy` | varchar(20) | لا |  |  |
| `payment_method` | varchar(20) | لا |  | cash |
| `price_minor` | bigint | نعم |  |  |
| `state` | varchar(20) | لا |  | unpaid |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `payment_transactions`

**الغرض:** حركات الدفع/الاسترداد (append-only)

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `provider_id,obligation_id → payment_obligations(provider_id,id)`
**فهارس فريدة:** `payment_transactions_idempotency_unique`, `payment_transactions_provider_id_id_unique`
**فهارس:** `payment_transactions_actor_foreign`, `payment_transactions_obligation_index`
**قيود CHECK:** (type in ('payment','refund')); (amount_minor > 0)

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `obligation_id` | char(36) | لا | MUL |  |
| `type` | varchar(20) | لا |  |  |
| `amount_minor` | bigint | لا |  |  |
| `currency` | char(3) | لا |  |  |
| `method` | varchar(20) | لا |  |  |
| `idempotency_key_hash` | char(64) | نعم |  |  |
| `actor_user_id` | char(36) | نعم | MUL |  |
| `reason` | varchar(255) | نعم |  |  |
| `occurred_at` | datetime(6) | لا |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `payment_obligation_status_history`

**الغرض:** تاريخ تغيّر حالة الاستحقاق

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `actor_user_id → users(id)`; `provider_id,obligation_id → payment_obligations(provider_id,id)`
**فهارس فريدة:** `payment_obligation_history_provider_id_id_unique`
**فهارس:** `payment_obligation_history_actor_foreign`, `payment_obligation_history_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `obligation_id` | char(36) | لا |  |  |
| `from_status` | varchar(30) | نعم |  |  |
| `to_status` | varchar(30) | لا |  |  |
| `reason` | varchar(255) | نعم |  |  |
| `actor_user_id` | char(36) | نعم | MUL |  |
| `actor_role` | varchar(20) | نعم |  |  |
| `occurred_at` | datetime(6) | لا |  |  |
| `correlation_id` | varchar(64) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `online_payment_intents`

**الغرض:** محاولات الدفع الأونلاين

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `created_by_user_id → users(id)`; `provider_id,obligation_id → payment_obligations(provider_id,id)`
**فهارس فريدة:** `online_payment_intents_reference_unique`
**فهارس:** `online_payment_intents_actor_foreign`, `online_payment_intents_external_index`, `online_payment_intents_obligation_index`
**قيود CHECK:** (amount_minor > 0); (status in ('started','succeeded','failed','expired'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `obligation_id` | char(36) | لا |  |  |
| `gateway` | varchar(30) | لا | MUL |  |
| `reference` | varchar(64) | لا | UNI |  |
| `external_reference` | varchar(100) | نعم |  |  |
| `external_transaction_id` | varchar(100) | نعم |  |  |
| `status` | varchar(20) | لا |  | started |
| `review_required_reason` | varchar(60) | نعم |  |  |
| `amount_minor` | bigint | لا |  |  |
| `currency` | char(3) | لا |  |  |
| `checkout_url` | varchar(500) | نعم |  |  |
| `created_by_user_id` | char(36) | نعم | MUL |  |
| `created_at` | datetime(6) | لا |  |  |
| `updated_at` | datetime(6) | نعم |  |  |
| `settled_at` | datetime(6) | نعم |  |  |

### `online_payment_webhook_events`

**الغرض:** أحداث بوابة الدفع الواردة

**المفتاح الأساسي:** `id`
**فهارس فريدة:** `online_payment_webhook_events_gateway_event_kind_unique`
**فهارس:** `online_payment_webhook_events_intent_index`, `online_payment_webhook_events_provider_index`
**قيود CHECK:** (status in ('received','applied','duplicate','rejected','unmatched'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `gateway` | varchar(30) | لا | MUL |  |
| `event_id` | varchar(100) | لا |  |  |
| `kind` | varchar(30) | نعم |  |  |
| `provider_id` | char(36) | نعم | MUL |  |
| `intent_id` | char(36) | نعم | MUL |  |
| `status` | varchar(20) | لا |  |  |
| `amount_minor` | bigint | نعم |  |  |
| `currency` | char(3) | نعم |  |  |
| `payload` | json | نعم |  |  |
| `reason` | varchar(255) | نعم |  |  |
| `received_at` | datetime(6) | لا |  |  |

## الإشعارات والـoutbox

### `outbox_events`

**الغرض:** صندوق الصادر: أحداث تُرسل بعد الالتزام

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس:** `outbox_aggregate_index`, `outbox_failed_index`, `outbox_pending_index`, `outbox_provider_foreign`
**قيود CHECK:** (event_type in ('appointment.booked','appointment.cancelled','appointment.rescheduled','appointment.approved',

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | نعم | MUL |  |
| `event_type` | varchar(60) | لا |  |  |
| `aggregate_type` | varchar(40) | لا | MUL |  |
| `aggregate_id` | char(36) | لا |  |  |
| `payload` | json | لا |  |  |
| `recipients` | json | لا |  |  |
| `occurred_at` | datetime(6) | لا |  |  |
| `available_at` | datetime(6) | لا |  |  |
| `attempts` | smallint unsigned | لا |  | 0 |
| `processed_at` | datetime(6) | نعم | MUL |  |
| `failed_at` | datetime(6) | نعم | MUL |  |
| `last_error` | text | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `notifications`

**الغرض:** الإشعارات داخل التطبيق

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `outbox_event_id → outbox_events(id)`; `provider_id → providers(id)`; `user_id → users(id)`
**فهارس فريدة:** `notifications_user_event_unique`
**فهارس:** `notifications_event_foreign`, `notifications_inbox_index`, `notifications_provider_foreign`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | لا | MUL |  |
| `provider_id` | char(36) | نعم | MUL |  |
| `outbox_event_id` | char(36) | لا | MUL |  |
| `event_type` | varchar(60) | لا |  |  |
| `payload` | json | لا |  |  |
| `read_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `notification_deliveries`

**الغرض:** محاولات تسليم كل إشعار

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس فريدة:** `notification_deliveries_event_user_channel_unique`
**فهارس:** `notification_deliveries_status_index`, `notification_deliveries_user_foreign`
**قيود CHECK:** (status in ('pending','sent','failed','skipped'))

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | نعم |  |  |
| `outbox_event_id` | char(36) | لا | MUL |  |
| `user_id` | char(36) | لا | MUL |  |
| `channel` | varchar(20) | لا |  |  |
| `status` | varchar(20) | لا | MUL | pending |
| `attempts` | smallint unsigned | لا |  | 0 |
| `last_error` | varchar(500) | نعم |  |  |
| `created_at` | datetime(6) | لا |  |  |
| `sent_at` | datetime(6) | نعم |  |  |

### `notification_broadcasts`

**الغرض:** رسائل جماعية

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس:** `notification_broadcasts_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `actor_user_id` | char(36) | نعم |  |  |
| `title` | varchar(160) | لا |  |  |
| `body` | text | لا |  |  |
| `audience` | varchar(30) | لا |  |  |
| `filters` | json | نعم |  |  |
| `recipient_count` | int unsigned | لا |  |  |
| `outbox_event_id` | char(36) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |

### `notification_campaigns`

**الغرض:** حملات إشعار

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `provider_id → providers(id)`
**فهارس:** `notification_campaigns_provider_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `provider_id` | char(36) | لا | MUL |  |
| `type` | varchar(40) | لا |  |  |
| `title` | varchar(120) | لا |  |  |
| `body_ar` | text | لا |  |  |
| `body_en` | text | نعم |  |  |
| `audience` | json | لا |  |  |
| `audience_size` | int unsigned | لا |  | 0 |
| `composed_by_user_id` | char(36) | لا |  |  |
| `status` | varchar(20) | لا |  | draft |
| `sent_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `device_tokens`

**الغرض:** توكنات أجهزة الإشعار

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس فريدة:** `device_tokens_token_unique`
**فهارس:** `device_tokens_user_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | لا | MUL |  |
| `token` | varchar(512) | لا | UNI |  |
| `platform` | varchar(20) | لا |  | android |
| `last_seen_at` | datetime(6) | نعم |  |  |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

### `sms_opt_outs`

**الغرض:** من أوقف رسائل SMS

**المفتاح الأساسي:** `id`
**فهارس فريدة:** `sms_opt_outs_phone_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `phone` | varchar(32) | لا | UNI |  |
| `reason` | varchar(40) | لا |  | stop |
| `created_at` | datetime(6) | نعم |  |  |

### `user_notification_preferences`

**الغرض:** تفضيلات الإشعارات

**المفتاح الأساسي:** `id`
**المفاتيح الخارجية:** `user_id → users(id)`
**فهارس فريدة:** `user_notification_preference_unique`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | char(36) | لا | PRI |  |
| `user_id` | char(36) | لا | MUL |  |
| `category` | varchar(40) | لا |  |  |
| `channel` | varchar(20) | لا |  |  |
| `enabled` | tinyint(1) | لا |  | 1 |
| `created_at` | datetime(6) | نعم |  |  |
| `updated_at` | datetime(6) | نعم |  |  |

## البنية التحتية

### `migrations`

**الغرض:** سجل الـmigrations المطبقة

**المفتاح الأساسي:** `id`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | int unsigned | لا | PRI |  |
| `migration` | varchar(255) | لا |  |  |
| `batch` | int | لا |  |  |

### `jobs`

**الغرض:** مهام الخلفية

**المفتاح الأساسي:** `id`
**فهارس:** `jobs_queue_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | bigint unsigned | لا | PRI |  |
| `queue` | varchar(255) | لا | MUL |  |
| `payload` | longtext | لا |  |  |
| `attempts` | smallint unsigned | لا |  |  |
| `reserved_at` | int unsigned | نعم |  |  |
| `available_at` | int unsigned | لا |  |  |
| `created_at` | int unsigned | لا |  |  |

### `job_batches`

**الغرض:** دفعات المهام

**المفتاح الأساسي:** `id`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | varchar(255) | لا | PRI |  |
| `name` | varchar(255) | لا |  |  |
| `total_jobs` | int | لا |  |  |
| `pending_jobs` | int | لا |  |  |
| `failed_jobs` | int | لا |  |  |
| `failed_job_ids` | longtext | لا |  |  |
| `options` | mediumtext | نعم |  |  |
| `cancelled_at` | int | نعم |  |  |
| `created_at` | int | لا |  |  |
| `finished_at` | int | نعم |  |  |

### `failed_jobs`

**الغرض:** مهام فشلت

**المفتاح الأساسي:** `id`
**فهارس فريدة:** `failed_jobs_uuid_unique`
**فهارس:** `failed_jobs_connection_queue_failed_at_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `id` | bigint unsigned | لا | PRI |  |
| `uuid` | varchar(255) | لا | UNI |  |
| `connection` | varchar(255) | لا | MUL |  |
| `queue` | varchar(255) | لا |  |  |
| `payload` | longtext | لا |  |  |
| `exception` | longtext | لا |  |  |
| `failed_at` | timestamp | لا |  | CURRENT_TIMESTAMP |

### `cache`

**الغرض:** كاش التطبيق

**المفتاح الأساسي:** `key`
**فهارس:** `cache_expiration_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `key` | varchar(255) | لا | PRI |  |
| `value` | mediumtext | لا |  |  |
| `expiration` | bigint | لا | MUL |  |

### `cache_locks`

**الغرض:** أقفال الكاش

**المفتاح الأساسي:** `key`
**فهارس:** `cache_locks_expiration_index`

| العمود | النوع | NULL | المفتاح | الافتراضي |
|---|---|---|---|---|
| `key` | varchar(255) | لا | PRI |  |
| `owner` | varchar(255) | لا |  |  |
| `expiration` | bigint | لا | MUL |  |

## مقارنة بالتصميم المقترح في PR #1

### موجود فعلاً ومذكور في المقترح

- `payment_obligations` ✅
- `payment_transactions` ✅
- `appointment_slots` ✅
- `appointment_reservations` ✅
- `doctor_service_branches` ✅
- `doctor_schedules` ✅
- `provider_role_assignments` ✅
- `provider_memberships` ✅
- `medical_records` ✅
- `outbox_events` ✅

### مقترح في PR #1 ومش موجود في القاعدة

- `payment_attempts` — غير موجود
- `financial_journals` — غير موجود
- `financial_journal_lines` — غير موجود
- `financial_accounts` — غير موجود
- `commission_agreements` — غير موجود
- `commission_agreement_versions` — غير موجود
- `commission_assessments` — غير موجود
- `commission_receivables` — غير موجود
- `commission_invoices` — غير موجود
- `commission_payments` — غير موجود
- `provider_merchant_accounts` — غير موجود
- `provider_settlements` — غير موجود
- `provider_payouts` — غير موجود

### موجود فعلاً ومش في المقترح (أو باسم مختلف)

- `online_payment_intents`
- `online_payment_webhook_events`
- `payment_obligation_status_history`
- `appointment_day_notices`
- `appointment_checkin_codes`
- `booking_idempotency_records`
- `patient_login_codes`
- `provider_display_tokens`
- `notification_deliveries`
- `notification_campaigns`
- `notification_broadcasts`
- `provider_audit_log`
- `doctor_schedule_guards`
- `price_offers`
- `submission_tokens`

### فروق في الحقول داخل جدول موجود

- `payment_obligations` الحالي: `amount_minor, currency, collection_policy, payment_method, price_minor, state, plan_item_id` — **مفيش snapshot للعمولة** ولا حقول العمولة اللي المقترح بيطلبها.
- `payment_transactions` الحالي append-only بأنواع `payment/refund` — المقترح بيوسّعه لـ capture/refund/reversal/chargeback/fee، وده فرق في المدى مش في المبدأ.

## ملاحظات (مش إصلاحات)

- **مفيش دفتر قيد مزدوج** في القاعدة: المحاسبة قائمة على `payment_transactions` كسجل حركات، لا على قيود متوازنة.
- **مفيش كيان عمولة/تسوية/تحويل للمنصة** إطلاقًا: كل التحصيل داخل المركز.
- `information_schema` بيرجّع صفوف تقديرية (`TABLE_ROWS`)؛ الأرقام في الـERD تقديرية.
- القاعدة تحتوي `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` — بنية لارافيل القياسية، مش كيان عمل.
