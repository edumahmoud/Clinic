# تشغيل ClinicFlow محليًا — Backend و Web و Mobile

هذا الدليل يوصلك من نسخة مسحوبة من GitHub إلى الأجزاء الثلاثة تعمل على جهازك،
متصلة ببعضها وبقاعدة بيانات MySQL 8.4 محلية.

المشروع ثلاثة أجزاء:

| الجزء | المجلد | التقنية | المنفذ المحلي |
| --- | --- | --- | --- |
| الـ API | جذر المستودع | Laravel 12 على PHP 8.4 | 8000 |
| الويب | `ui/` | Next.js 16 | 3000 |
| الموبايل | `mobile/` | Flutter | — (جهاز أو محاكي) |

كل عنوان اتصال مكتوب في مكان واحد فقط: ملفات البيئة. لا يوجد عنوان إنتاج
مثبّت داخل الكود.

---

## 1) المتطلبات

- PHP 8.4 مع الإضافات: `pdo_mysql`, `mbstring`, `openssl`, `gd` (مع دعم JPEG)، `zip`.
- Composer 2.
- MySQL 8.4 (InnoDB). MariaDB وMySQL 5.7 غير مدعومين.
- Node.js 20 أو أحدث وnpm.
- Flutter 3.50 أو أحدث، وAndroid SDK مع محاكي أو جهاز.

---

## 2) البرنامج الخلفي (Laravel API)

```bash
git clone https://github.com/edumahmoud/Clinic.git
cd Clinic

composer install
cp .env.example .env
php artisan key:generate
```

أنشئ قاعدة البيانات والمستخدم (أو استخدم مستخدمًا موجودًا وعدّل `.env`):

```sql
CREATE DATABASE clinicflow CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE clinicflow_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'clinicflow'@'127.0.0.1' IDENTIFIED BY '';
GRANT ALL PRIVILEGES ON clinicflow.* TO 'clinicflow'@'127.0.0.1';
GRANT ALL PRIVILEGES ON clinicflow_test.* TO 'clinicflow'@'127.0.0.1';
FLUSH PRIVILEGES;
```

عدّل في `.env` قيم `DB_USERNAME` و`DB_PASSWORD` إن لزم. ثم:

```bash
php artisan migrate --seed
```

للتشغيل على المحاكي والموبايل الفعلي، اربط الخادم بكل الواجهات لا بـ127.0.0.1 وحده:

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

فحص سريع:

```bash
curl http://127.0.0.1:8000/api/v1/setup/status      # {"needs_setup":true} على قاعدة فارغة
```

### رموز الدخول بلا مزوّد رسائل

على جهازك لا يوجد واتساب. لتسجيل الدخول برمز، أضف في `.env`:

```
PATIENT_LOGIN_DEMO=true
PATIENT_LOGIN_DEMO_PHONES=+201001234567
```

عندئذٍ يُرجع طلب الرمز `demo_code` في جسم الرد لتلك الأرقام وحدها. الويب يعرض
الرمز في شاشة التحقق، والتطبيق يعرضه أيضًا. هذا الوضع للتطوير فقط.

> ملاحظة: مع `PATIENT_LOGIN_DEMO=true` وبلا مزوّد، تردّ الطلبات بـ`502` مع
> `demo_code`. هذا ليس فشلًا: الواجهة تقرأ الرمز وتكمل. في الإنتاج بلا مزوّد
> تردّ `502` بلا رمز، وهي رسالة صحيحة للمستخدم.

---

## 3) الويب (Next.js)

```bash
cd ui
npm install
cp .env.example .env.local
npm run dev
```

`.env.local` يحتاج سطرًا واحدًا أساسيًا:

```
API_BASE_URL=http://127.0.0.1:8000
DEV_ORIGIN=
```

- `API_BASE_URL` هو الـ API الوحيد الذي يتكلم معه الويب. المتصفح لا يتصل به
  مباشرة: `next.config.ts` يعيد كتابة `/api/v1` إليه، و`/api/proxy/*` يضيف
  كوكي الجلسة كـ Bearer على السيرفر.
- `DEV_ORIGIN` لأسماء مضيفين إضافية (نفق، معاينة). اتركه فارغًا محليًا.

افتح <http://127.0.0.1:3000>. على قاعدة فارغة يفتح `/setup` تلقائيًا.

### أول تشغيل

1. `/setup` — أنشئ حساب المدير (كلمة المرور 12 حرفًا على الأقل).
2. `/verify-phone` — أكّد رقمك. مع وضع العرض يظهر الرمز على الشاشة.
3. `/start` — أنشئ المركز. تصبح مديره، والمركز يظهر في `/app`.
4. من `/app/settings` أضف فرعًا، ومن `/app/services` أضف خدمة وسعرًا.
5. من `/app/specialties` أضف التخصصات، ثم من `/app/doctors` أضف طبيبًا وخدمته.
6. من `/app/team` أضف موظفًا. زر «إعادة تعيين كلمة المرور» يعرض كلمة مؤقتة
   مرة واحدة، ويُطلب من العضو تغييرها عند أول دخول.

---

## 4) الموبايل (Flutter)

```bash
cd mobile
flutter pub get
```

قيم الاتصال تُمرَّر وقت البناء من ملفات `mobile/env/`:

| البيئة | الأمر | العنوان |
| --- | --- | --- |
| محاكي Android | `flutter run --dart-define-from-file=env/dev.json` | `http://10.0.2.2:8000/api/v1` |
| جهاز على نفس الشبكة | `flutter run --dart-define-from-file=env/device.json` | `http://<IP-اللابتوب>:8000/api/v1` |
| إنتاج | `flutter build apk --dart-define-from-file=env/production.json` | عنوان الإنتاج |

قواعد مهمة:

- `10.0.2.2` هو اللابتوب كما يراه محاكي Android. `localhost` داخل المحاكي هو
  المحاكي نفسه، فلا يستخدمه التطبيق أبدًا.
- للموبايل الفعلي: انسخ `env/device.json.example` إلى `env/device.json` وضع فيه
  عنوان اللابتوب على الشبكة (`ipconfig` / `ifconfig`). الملف مستثنى من Git.
- شغّل الـ API على `0.0.0.0` واسمح للمنفذ 8000 في جدار الحماية.
- بناء debug وprofile يسمح بـhttp على أندرويد؛ بناء release لا يسمح، ويستخدم
  https فقط. القيم الافتراضية: debug → عنوان المحاكي، release → الإنتاج.

بلا أي `--dart-define` يعمل `flutter run` على المحاكي مباشرة.

---

## 5) جدول العناوين

| من | إلى | العنوان |
| --- | --- | --- |
| المتصفح | الويب | `http://127.0.0.1:3000` |
| الويب (سيرفر Next) | API | `http://127.0.0.1:8000` من `API_BASE_URL` |
| محاكي Android | API | `http://10.0.2.2:8000/api/v1` |
| موبايل فعلي | API | `http://<IP-اللابتوب>:8000/api/v1` |
| موبايل فعلي | الويب | `http://<IP-اللابتوب>:3000` (`WEB_APP_URL`) |

---

## 6) الاختبارات

```bash
# API — يحتاج قاعدة clinicflow_test
php artisan test

# الويب
cd ui
npx tsc --noEmit
npm test
npm run build

# الموبايل
cd mobile
flutter analyze --no-fatal-infos
flutter test
flutter build apk --release --dart-define-from-file=env/production.json
```

اختبار الاتصال الفعلي بين الويب والـ API (بدل الاكتفاء باختبارات الوحدة):

```bash
# الجلسة تُحفظ في الكوكي
curl -c /tmp/jar -X POST http://127.0.0.1:3000/api/session \
  -H 'Content-Type: application/json' \
  -d '{"email":"manager@example.test","password":"..."}'

# قراءة عبر نفس الـ Proxy الذي تستخدمه الصفحات
curl -b /tmp/jar http://127.0.0.1:3000/api/proxy/me/memberships
```

---

## 7) مشاكل شائعة

| العرض | السبب | الحل |
| --- | --- | --- |
| `/setup` يعيد التوجيه إلى `/` | القاعدة فيها حساب بالفعل | هذا هو السلوك الصحيح. سجّل الدخول، أو استخدم قاعدة جديدة |
| الموبايل: `Connection refused` | الـ API على 127.0.0.1 فقط | `php artisan serve --host=0.0.0.0` |
| الموبايل: `Cleartext HTTP not permitted` | بناء release على http | استخدم بناء debug، أو https |
| الويب: صفحة تبقى «جارٍ التحميل» | `API_BASE_URL` خطأ أو الـ API متوقف | راجع `.env.local` وسجل الطرفية |
| `419` أو خطأ CSRF | طلب من أصل آخر | استخدم `DEV_ORIGIN` للمضيف الإضافي |
| فشل migration: `1419 ... SUPER privilege` | إنشاء دوال في MySQL | `SET GLOBAL log_bin_trust_function_creators = 1;` |

---

## 8) ما تحقق منه فعلًا على هذه النسخة

- `php artisan migrate` من قاعدة فارغة: نجح بكل الملفات حتى `2026_12_22_000077`.
- `php artisan test`: 694 ناجحًا، و3 حالات فشل بيئية في هذا الجهاز فقط لأن
  إضافة GD هنا بلا دعم JPEG (وهي اختيارية في اختبارات الصور).
- `npx tsc --noEmit`: نجح. `npm test`: 61 ناجحًا. `npm run build`: نجح.
- `flutter analyze`: بلا أخطاء ولا تحذيرات. `flutter test`: 279 ناجحًا، 1 متجاوز،
  و6 اختبارات Golden تفشل بفروق أقل من 0.1% في البكسل بسبب إصدار Flutter
  المختلف على هذا الجهاز.
- اتصال حقيقي: تسجيل الدخول عبر `/api/session`، ثم قراءة
  `/api/proxy/me/memberships` و`/providers/{id}/specialties` عبر الويب،
  وصفحات `/app/specialties` و`/app/doctors` ترد 200.
- لم يُشغَّل التطبيق على محاكي في بيئة البناء هذه (لا محاكي)، فاختبار
  الموبايل ضد الـ API المحلي ينتظر تشغيله على جهازك.
