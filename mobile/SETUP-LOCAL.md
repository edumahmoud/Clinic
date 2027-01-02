# تشغيل تطبيق ClinicFlow على جهازك — Zorin 18.2 (Ubuntu noble)

التطبيق ده Flutter، بيتكلم مع نفس الـLaravel API اللي الويب شغّال عليه.
الملف ده فيه الخطوات بالحرف، بالترتيب. لو خطوة فشلت، وقف عندها — اللي بعدها هيفشل برضه.

---

## ١) النسخ المطلوبة بالظبط

| الحاجة | النسخة اللي التطبيق مبني ومتجرّب بيها |
| --- | --- |
| Flutter SDK | **3.50.3** (stable) |
| Dart (بييجي مع Flutter) | **3.14.3** — التطبيق بيلزم `sdk: ^3.14.3` |
| Java JDK | **17** (Temurin 17.0.21.1) — إجباري لبناء أندرويد |
| Android SDK | compileSdk/targetSdk **36**، minSdk 21 |
| نظام التشغيل | Zorin 18.2 (Ubuntu 24.04 noble) — 64-bit |

Flutter 3.50.3 هو اللي التطبيق اتجرّب عليه. أي نسخة أقدم من 3.35 مش هتشتغل (الـ`Color.withValues` والـ`Locale.fromSubtags` المستخدمين محتاجين حديث).

---

## ٢) تركيب Flutter

### الطريقة الأسهل (snap)
```bash
sudo snap install flutter --classic
flutter --version
```
لو النسخة اللي طلعت **أقل من 3.50.3**، استخدم الطريقة اليدوية تحت — الـsnap بيتأخر شهر ورا الـstable.

### الطريقة المضمونة (يدوي، ودي اللي استخدمتها)
```bash
mkdir -p ~/sdks && cd ~/sdks
curl -LO https://storage.googleapis.com/flutter_infra_release/releases/stable/linux/flutter_linux_3.50.3-stable.tar.xz
tar xf flutter_linux_3.50.3-stable.tar.xz
echo 'export PATH="$HOME/sdks/flutter/bin:$PATH"' >> ~/.bashrc
source ~/.bashrc
flutter --version      # لازم تقول 3.50.3
flutter config --no-analytics
```

---

## ٣) تركيب Java 17

```bash
sudo apt update
sudo apt install -y openjdk-17-jdk
java -version          # لازم تقول 17.x
```
Flutter بياخد الـJDK من `JAVA_HOME` أو من Android Studio. لو عندك أكتر من نسخة:
```bash
echo 'export JAVA_HOME=/usr/lib/jvm/java-17-openjdk-amd64' >> ~/.bashrc
source ~/.bashrc
```

---

## ٤) Android SDK (لو هتشتغل على موبايل أو emulator)

أسهل طريق: نزّل **Android Studio** من https://developer.android.com/studio وافتحه مرة واحدة، وسيب الـwizard ينزّل الـSDK.

بعدها:
```bash
flutter doctor --android-licenses     # اقبل الكل بـ y
flutter doctor                        # لازم Android toolchain يبقى ✓
```

أو من غير Android Studio (command line only):
```bash
sudo apt install -y unzip
mkdir -p ~/android-sdk/cmdline-tools && cd ~/android-sdk/cmdline-tools
curl -LO https://dl.google.com/android/repository/commandlinetools-linux-11076708_latest.zip
unzip -q commandlinetools-linux-*.zip && mv cmdline-tools latest 2>/dev/null || true
export ANDROID_SDK_ROOT="$HOME/android-sdk"
echo 'export ANDROID_SDK_ROOT="$HOME/android-sdk"' >> ~/.bashrc
$ANDROID_SDK_ROOT/cmdline-tools/latest/bin/sdkmanager --licenses
$ANDROID_SDK_ROOT/cmdline-tools/latest/bin/sdkmanager "platform-tools" "platforms;android-36" "build-tools;36.0.0"
```

### جهاز حقيقي بدل الـemulator
فعّل **Developer options → USB debugging** على الموبايل، وصّله بالكابل، وبعدين:
```bash
adb devices     # لازم تشوف جهازك
```

---

## ٥) تشغيل الـAPI

التطبيق محتاج الـLaravel API شغّال. من مجلد المشروع (اللي فيه `artisan`):
```bash
composer install
cp .env.example .env          # أول مرة بس
php artisan key:generate
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```
اتأكد إنه شغّال قبل ما تفتح التطبيق:
```bash
curl http://127.0.0.1:8000/api/health
# لازم ترجع {"status":"ok"} أو 200
```
لو مش راجع 200، التطبيق هيفتح على شاشة خطأ — مش مشكلة في التطبيق.

---

## ٦) ضبط عنوان الـAPI في التطبيق

المكان الوحيد: **`lib/core/config.dart`** — المتغيّر `AppConfig.apiBaseUrl`:

```dart
static const String apiBaseUrl = String.fromEnvironment(
  'API_BASE_URL',
  defaultValue: 'https://clinicflow-api-production-dcdb7d4b.up.railway.app/api/v1',
);
```

القيمة الافتراضية هي **السيرفر الحي**. عشان توجّه التطبيق على الـAPI اللي عندك، متغيّرش الملف — مرّر `--dart-define` في أمر التشغيل:

| المكان اللي هتشغّل عليه | الأمر |
| --- | --- |
| **Android emulator** | `flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1` |
| **موبايل حقيقي على نفس الشبكة** | `flutter run --dart-define=API_BASE_URL=http://<IP-جهازك>:8000/api/v1` |
| **Chrome** | `flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000/api/v1` |
| **Linux desktop** | `flutter run -d linux --dart-define=API_BASE_URL=http://127.0.0.1:8000/api/v1` |
| **السيرفر الحي** | `flutter run` (من غير أي define) |

`10.0.2.2` هو العنوان اللي الـemulator بيشوف بيه جهازك — `127.0.0.1` جوّه الـemulator بيبقى الـemulator نفسه، عشان كده مختلفين.

**ملاحظة مهمة للـChrome:** المتصفح بيرفض الطلبات لو الـAPI مش باعت `Access-Control-Allow-Origin`. لو شفت خطأ CORS في الكونسول، إما تشغّل على الـemulator (مفيش CORS)، أو تضيف الـorigin في `config/cors.php` على الـAPI:
```php
'allowed_origins' => ['http://localhost:PORT'],
```

---

## ٧) تشغيل التطبيق

```bash
cd mobile
flutter pub get
flutter devices                       # شوف الأجهزة المتاحة
flutter run                           # على أول جهاز
# أو اختار جهاز:
flutter run -d emulator-5554
flutter run -d chrome
```

### تفعيل المنصّات (مرة واحدة)
```bash
flutter config --enable-web            # للـChrome
flutter config --enable-linux-desktop  # للـdesktop
```
الـLinux desktop كمان محتاج:
```bash
sudo apt install -y clang cmake ninja-build pkg-config libgtk-3-dev
```

### بناء APK
```bash
flutter build apk --release --target-platform=android-arm64 \
  --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
# الناتج: build/app/outputs/flutter-apk/app-release.apk
```

---

## ٨) اللغات والاختبارات

- اللغات: **فصحى** + **العامية المصرية** + **English** — تتغيّر من «حسابي» أو من شاشة الدخول، والاختيار بيتحفظ.
- تشغيل التستات:
```bash
cd mobile
flutter test
```
٤٣ ملف تست، ~٣٠٠ تست. لو عايز تشوف الشاشات من غير جهاز، الـgoldens في `test/goldens/` صور PNG لكل شاشة.

---

## ٩) مشاكل شائعة

| الأعراض | السبب والحل |
| --- | --- |
| `Unable to locate Android SDK` | `export ANDROID_SDK_ROOT=$HOME/android-sdk` وبعدين `flutter doctor` |
| `Unsupported class file major version` | الـJDK غلط — لازم 17 (`java -version`) |
| `No devices found` | `adb devices`؛ لو فاضي: وصّل الكابل تاني وفعّل USB debugging |
| التطبيق بيفتح على شاشة خطأ | الـAPI مش شغّال على العنوان اللي في `--dart-define` — جرّب `curl` عليه |
| طلبات بترجع 401 | الجلسة انتهت — اخرج وادخل تاني |
| الشاشة بيضاء في Chrome | CORS — شوف الخطوة ٦ |
