# ClinicFlow — واجهة إدارة العيادات (Clinic UI)

واجهة مستخدم عربية (RTL) حديثة لمشروع ClinicFlow، مبنية على **Next.js 16 + TypeScript + Tailwind CSS 4**،
وتحاكي صلاحيات الـ Back-end في `edumahmoud/clinic` (Laravel 13) بالكامل.

## الأدوار المدعومة

| الدور | ما يراه |
| --- | --- |
| مدير المركز (provider_supervisor) | كل الشاشات وكل الصلاحيات |
| الطبيب (doctor) | مرضاه، سجلاته الطبية، جدوله |
| موظف الاستقبال (booking_employee) | طابور الفرع، الحضور، التحصيل (operations + collection) |
| المحاسب (accountant) | المالية والتقارير والإيصالات — **قراءة فقط** |
| مشرف المنصة (platform_admin) | المزوّدون، طلبات الانضمام، التدقيق، مفاتيح الإطلاق |
| المريض (patient) | بوابة خاصة: مواعيده وسجله ومدفوعاته |

الصلاحيات الست كما في الـ Back-end: `finance / collection / clinical / staff / reports / operations`.

## التشغيل

```bash
npm install
npm run dev        # http://localhost:3000
```

```bash
npm run build && npm start   # للإنتاج
```

## بنية المشروع

```
src/
  app/                 # الصفحات
    page.tsx           # شاشة تسجيل الدخول + اختيار الدور
    app/               # مساحة المركز (14 شاشة)
      page.tsx         # الرئيسية (تتغير حسب الدور)
      desk/            # مكتب الاستقبال
      appointments/    # المواعيد
      patients/        # المرضى
      records/         # السجلات الطبية (clinical فقط)
      doctors/         # الأطباء
      schedule/        # الجدول الأسبوعي
      services/        # الخدمات والأسعار
      finance/         # المالية والتحصيل
      reports/         # التقارير
      team/            # فريق العمل والصلاحيات
      settings/        # إعدادات المركز
      notifications/   # الإشعارات
      account/         # حسابي
    platform/          # مساحة إدارة المنصة (5 شاشات)
    patient/           # بوابة المريض
  components/          # Shell، الجلسة، الواجهات، الرسوم
  lib/
    types.ts           # أنواع البيانات
    data.ts            # البيانات التجريبية (شكل /api/v1)
    permissions.ts     # منطق الصلاحيات (يعادل Gates الـ Back-end)
    format.ts           # تنسيق النقود والأوقات والحالات
```

## الربط بالـ Back-end الفعلي

الواجهة تعمل حاليًا ببيانات تجريبية موجودة في `src/lib/data.ts` ومتوافقة مع شكل استجابات
`/api/v1` (مثل `booking_reference` بحجم `CF-XXXXXX` والنقود بوحدات صغرى piastres).

للربط الحقيقي:
1. شغّل الـ API الخاص بالريبو (`php artisan serve`).
2. استبدل القراءات في الصفحات بنداءات `fetch('/api/v1/...')` مع bearer token من `POST /auth/login`.
3. خزّن الرمز في `localStorage` واحذف `src/lib/data.ts`.

## ملاحظات

- الدخول التجريبي من شاشة تسجيل الدخول: أي بريد/كلمة مرور، والاختيار الحقيقي هو **الدور**.
- زر «تبديل الدور» في الشريط الجانبي لعرض الواجهة من زاوية كل دور.
- المحاسب يرى أزرار التحصيل معطّلة (قراءة فقط) كما في `ProviderAccess::isReadOnly`.
- صفحات 403 تظهر عند محاولة فتح شاشة خارج صلاحيات الدور.
