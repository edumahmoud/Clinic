"use client";

import {
  ArrowLeft,
  Eye,
  EyeOff,
} from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { proxied } from "@/lib/url";
import { useSession } from "@/components/session";
import { landingFor } from "@/lib/permissions";
import { BrandMark } from "@/components/door";
import { brandVariables } from "@/lib/palette";
import { PHONE_KEY } from "@/lib/onboarding-key";
import { signInFailure } from "@/lib/sign-in-message";

export default function LoginPage() {
  const router = useRouter();
  const { signIn, mounted, signedIn, profile } = useSession();
  const [showPassword, setShowPassword] = useState(false);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  // null until the deployment says whether it has an account at all: a fresh install has
  // nobody to sign in as, and a password field would be asking for one that cannot exist.
  const [setup, setSetup] = useState<boolean | null>(null);
  // The centre's logo, for the panel beside the form: uploaded in the first run and
  // read from the same public answer the rest of the signed-out web reads.
  const [logo, setLogo] = useState<string | null>(null);
  const [centreName, setCentreName] = useState<string | null>(null);

  useEffect(() => {
    let live = true;

    void fetch("/api/proxy/branding", { cache: "no-store" })
      .then((answer) => (answer.ok ? answer.json() : {}))
      .then((body: { logo_url?: string | null; name_ar?: string | null; color?: string | null; secondary_color?: string | null }) => {
        if (!live) return;

        setLogo(typeof body.logo_url === "string" && body.logo_url !== "" ? proxied(body.logo_url) : null);
        setCentreName(typeof body.name_ar === "string" ? body.name_ar : null);

        // The door wears the centre's colours like every other screen: without this the
        // sign-in button was the deployment's default purple while the same centre's own
        // page (/c/{code}) drew it in the centre's colour.
        for (const [name, value] of Object.entries(brandVariables(body.color, body.secondary_color))) {
          document.documentElement.style.setProperty(name, value);
        }
      })
      .catch(() => undefined);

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
    if (mounted && signedIn) router.replace(profile === null ? "/app" : landingFor(profile));
  }, [mounted, signedIn, profile, router]);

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

      // The server says which step the account is on - a member hired without a number
      // owes a password, not a code it was never sent - and the screen opens there.
      router.replace(answer.step === undefined || answer.step === null ? "/onboarding" : `/onboarding?step=${answer.step}`);

      return;
    }

    // Nobody is registered here yet: there is nothing to sign in to.
    if (!answer.ok && answer.reason === "needs_setup") {
      router.replace("/setup");

      return;
    }

    if (!answer.ok) {
      setSubmitting(false);
      setFailure(signInFailure(answer.reason));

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
      <main className="grid min-h-screen place-items-center bg-[var(--wash)]">
        <div className="flex flex-col items-center gap-3">
          <BrandMark />
          <p className="text-[12px] text-[var(--muted)]">جارٍ التحقق من حالة النظام…</p>
        </div>
      </main>
    );
  }

  return (
    <main className="relative min-h-screen overflow-hidden bg-[var(--wash)]">
      <div className="pointer-events-none absolute -left-32 top-24 size-[420px] rounded-full bg-[#e9e3d6]/70 blur-[80px]" />
      <div className="pointer-events-none absolute -bottom-24 -right-24 size-[360px] rounded-full bg-[#f7efe0]/70 blur-[90px]" />

      <div className="relative z-10 grid min-h-screen lg:grid-cols-[1.02fr_.98fr]">
        {/* form — inline start in RTL */}
        <section className="flex flex-col justify-center px-5 py-10 sm:px-10 lg:px-16 xl:px-24">
          <div className="mx-auto w-full max-w-[440px]">
            <div className="mb-8 flex items-center gap-4">
              <span className="relative grid size-12 shrink-0 place-items-center">
                <span className="brand-ring absolute inset-0 rounded-[15px]" />
                <span className="absolute inset-[2.5px] rounded-[13px] bg-[#1e2b24]" />
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" className="relative">
                  <path d="M12 5v14M5 12h14" stroke="#a8c6b4" strokeWidth="2.4" strokeLinecap="round" />
                  <circle cx="12" cy="12" r="8.4" stroke="#a8c6b4" strokeWidth="1.1" opacity=".4" />
                </svg>
              </span>
              <div className="min-w-0">
                <p className="text-[19px] font-bold leading-none text-[var(--ink)]">ClinicFlow</p>
                <p className="mt-1 text-[12px] text-[var(--muted)]">منصة إدارة العيادات</p>
              </div>
            </div>

            <h1 className="text-[30px] font-bold leading-[1.2] tracking-[-0.02em] text-[var(--ink)]">أهلًا بعودتك</h1>
            <p className="mt-2 text-[14px] leading-6 text-[var(--muted)]">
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
                    className="absolute end-3 top-1/2 -translate-y-1/2 text-[var(--muted)] transition hover:text-[var(--brand)]"
                    aria-label={showPassword ? "إخفاء كلمة المرور" : "إظهار كلمة المرور"}
                  >
                    {showPassword ? <EyeOff size={17} /> : <Eye size={17} />}
                  </button>
                </div>
              </div>

              {failure !== null && (
                <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]">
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

        {/* The centre's own panel: its logo and nothing else. No copy about the
            product, no counts - a number nobody measured has no place on a door. */}
        <section className="relative hidden overflow-hidden lg:flex">
          <div className="sidebar-bg absolute inset-0">
            <div className="dot-pattern absolute inset-0 opacity-40" />
            <div className="absolute -left-20 top-16 size-[380px] rounded-full border border-white/[.08]" />
            <div className="absolute -left-32 top-4 size-[520px] rounded-full border border-white/[.06]" />
            <div
              className="absolute -bottom-24 -right-16 size-[420px] rounded-full blur-[80px]"
              style={{ background: "color-mix(in srgb, var(--brand) 25%, transparent)" }}
            />
          </div>
          <div className="relative z-10 flex w-full items-center justify-center p-10 xl:p-14">
            {logo === null ? null : (
              <img
                src={logo}
                alt={centreName ?? "شعار المركز"}
                className="max-h-[240px] w-auto max-w-[70%] rounded-3xl object-contain"
              />
            )}
          </div>
        </section>
      </div>
    </main>
  );
}
