# مصفوفة اكتمال الوظائف — Web / Mobile / API

حالة كل وحدة بعد جولة التوحيد والربط. العمود «الاختبار» يعني ما نُفّذ فعلًا:
- **API** — اختبارات Laravel تغطي المسار.
- **HTTP** — الصفحة والـ Endpoint استجابا 200 عبر الويب الحقيقي.
- **بناء** — يمر TypeScript/البناء فقط، دون تجربة نقر.
- **يدوي** — يحتاج تجربة على جهازك.

## الحساب والإعداد

| الصفحة | الوظيفة | الواجهة | API | الربط | الاختبار | النواقص |
| --- | --- | --- | --- | --- | --- | --- |
| `/setup` | إنشاء أول مدير | مكتملة | `POST setup/admin` | نعم | API + HTTP | — |
| `/setup` | إغلاق الباب بعد أول حساب | مكتملة | `403 setup_complete` | نعم | API | — |
| `/verify-phone` | إرسال رمز وتأكيده | مكتملة | `auth/me/phone/code`, `/verify` | نعم | API + HTTP | — |
| `/start` | إنشاء المركز والعضوية | مكتملة | `POST providers` | نعم | API + HTTP | — |
| `/` | تسجيل الدخول | مكتملة | `auth/login` عبر `/api/session` | نعم | API + HTTP | — |
| `/onboarding` | أول دخول لحساب أنشأه المدير | مكتملة | `auth/onboarding/*` | نعم | API | — |
| `/app/account` | الاسم والصورة | مكتملة | `auth/me`, `auth/me/photo` | نعم | بناء | — |
| `/app/notifications` | صندوق الإشعارات | مكتملة | `me/notifications*` | نعم | بناء | — |

## المركز والفريق

| الصفحة | الوظيفة | الواجهة | API | الربط | الاختبار | النواقص |
| --- | --- | --- | --- | --- | --- | --- |
| `/app/settings` | بيانات المركز والشعار | مكتملة | `providers/{id}`, `/logo` | نعم | بناء | — |
| `/app/settings` | الفروع: إضافة وتعديل وتوقيف | مكتملة | `providers/{id}/branches*` | نعم | API | — |
| `/app/team` | قائمة الفريق والبحث والتصفية | مكتملة | `providers/{id}/members` | نعم | API | — |
| `/app/team` | إضافة عضو بكلمة مرور أولية | مكتملة | `POST members` | نعم | API | لا يُرسل بريد دعوة؛ تُسلَّم البيانات يدويًا |
| `/app/team` | تعديل الدور والصلاحيات | مكتملة | `PATCH members/{id}` | نعم | API | — |
| `/app/team` | تفعيل/توقيف عضو | مكتملة | `members/{id}/suspend|activate` | نعم | API | — |
| `/app/team` | **إعادة تعيين كلمة المرور** | مكتملة (أُعيدت هذه الجولة) | `members/{id}/reset-password` | نعم | بناء | تعرض كلمة مؤقتة مرة واحدة |
| `/app/team` | صلاحيات الوظائف كاملة | مكتملة | `roles`, `roles/{post}/capabilities` | نعم | API | — |
| `/onboarding` | إجبار تغيير الكلمة المؤقتة | مكتملة | `password.fresh` + `auth/onboarding/password` | نعم | API | — |

## الأطباء والتخصصات والخدمات

| الصفحة | الوظيفة | الواجهة | API | الربط | الاختبار | النواقص |
| --- | --- | --- | --- | --- | --- | --- |
| `/app/specialties` | قائمة كاملة بالتخصصات وعدد أطبائها | مكتملة (جديدة) | `GET providers/{id}/specialties` | نعم | API + HTTP | — |
| `/app/specialties` | إضافة تخصص | مكتملة | `POST .../specialties` | نعم | API | — |
| `/app/specialties` | تعديل الاسم | مكتملة | `PATCH .../specialties/{id}` | نعم | API | — |
| `/app/specialties` | تفعيل/توقيف | مكتملة | `PATCH` بـ`is_active` | نعم | API | — |
| `/app/specialties` | حذف بقواعد سلامة | مكتملة | `DELETE .../{id}` | نعم | API | يُرفض الحذف إذا تحته أطباء (`422 specialty_in_use`) |
| `/app/doctors` | قائمة الأطباء وتخصصاتهم | مكتملة | `providers/{id}/catalogue` | نعم | API + HTTP | — |
| `/app/doctors` | إضافة طبيب مع حساب وخدمات وصورة | مكتملة | `members`, `offerings`, `photo` | نعم | API | — |
| `/app/doctors` | تعديل الطبيب وأسبوعه | مكتملة | `members/{id}`, `availability` | نعم | API | — |
| `/app/services` | الخدمات والأسعار والفئات | مكتملة | `services`, `offerings`, `service-categories` | نعم | API | — |

## العمل اليومي

| الصفحة | الوظيفة | الواجهة | API | الربط | الاختبار | النواقص |
| --- | --- | --- | --- | --- | --- | --- |
| `/app` | لوحة اليوم والإحصاءات | مكتملة | `providers/{id}/appointments`, `reports/*` | نعم | بناء | لوحة الطبيب تطلب تقارير لا يملكها فتأتي 403 في console (سلوك مصمم، بلا واجهة خطأ) |
| `/app/book` | حجز موعد لمريض | مكتملة | `marketplace/*`, `appointments` | نعم | API | — |
| `/app/calls` | مكالمات الكول سنتر والاستلام والتأكيد | مكتملة | `claim`, `confirm-booking`, `not-confirmed` | نعم | API | — |
| `/app/desk` | الاستقبال وتسجيل الحضور والتحصيل | مكتملة | `transition`, `obligation`, `payments` | نعم | API | — |
| `/app/appointments` | المواعيد وإعادة الجدولة والإلغاء | مكتملة | `appointments/{id}/reschedule|cancel` | نعم | API | — |
| `/app/patients` | المرضى وإنشاء مريض جديد | مكتملة | `providers/{id}/patients*` | نعم | API | — |
| `/app/records` | السجلات الطبية | مكتملة | `medical-record`, `orders` | نعم | API | إدخال السريري يحتاج فتح بوابة G-05 |
| `/app/patients/[id]/medical-file` | الملف الطبي الكامل والمرفقات | مكتملة | `medical-file`, `attachments` | نعم | API | يحتاج migrations `000075/76/77` |
| `/app/schedule` | أسبوع الطبيب والإجازات | مكتملة | `availability`, `leaves`, `slots` | نعم | API | — |
| `/app/finance` | التحصيل والمدفوعات والإيصالات | مكتملة | `payments`, `refunds`, `receipt` | نعم | API | الدفع الإلكتروني يحتاج بوابة G-01 |
| `/app/reports` | التقارير والتصدير | مكتملة | `reports/appointments|revenue|rates|export` | نعم | API | — |

## المنصة

| الصفحة | الوظيفة | الواجهة | API | الربط | الاختبار | النواقص |
| --- | --- | --- | --- | --- | --- | --- |
| `/platform` | نظرة عامة | مكتملة | `platform/providers` | نعم | بناء | — |
| `/platform/providers` | قائمة المراكز وتغيير الحالة | مكتملة | `providers/{id}/status` | نعم | API | — |
| `/platform/activations` | طلبات الانضمام | مكتملة | `platform/providers` | نعم | بناء | لا مسار موافقة منفصل: الحالة تُغيّر من قائمة المراكز |
| `/platform/audit` | سجل التدقيق | مكتملة | `platform/audit-log` | نعم | API | — |
| `/platform/settings` | بوابات الإطلاق | مكتملة (قراءة) | `platform/settings` | نعم | API | التغيير من إعدادات النشر لا من الشاشة |

## الموبايل

| الشاشة | الوظيفة | الواجهة | API | الربط | الاختبار | النواقص |
| --- | --- | --- | --- | --- | --- | --- |
| الدخول والتسجيل | رقم + رمز، وكلمة مرور | مكتملة | `auth/patient/*` | نعم | اختبارات Flutter | لم يُجرَّب على محاكي في بيئة البناء |
| السوق والبحث | مراكز وتخصصات وأطباء | مكتملة | `marketplace/*` | نعم | اختبارات Flutter | — |
| الحجز | خدمة، طبيب، فرع، وقت، تأكيد | مكتملة | `offerings/{id}/availability`, `appointments` | نعم | اختبارات Flutter | — |
| حجوزاتي | القائمة والتفاصيل والإلغاء | مكتملة | `me/appointments*` | نعم | اختبارات Flutter | — |
| الملف الطبي | السجل والأوامر والمرفقات | مكتملة | `me/medical-file`, `medical-record` | نعم | اختبارات Flutter | — |
| الخطة والروشتات | خطة العلاج | مكتملة | `me/treatment-plans` | نعم | اختبارات Flutter | — |
| الحساب والإشعارات | الصورة والبيانات والإشعارات | مكتملة | `patient/profile`, `me/notifications` | نعم | اختبارات Flutter | — |
| شاشات الطبيب/الإدارة | — | غير موجودة في التطبيق | — | — | — | تُفتح من الويب؛ التطبيق يعرض «ويب فقط» لدور الطبيب |

## قائمة الـ API المرتبطة فعليًا

**عام:** `GET setup/status`، `GET branding`، `GET centres/{code}`، `GET providers/{id}/logo`، `GET doctors/{id}/photo`، `GET services/{id}/photo`

**الهوية:** `POST setup/admin`، `auth/login`، `auth/token`، `auth/logout`، `auth/me` (+PATCH, photo, phone/code, phone/verify، preferences)، `auth/password`، `auth/patient/code|verify|register|register/verify|login|photo`، `auth/onboarding/code|verify|phone|password`

**المراكز:** `POST providers`، `GET providers/{id}`، `PATCH providers/{id}`، `POST providers/{id}/status`، `me/memberships`، `providers/{id}/branches*`، `service-categories*`

**الفريق:** `providers/{id}/members` (+PATCH, suspend, activate, reset-password)، `roles`، `roles/{post}/capabilities`، `members/{id}/photo`

**الكتالوج:** `catalogue`، `services*`، `offerings*`، `specialties` (+PATCH/DELETE)، `doctors/{id}/availability`، `slots`، `leaves`، `schedule`، `doctors/{id}/photo`، `services/{id}/photo`

**المواعيد:** `providers/{id}/appointments` (+revision, show, claim, confirm-booking, not-confirmed, transition, check-in-code)، `obligation`، `payments`، `refunds`، `void`، `receipt`، `medical-record`، `orders`، `attachments`، `appointments` (book, reschedule, cancel)

**المرضى:** `providers/{id}/patients` (+show, store, link/preview, link)، `medical-file`، `me/patient`، `me/medical-file` (+profile, consents)، `me/treatment-plans`

**التقارير:** `reports/appointments`، `reports/revenue`، `reports/rates`، `reports/{report}/export`، `audit-log`، `platform/audit-log`، `platform/providers`، `platform/settings`

**الإشعارات:** `me/notifications`، `read`، `read-all`، `auth/me/notifications/preferences`

## النواقص المعروفة

1. الموبايل لم يُشغَّل على محاكي داخل بيئة البناء هذه؛ التحقق النهائي عليك على جهازك.
2. 6 اختبارات Golden للموبايل تفشل بفروق بكسل أقل من 0.1% على إصدار Flutter هنا.
3. 3 اختبارات Laravel للصور تحتاج GD بدعم JPEG، وغير متوفر في بيئة البناء.
4. لا بريد دعوات للفريق: بيانات الدخول تُسلَّم يدويًا بعد الإنشاء أو إعادة التعيين.
5. الدفع الإلكتروني معطّل ما لم تُفتح بوابة G-01 وتُضبط مفاتيح المزوّد.
6. لوحة الطبيب تطلق طلبات تقارير لا يملك صلاحيتها؛ مصدر ضجيج في console بلا أثر على الشاشة.
7. الإنتاج يحتاج تطبيق migrations `2026_12_22_000075/76/77` قبل أن يعمل الملف الطبي هناك.
