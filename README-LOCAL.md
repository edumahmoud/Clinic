# تشغيل ClinicFlow على جهازك (ويندوز، من غير Docker)

الدليل ده بيوصلك لسايت شغال على جهازك، وفيه مركز واحد جاهز تستخدمه من أول لحظة:
**مركز إتقان لطب الأسنان** — فرع واحد، دكتورين، خدمتين (كشف ومتابعة)، أسبوع عمل كامل بمواعيده،
وثلاث زيارات النهاردة عشان شاشة الاستقبال تبقى فيها حاجة.

مش محتاج Docker ولا WSL. برنامجين بس، والاتنين مجانيين.

---

## 1) نزّل البرنامجين

### Laravel Herd (فيه PHP 8.4 و Composer)

- التحميل: <https://herd.laravel.com/download/latest/windows>
- سطّبه بصلاحيات أدمن (المسطّب محتاج يضيف خدمة HerdHelper).
- أول ما يفتح بيعمل onboarding وينزّل نسخة PHP و Node.
- بعد التسطيب افتح **تيرمنال جديد** (مش اللي كان مفتوح) واتأكد:

```powershell
php -v
composer --version
```

لازم تشوف PHP 8.4 أو أحدث. لو النسخة أقل:

```powershell
herd php:install 8.4
herd use 8.4
```

### MySQL 8.4

- التحميل: <https://dev.mysql.com/downloads/installer/>
- في المسطّب اختار **Custom** (أو Server only) واختار **MySQL Server 8.4**، وسيب البورت **3306**.
- سيب خيار **Configure MySQL Server as a Windows Service** مفعّل، واسم الخدمة هيكون `MySQL84`.
- اكتب باسورد لـ`root` واحفظه — هتحتاجه في الخطوة الجاية.
- اتأكد إن الخدمة شغالة:

```powershell
Get-Service MySQL84
```

لازم تكون `Running`. لو واقفة: `Start-Service MySQL84` (من تيرمنال أدمن) أو من `services.msc`.

> التطبيق محتاج MySQL **8.4** بالتحديد. MariaDB أو MySQL 5.7 مش هتشتغل.

---

## 2) نزّل الكود

```powershell
git clone https://github.com/edumahmoud/Clinic.git
cd Clinic
git switch design/web-mockups
```

---

## 3) سطر واحد يجهّز كل حاجة

```powershell
.\setup-local.ps1 -DbPassword "باسورد-root"
```

لو PowerShell رفض يشغل السكربت (سياسة التنفيذ):

```powershell
powershell -ExecutionPolicy Bypass -File .\setup-local.ps1 -DbPassword "باسورد-root"
```

السكربت بيعمل 7 خطوات بالترتيب، وبيقف ويقولك السبب لو أي خطوة فشلت:

1. يتأكد إن `php` (8.4+) و `composer` موجودين، وإن إضافات PHP المطلوبة متفعّلة.
2. `composer install`.
3. ينسخ `.env.local.example` إلى `.env` (لو `.env` موجود، بيحدّث بيانات الداتابيز فيه بس).
4. يولّد `APP_KEY` لو فاضي.
5. ينشئ قاعدتي البيانات `clinicflow` و `clinicflow_test` بالـcollation الصح.
6. `php artisan migrate` ثم `php artisan db:seed` (مركز إتقان لطب الأسنان وحسابات الدخول)،
   وبعدها يقرأ رقم المركز من الداتابيز ويكتبه في `CLINIC_PROVIDER_ID` جوه `.env`.
7. يفتح السايت: `herd link` لو Herd موجود، وإلا `php artisan serve`.

خيارات إضافية لو احتجتها:

| الخيار | الافتراضي | إمتى تستخدمه |
| --- | --- | --- |
| `-DbHost` / `-DbPort` | `127.0.0.1` / `3306` | لو غيّرت مكان أو بورت MySQL |
| `-DbUser` / `-DbPassword` | `root` / فاضي | لو عندك يوزر مخصص |
| `-DbName` / `-TestDbName` | `clinicflow` / `clinicflow_test` | لو عايز أسماء تانية |
| `-AppPort` | `8000` | لو البورت مشغول |
| `-SkipSeed` | — | لو عايز الجداول من غير بيانات |
| `-NoServe` | — | لو مش عايزه يفتح السيرفر في الآخر |

---

## 4) افتح التطبيق

- مع Herd: <http://clinic.test/login>
- من غير Herd: <http://localhost:8000/login>

شاشات مهمة:

| الشاشة | الرابط |
| --- | --- |
| تسجيل دخول الموظفين والدكاترة والمدير | `/login` |
| تسجيل دخول المرضى (رقم + كود) | `/patient/login` |
| مساحة العمل بعد الدخول | `/app` |

**المركز الواحد:** التطبيق بيفتح على المركز المكتوب في `CLINIC_PROVIDER_ID`، ومفيش قايمة
عيادات ولا اختيار مزوّد. السكربت بيكتب الرقم ده لوحده بعد السيد؛ لو مسحته أو سبته فاضي،
مساحة العمل بترجع تعرض قايمة العيادات بدل ما تفتح على المركز.

الوجهة بعد الدخول بتتحدد من الدور (`app/Support/CurrentClinic.php`):
المدير بيروح على إعدادات العيادة، موظف الاستقبال على شاشة اليوم، والدكتور على شاشته،
والمريض على زياراته.

---

## 5) بيانات الدخول التجريبية

كل حسابات الموظفين والدكاترة بباسورد واحد: `ClinicFlow!2026`
(أو اللي تحطه في `CLINIC_SEED_PASSWORD` في `.env` قبل السيد).

| الدور | البريد |
| --- | --- |
| مدير العيادة | `manager@clinicflow.test` |
| موظف الحجز (الاستقبال) | `reception@clinicflow.test` |
| د. سارة عبد الرحمن | `doctor1@clinicflow.test` |
| د. كريم منصور | `doctor2@clinicflow.test` |

> أول دخول لحساب موظف أو دكتور بيطلب تغيير الباسورد. ده مقصود: الباسورد اللي السيد
> كتبه مش باسورد حد، فلازم صاحبه يغيّره أول مرة. غيّره وادخل عادي.

المرضى بيدخلوا من `/patient/login` بالرقم والكود (الكود بيظهر على الشاشة لأن
`PATIENT_LOGIN_DEMO=true`)، أو بالباسورد من تطبيق الموبايل:

| المريض | الرقم | الباسورد |
| --- | --- | --- |
| منى فؤاد | `01000000201` | `ClinicFlow!2026` |
| أحمد سمير | `01000000202` | `ClinicFlow!2026` |
| هدى كامل | `01000000203` | `ClinicFlow!2026` |

فيه كمان حساب مدير منصة (`admin@clinicflow.local` / `ClinicFlow2026!`) بيتعمل مع السيد،
مش محتاجه للعيادة نفسها.

الأرقام دي أرقام ديمو مش بتاعة حد، وهي نفسها المسجّلة في `PATIENT_LOGIN_DEMO_PHONES`.
أي رقم تاني مش بيرجعله كود.

---

## 6) تطبيق الموبايل (Flutter)

التطبيق مش في نفس الفرع: مكانه `mobile/` على فرع `feat/mobile-flutter`.

```powershell
git fetch origin feat/mobile-flutter
git switch feat/mobile-flutter
cd mobile
flutter pub get
```

### على المحاكي (Android Emulator)

`10.0.2.2` هو عنوان جهازك من جوه المحاكي:

```powershell
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

### على موبايل حقيقي على نفس شبكة الواي فاي

هات IP الجهاز:

```powershell
ipconfig
```

وخد `IPv4 Address` بتاع الشبكة (شكلها زي `192.168.1.20`)، وبعدها:

```powershell
flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000/api/v1
```

مهم في الحالة دي:

- شغّل السيرفر على الشبكة مش على `localhost` بس:

  ```powershell
  php artisan serve --host=0.0.0.0 --port=8000
  ```

- أول مرة Windows هيسأل عن الفايروول — اسمح لـPHP على الشبكات الخاصة.

### الدخول في التطبيق

شاشة الدخول في التطبيق بالإيميل والباسورد، فاستخدم إيميل مريض من الجدول فوق
(مثال: `patient1@clinicflow.test` / `ClinicFlow!2026`). شاشة الدخول بالكود لسه مش مبنية
في التطبيق.

الـ`CLINIC_PROVIDER_ID` بيخص واجهة الويب؛ التطبيق بيسأل الـAPI على طول.

---

## 7) حل المشاكل

**`php` أو `composer` مش موجود**
Herd لسه ما خلّصش التسطيب، أو التيرمنال قديم. افتح تيرمنال جديد. لو لسه، شغّل Herd مرة واحدة وشوف تبويب PHP.

**`composer install` بيقول extension ناقص**
Herd → تبويب PHP → Extensions، فعّل الناقص (المطلوب: `pdo_mysql, intl, mbstring, sodium, bcmath, ctype, curl, dom, fileinfo, tokenizer, xml, openssl`)، وبعدها شغّل السكربت تاني.

**بورت 80 مشغول (Herd)**
غالبًا IIS أو Apache تاني شغال. شوف مين واخده:

```powershell
netstat -ano | findstr :80
```

ولو مش عايز تلمسه، استخدم `php artisan serve --port=8000`.

**`mysql` مش شغال كخدمة**
`Get-Service MySQL84` — لو `Stopped`: `Start-Service MySQL84` من تيرمنال أدمن.
لو الخدمة مش موجودة أصلًا، المسطّب ما كملش خطوة "Configure MySQL Server as a Windows Service"؛
شغّل MySQL Installer → Reconfigure.

**`Access denied for user 'root'@'localhost'`**
الباسورد اللي دخلته غلط. أعد السكربت بالباسورد الصح، أو عدّل `DB_PASSWORD` في `.env` وشغّل:

```powershell
php artisan migrate --seed
```

**`No application encryption key has been specified`**
`php artisan key:generate` وبعدها أعد تشغيل السيرفر.

**`migrate` فشل في أول تشغيل**
اتأكد إن نسخة MySQL 8.4، وإن المستخدم اللي في `.env` عنده صلاحية إنشاء triggers
(لو مش root، ادهوله: `GRANT ALL PRIVILEGES ON clinicflow.* TO 'user'@'localhost';`).

**مساحة العمل بتعرض قايمة عيادات بدل ما تفتح على العيادة**
`CLINIC_PROVIDER_ID` فاضي أو مش رقم مركز موجود. هاته من الداتابيز وحطه في `.env`:

```powershell
php artisan tinker --execute "echo DB::table('providers')->orderBy('created_at')->value('id');"
php artisan config:clear
```

**البورت 8000 مشغول**

```powershell
.\setup-local.ps1 -DbPassword "..." -AppPort 8010
```

**كود المريض مش بيظهر**
اتأكد إن `PATIENT_LOGIN_DEMO=true` والرقم مكتوب في `PATIENT_LOGIN_DEMO_PHONES` في `.env`،
وبعدها `php artisan config:clear`.

**عايز تبدأ من الأول**

```powershell
php artisan migrate:fresh --seed
```

**صفحة 500 أو بيضاء**
`storage\logs\laravel.log` — آخر خطأ مكتوب فيه بالتفصيل.

---

## 8) Docker (اختياري، لسه متجربش)

فيه مسار Docker في الريبو (`docker-compose.yml` + `docker/local.Dockerfile`) لو حبيت ترجعله بعدين:

```powershell
docker compose up -d
```

بعدها <http://localhost:8080>. الملفات دي مكتوبة ومراجعة لكن **ما اتجربتش على ويندوز**،
فلو هتستخدمها جرّبها الأول.

---

## 9) حاجات تستاهل تعرفها

- **التوقيت:** التطبيق بيخزّن كل حاجة UTC و`config/app.php` مثبّت عليها. `APP_TIMEZONE` في `.env`
  موجود للتوضيح بس ومش بيأثر. توقيت المركز (`Africa/Cairo`) متسجّل على الفرع، وكل حساب
  المواعيد بيتحسب بيه.
- **السيد آمن يتشغّل مرتين:** المرة التانية بيلاقي المركز والحسابات والمواعيد ومش بيكرّرها.
- **المواعيد المتولدة:** أسبوع قدام، من 9 لـ2 كل يوم، لكل خدمة عند كل دكتور.
- **الملفات المضافة في الشغل ده:** `setup-local.ps1`، `.env.local.example`،
  `scripts/local-create-databases.php`، `README-LOCAL.md`، ومسار Docker الاختياري.
  كمان `database/seeders/ClinicSeeder.php` اتصلّح (كان بيفشل على أعمدة وجدول مش موجودين،
  وكان بيكرّر الصلاحيات لو اتشغّل مرتين).
