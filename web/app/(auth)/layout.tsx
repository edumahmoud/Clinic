import { translator } from "@/lib/i18n";
import { readPrefs } from "@/lib/prefs";

import { LocaleSwitch } from "@/components/locale-switch";

export default async function AuthLayout({ children }: { children: React.ReactNode }) {
  const { locale } = await readPrefs();
  const t = translator(locale);

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[1.05fr_1fr]">
      <section className="relative hidden flex-col justify-between bg-brand p-10 text-on-brand lg:flex">
        <div className="text-[22px] font-bold tracking-tight">{t("appName")}</div>

        <div className="max-w-[420px]">
          <p className="text-[26px] font-semibold leading-snug">
            نظام واحد يدير يوم العيادة: من تسجيل الوصول حتى إغلاق الزيارة ودفعها.
          </p>
          <ul className="mt-6 flex flex-col gap-2 text-[15px] text-on-brand/85">
            <li>استقبال يعرف الخطوة التالية لكل مريض</li>
            <li>سجل طبي لا يُعدَّل بعد كتابته</li>
            <li>مالية تقرأ من دفتر الحركات نفسه</li>
          </ul>
        </div>

        <p className="text-xs text-on-brand/70">كل قراءة للسجل الطبي تُسجَّل باسم من قرأها ووقت القراءة.</p>
      </section>

      <section className="flex min-h-dvh flex-col items-center justify-center gap-4 p-6">
        <div className="flex w-full max-w-[440px] justify-end">
          <LocaleSwitch locale={locale} />
        </div>
        <div className="w-full max-w-[440px]">{children}</div>
      </section>
    </div>
  );
}
