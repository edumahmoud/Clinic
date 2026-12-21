"use client";

import {
  ArrowLeft,
  Eye,
  EyeOff,
  LockKeyhole,
  ShieldCheck,
  Sparkles,
} from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/session";
import { BrandMark } from "@/components/door";
import { PHONE_KEY } from "@/lib/onboarding-key";

export default function LoginPage() {
  const router = useRouter();
  const { signIn, mounted, signedIn } = useSession();
  const [showPassword, setShowPassword] = useState(false);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  // null until the deployment says whether it has an account at all: a fresh install has
  // nobody to sign in as, and a password field would be asking for one that cannot exist.
  const [setup, setSetup] = useState<boolean | null>(null);

  useEffect(() => {
    let live = true;

    void fetch("/api/proxy/setup/status", { cache: "no-store" })
      .then((answer) => (answer.ok ? answer.json() : { needs_setup: false }))
      .then((body: { needs_setup?: boolean }) => {
        if (!live) return;

        if (body.needs_setup === true) {
          router.replace("/setup");

          return;
        }

        setSetup(false);
      })
      .catch(() => {
        if (live) setSetup(false);
      });

    return () => {
      live = false;
    };
  }, [router]);
  useEffect(() => {
    if (mounted && signedIn) router.replace("/app");
  }, [mounted, signedIn, router]);

  const enter = async (event: React.FormEvent) => {
    event.preventDefault();
    setSubmitting(true);
    setFailure(null);

    const answer = await signIn(email, password);

    // An account still owing its first steps is not a refusal: the door it needs is the
    // onboarding flow, and the number it already gave is carried over so it is not asked
    // for twice.
    if (!answer.ok && answer.reason === "onboarding") {
      if (typeof answer.phone === "string" && answer.phone !== "") {
        window.sessionStorage.setItem(PHONE_KEY, answer.phone);
      }

      router.replace("/onboarding");

      return;
    }

    // Nobody is registered here yet: there is nothing to sign in to.
    if (!answer.ok && answer.reason === "needs_setup") {
      router.replace("/setup");

      return;
    }

    if (!answer.ok) {
      setSubmitting(false);
      setFailure(
        answer.reason === "account_not_found"
          ? "لا يوجد حساب بهذا البريد الإلكتروني."
          : answer.reason === "bad_password"
            ? "كلمة المرور غير صحيحة."
            : answer.reason === "credentials"
              ? "البريد أو كلمة المرور غير صحيحة."
              : answer.reason === "throttled"
            ? "محاولات كثيرة. انتظر قليلًا ثم حاول مرة أخرى."
            : answer.reason === "inactive"
              ? "هذا الحساب غير نشط."
              : answer.reason === "patient_app_only"
                ? "حساب المريض يُفتح من تطبيق ClinicFlow فقط، لا من الويب."
                : "تعذّر الوصول إلى الخادم. حاول مرة أخرى.",
      );

      return;
    }

    if (answer.staff === false) {
      router.replace("/start");

      return;
    }

    router.replace("/app");
  };

  if (setup === null) {
    return (
      <main className="grid min-h-screen place-items-center bg-[#f5f7f3]">
        <div className="flex flex-col items-center gap-3">
          <BrandMark />
          <p className="text-[12.5px] text-[#7c8a84]">جارٍ التحقق من حالة النظام…</p>
        </div>
      </main>
    );
  }

  return (
    <main className="relative min-h-screen overflow-hidden bg-[#f5f7f3]">
      <div className="pointer-events-none absolute -left-32 top-24 size-[420px] rounded-full bg-[#d9efe8]/70 blur-[80px]" />
      <div className="pointer-events-none absolute -bottom-24 -right-24 size-[360px] rounded-full bg-[#fbe9d8]/70 blur-[90px]" />

      <div className="relative z-10 grid min-h-screen lg:grid-cols-[1.02fr_.98fr]">
        {/* form — inline start in RTL */}
        <section className="flex flex-col justify-center px-5 py-10 sm:px-10 lg:px-16 xl:px-24">
          <div className="mx-auto w-full max-w-[440px]">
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

            <h1 className="text-[30px] font-bold leading-[1.2] tracking-[-0.02em] text-[#0b2321]">أهلًا بعودتك</h1>
            <p className="mt-2 text-[14px] leading-6 text-[#66736d]">
              سجّل الدخول لإدارة يوم المركز: المواعيد، الحضور، التحصيل، والسجلات — حسب صلاحياتك.
            </p>

            <form onSubmit={enter} className="mt-7 space-y-4">
              <div>
                <label className="label" htmlFor="email">
                  البريد الإلكتروني
                </label>
                <input
                  id="email"
                  type="email"
                  className="input"
                  value={email}
                  onChange={(event) => setEmail(event.target.value)}
                  autoComplete="email"
                  required
                />
              </div>
              <div>
                <label className="label" htmlFor="password">
                  كلمة المرور
                </label>
                <div className="relative">
                  <input
                    id="password"
                    type={showPassword ? "text" : "password"}
                    className="input pe-11"
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                    autoComplete="current-password"
                    required
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword((value) => !value)}
                    className="absolute end-3 top-1/2 -translate-y-1/2 text-[#8b9690] transition hover:text-[var(--brand)]"
                    aria-label={showPassword ? "إخفاء كلمة المرور" : "إظهار كلمة المرور"}
                  >
                    {showPassword ? <EyeOff size={17} /> : <Eye size={17} />}
                  </button>
                </div>
              </div>

              {failure !== null && (
                <p className="rounded-xl border border-[#f2d0c8] bg-[#fdf2ee] px-3 py-2 text-[12.5px] leading-5 text-[#a3432c]">
                  {failure}
                </p>
              )}

              <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={submitting}>
                <span>{submitting ? "جارٍ الدخول…" : "دخول إلى الحساب"}</span>
                <span className="grid size-7 place-items-center rounded-full bg-white/15">
                  <ArrowLeft size={16} />
                </span>
              </button>
            </form>

          </div>
        </section>

        {/* brand panel */}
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
              <span>متوافقة مع صلاحيات الـ back-end</span>
            </div>

            <div>
              <p className="section-label text-[#7fb3a6]">تجربة واحدة … ستة أدوار</p>
              <h2 className="mt-3 max-w-[24ch] text-[38px] font-bold leading-[1.22] tracking-[-0.02em] text-white xl:text-[44px]">
                {"عيادة تعمل بإيقاع هادئ، "}
                <span className="text-[#8ee6d1]">وصلاحيات بلا لبس.</span>
              </h2>
              <p className="mt-5 max-w-[38ch] text-[14.5px] leading-7 text-[#b7d2ca]">
                كل شاشة تظهر فقط لمن يملك صلاحيتها: مدير المركز يرى كل شيء، الطبيب يرى مرضاه،
                والاستقبال يحرّك يوم الفرع دون أن يلمس ملفًا طبيًا.
              </p>

              <div className="mt-8 grid grid-cols-3 gap-3">
                {[
                  { value: "18", label: "موعد اليوم" },
                  { value: "3", label: "فروع" },
                  { value: "6", label: "أطباء" },
                ].map((stat) => (
                  <div key={stat.label} className="rounded-2xl border border-white/10 bg-white/[.06] p-3.5">
                    <p className="text-[24px] font-bold text-white">{stat.value}</p>
                    <p className="mt-0.5 text-[11px] text-[#9dbcb5]">{stat.label}</p>
                  </div>
                ))}
              </div>
            </div>

            <div className="grid gap-2.5">
              <div className="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[.07] p-3.5">
                <span className="grid size-9 place-items-center rounded-xl bg-[#8ee6d1]/15 text-[#8ee6d1]">
                  <LockKeyhole size={17} />
                </span>
                <div>
                  <p className="text-[12.5px] font-bold text-white">تحقق من الصلاحية في كل خطوة</p>
                  <p className="mt-0.5 text-[11px] text-[#9dbcb5]">حتى لو عرف المستخدم العنوان، الشاشة لن تفتح.</p>
                </div>
              </div>
              <div className="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[.07] p-3.5">
                <span className="grid size-9 place-items-center rounded-xl bg-[#8ee6d1]/15 text-[#8ee6d1]">
                  <Sparkles size={17} />
                </span>
                <div>
                  <p className="text-[12.5px] font-bold text-white">واجهة عربية أصلية</p>
                  <p className="mt-0.5 text-[11px] text-[#9dbcb5]">RTL كامل، أرقام واضحة، وتفاصيل مدروسة.</p>
                </div>
              </div>
            </div>
          </div>
        </section>
      </div>
    </main>
  );
}
