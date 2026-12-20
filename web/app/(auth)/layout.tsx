import { translator } from "@/lib/i18n";
import { readPrefs } from "@/lib/prefs";

import { LocaleSwitch } from "@/components/locale-switch";

export default async function AuthLayout({ children }: { children: React.ReactNode }) {
  const { locale } = await readPrefs();
  const t = translator(locale);

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,540px)]">
      {/* The panel is the product's promise, not decoration: it fills the half of the
          screen the form leaves empty, and it is the same brand surface the clinic's own
          colour tints. It steps aside below 1024px, where the form is the whole screen. */}
      <section className="relative hidden flex-col justify-between overflow-hidden bg-brand p-12 text-on-brand lg:flex">
        <div
          aria-hidden="true"
          className="pointer-events-none absolute inset-0 bg-[radial-gradient(130%_110%_at_100%_0%,rgba(255,255,255,0.20),transparent_58%)]"
        />
        <div
          aria-hidden="true"
          className="pointer-events-none absolute -bottom-24 -start-24 size-72 rounded-full bg-white/10 blur-2xl"
        />

        <p className="relative text-[22px] font-bold tracking-tight">{t("appName")}</p>

        <div className="relative mx-auto w-full max-w-[520px]">
          <p className="text-[28px] font-semibold leading-snug">
            نظام واحد يدير يوم العيادة: من تسجيل الوصول حتى إغلاق الزيارة ودفعها.
          </p>
          <ul className="mt-7 flex flex-col gap-2.5 text-[15px] text-on-brand/85">
            <li>استقبال يعرف الخطوة التالية لكل مريض</li>
            <li>سجل طبي لا يُعدَّل بعد كتابته</li>
            <li>مالية تقرأ من دفتر الحركات نفسه</li>
          </ul>
        </div>

        <p className="relative mx-auto w-full max-w-[520px] text-xs leading-relaxed text-on-brand/70">
          كل قراءة للسجل الطبي تُسجَّل باسم من قرأها ووقت القراءة.
        </p>
      </section>

      <section className="flex min-h-dvh items-center justify-center p-6">
        <div className="w-full max-w-[440px]">
          <div className="mb-5 flex items-center justify-between gap-3 lg:hidden">
            <span className="text-lg font-bold tracking-tight text-brand">{t("appName")}</span>
            <LocaleSwitch locale={locale} />
          </div>

          <div className="mb-4 hidden justify-start lg:flex">
            <LocaleSwitch locale={locale} />
          </div>

          {children}
        </div>
      </section>
    </div>
  );
}
