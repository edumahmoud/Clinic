"use client";

import { ShieldCheck } from "lucide-react";

/** The mark and the name, the same on every door. */
export function BrandMark() {
  return (
    <div className="mb-8 flex items-center gap-4">
      <span className="relative grid size-12 shrink-0 place-items-center">
        <span className="brand-ring absolute inset-0 rounded-[15px]" />
        <span className="absolute inset-[2.5px] rounded-[13px] bg-[#082a27]" />
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" className="relative">
          <path d="M12 5v14M5 12h14" stroke="#8ee6d1" strokeWidth="2.4" strokeLinecap="round" />
          <circle cx="12" cy="12" r="8.4" stroke="#8ee6d1" strokeWidth="1.1" opacity=".4" />
        </svg>
      </span>
      <div className="min-w-0">
        <p className="text-[19px] font-bold leading-none text-[#0b2321]">ClinicFlow</p>
        <p className="mt-1 text-[11.5px] text-[#7c8a84]">منصة إدارة العيادات</p>
      </div>
    </div>
  );
}

/**
 * The frame the two first-sign-in screens share: the form on the inline-start side, and
 * the panel that says which step of the way the person is on the other.
 */
export function DoorShell({
  title,
  body,
  steps,
  active,
  panelLabel = "أول دخول للحساب",
  panelLead = "خطوات معدودة ثم يبدأ اليوم",
  panelTitle = "حسابك جاهز،",
  panelAccent = "وناقصه كلمة مرور.",
  panelBody = "المركز أنشأ حسابك، وأنت وحدك من يملكه من الآن: رقمك، ثم الكود الذي يصله، ثم كلمة مرور لا يعرفها أحد غيرك.",
  panelFooter = "لا يُحفظ الكود ولا كلمة المرور في هذه الصفحة؛ الخادم وحده يقرر الخطوة التالية.",
  children,
}: {
  title: string;
  body: string;
  steps: string[];
  active: number;
  panelLabel?: string;
  panelLead?: string;
  panelTitle?: string;
  panelAccent?: string;
  panelBody?: string;
  panelFooter?: string;
  children: React.ReactNode;
}) {
  return (
    <main className="relative min-h-screen overflow-hidden bg-[#f5f7f3]">
      <div className="pointer-events-none absolute -left-32 top-24 size-[420px] rounded-full bg-[#d9efe8]/70 blur-[80px]" />
      <div className="pointer-events-none absolute -bottom-24 -right-24 size-[360px] rounded-full bg-[#fbe9d8]/70 blur-[90px]" />

      <div className="relative z-10 grid min-h-screen lg:grid-cols-[1.02fr_.98fr]">
        <section className="flex flex-col justify-center px-5 py-10 sm:px-10 lg:px-16 xl:px-24">
          <div className="mx-auto w-full max-w-[460px]">
            <BrandMark />
            <h1 className="text-[27px] font-bold leading-[1.25] tracking-[-0.02em] text-[#0b2321]">{title}</h1>
            <p className="mt-2 text-[13.5px] leading-6 text-[#66736d]">{body}</p>
            <div className="mt-7">{children}</div>
          </div>
        </section>

        <section className="relative hidden overflow-hidden lg:flex">
          <div className="sidebar-bg absolute inset-0">
            <div className="dot-pattern absolute inset-0 opacity-40" />
            <div className="absolute -left-20 top-16 size-[380px] rounded-full border border-white/[.08]" />
            <div className="absolute -left-32 top-4 size-[520px] rounded-full border border-white/[.06]" />
            <div className="absolute -bottom-24 -right-16 size-[420px] rounded-full bg-[#1a8f7c]/25 blur-[80px]" />
          </div>

          <div className="relative z-10 flex w-full flex-col justify-between p-10 xl:p-14">
            <div className="flex items-center gap-2 text-[12px] font-semibold text-[#a9d6c9]">
              <ShieldCheck size={16} />
              <span>{panelLabel}</span>
            </div>

            <div>
              <p className="section-label text-[#7fb3a6]">{panelLead}</p>
              <h2 className="mt-3 max-w-[22ch] text-[34px] font-bold leading-[1.25] tracking-[-0.02em] text-white xl:text-[40px]">
                {panelTitle}{" "}
                <span className="text-[#8ee6d1]">{panelAccent}</span>
              </h2>
              <p className="mt-4 max-w-[36ch] text-[14px] leading-7 text-[#b7d2ca]">
                {panelBody}
              </p>

              <ol className="mt-8 space-y-2.5">
                {steps.map((label, index) => {
                  const done = index < active;
                  const current = index === active;

                  return (
                    <li
                      key={label}
                      className={
                        current
                          ? "flex items-center gap-3 rounded-2xl border border-[#8ee6d1]/35 bg-[#8ee6d1]/[.12] p-3.5"
                          : "flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[.06] p-3.5"
                      }
                    >
                      <span
                        className={
                          done || current
                            ? "grid size-7 place-items-center rounded-full bg-[#8ee6d1] text-[12px] font-bold text-[#082a27]"
                            : "grid size-7 place-items-center rounded-full border border-white/25 text-[12px] font-bold text-[#9dbcb5]"
                        }
                      >
                        {done ? "✓" : index + 1}
                      </span>
                      <span className={current ? "text-[12.5px] font-bold text-white" : "text-[12.5px] text-[#b7d2ca]"}>
                        {label}
                      </span>
                    </li>
                  );
                })}
              </ol>
            </div>

            <p className="text-[11px] leading-5 text-[#7fb3a6]">{panelFooter}</p>
          </div>
        </section>
      </div>
    </main>
  );
}
