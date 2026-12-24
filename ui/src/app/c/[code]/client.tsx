"use client";

import { proxied } from "@/lib/url";
import { ArrowLeft, Eye, EyeOff, LockKeyhole, ShieldCheck } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/session";
import { centreMark } from "@/lib/format";
import { brandVariables } from "@/lib/palette";
import { PHONE_KEY } from "@/lib/onboarding-key";
import { signInFailure } from "@/lib/sign-in-message";

interface CentreFace {
  id: string;
  name_ar: string | null;
  slogan: string | null;
  name_en: string | null;
  display_name: string;
  color: string | null;
  status: string;
  logo_url: string | null;
}

/**
 * A centre's own door: `/c/{code}`.
 *
 * A sign-in page belongs to a centre, so this one asks the API which centre the code names
 * and draws that centre's face - its logo, its name, its colour - before anybody has
 * signed in. The form posts to the same session route the deployment's own door uses, so
 * what happens after it is identical: onboarding when the account still owes a step, the
 * setup screen when there is nobody to sign in as, and the workspace otherwise.
 */
export default function CentreSignIn({ code }: { code: string }) {
  const router = useRouter();
  const { signIn, mounted, signedIn } = useSession();
  const [centre, setCentre] = useState<CentreFace | null>(null);
  const [missing, setMissing] = useState(false);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [show, setShow] = useState(false);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  useEffect(() => {
    if (code === "") return;

    let live = true;

    void fetch(`/api/proxy/centres/${encodeURIComponent(code)}`, { cache: "no-store" })
      .then(async (answer) => (answer.ok ? ((await answer.json()) as CentreFace) : null))
      .then((body) => {
        if (!live) return;

        if (body === null) {
          setMissing(true);

          return;
        }

        setCentre(body);
        document.title = body.name_ar ?? body.display_name;
      })
      .catch(() => {
        if (live) setMissing(true);
      });

    return () => {
      live = false;
    };
  }, [code]);

  // The centre's colour becomes the ramp this page wears, exactly as inside the workspace.
  useEffect(() => {
    if (centre === null) return;

    const root = document.documentElement;

    for (const [name, value] of Object.entries(brandVariables(centre.color))) {
      root.style.setProperty(name, value);
    }
  }, [centre]);

  useEffect(() => {
    if (mounted && signedIn) router.replace("/app");
  }, [mounted, signedIn, router]);

  const enter = async (event: React.FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setFailure(null);

    const answer = await signIn(email, password);

    if (!answer.ok && answer.reason === "onboarding") {
      if (typeof answer.phone === "string" && answer.phone !== "") {
        window.sessionStorage.setItem(PHONE_KEY, answer.phone);
      }

      router.replace("/onboarding");

      return;
    }

    if (!answer.ok && answer.reason === "needs_setup") {
      router.replace("/setup");

      return;
    }

    if (!answer.ok) {
      setBusy(false);
      setFailure(signInFailure(answer.reason));

      return;
    }

    if (answer.staff === false) {
      router.replace("/start");

      return;
    }

    router.replace("/app");
  };

  const name = centre === null ? "" : (centre.name_ar ?? centre.display_name);

  return (
    <main className="grid min-h-screen place-items-center bg-[var(--wash)] px-4 py-10">
      <div className="w-full max-w-[430px]">
        <div className="mb-6 flex items-center justify-center gap-3">
          {centre === null ? null : centre.logo_url === null ? (
            <span className="grid size-12 place-items-center rounded-2xl bg-[var(--brand)] text-[15px] font-bold leading-none text-[var(--brand-on)]">
              {centreMark(name) || "م"}
            </span>
          ) : (
            <img
              src={proxied(centre.logo_url) ?? ""}
              alt={name}
              className="size-12 rounded-2xl bg-[var(--surface)] object-contain ring-1 ring-black/5"
            />
          )}
          <div className="text-start">
            <p className="text-[17px] font-bold leading-tight text-[var(--ink)]">{name}</p>
            {centre?.slogan === null || centre?.slogan === undefined ? (
              <p className="text-[12px] text-[var(--muted)]">دخول فريق المركز</p>
            ) : (
              <p className="text-[12px] text-[var(--muted)]">{centre.slogan}</p>
            )}
          </div>
        </div>

        <div className="panel p-5">
          {missing ? (
            <div className="py-6 text-center">
              <p className="text-[14px] font-bold text-[var(--ink)]">لا يوجد مركز بهذا الرابط</p>
              <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">
                تحقّق من الكود في الرابط، أو افتح صفحة الدخول العامة.
              </p>
              <a href="/" className="mt-3 inline-flex items-center gap-1.5 text-[12px] font-semibold text-[var(--brand)]">
                <ArrowLeft size={13} />
                صفحة الدخول
              </a>
            </div>
          ) : (
            <form onSubmit={enter} className="grid gap-3">
              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">البريد الإلكتروني</span>
                <input
                  type="email"
                  dir="ltr"
                  required
                  value={email}
                  onChange={(event) => setEmail(event.target.value)}
                  className="input"
                  autoComplete="username"
                />
              </label>

              <label className="block">
                <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">كلمة المرور</span>
                <span className="relative block">
                  <input
                    type={show ? "text" : "password"}
                    dir="ltr"
                    required
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                    className="input pe-10"
                    autoComplete="current-password"
                  />
                  <button
                    type="button"
                    onClick={() => setShow((was) => !was)}
                    aria-label={show ? "إخفاء كلمة المرور" : "إظهار كلمة المرور"}
                    className="absolute inset-y-0 end-0 grid w-10 place-items-center text-[var(--muted)]"
                  >
                    {show ? <EyeOff size={16} /> : <Eye size={16} />}
                  </button>
                </span>
              </label>

              {failure === null ? null : (
                <p className="rounded-xl bg-[var(--alert-soft)] px-3 py-2 text-[12px] font-semibold text-[var(--alert)]">{failure}</p>
              )}

              <button
                type="submit"
                disabled={busy}
                className="mt-1 inline-flex items-center justify-center gap-2 rounded-xl bg-[var(--brand)] px-4 py-2.5 text-[14px] font-bold text-[var(--brand-on)] disabled:opacity-60"
              >
                <LockKeyhole size={15} />
                {busy ? "جارٍ الدخول…" : "دخول إلى الحساب"}
              </button>

              {centre === null ? null : centre.status === "active" ? null : (
                <p className="rounded-xl bg-[var(--amber-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--amber)]">
                  حالة المركز: {centre.status}. قد يتعذّر الدخول حتى تُفعَّل الخدمة.
                </p>
              )}
            </form>
          )}
        </div>

        <p className="mt-4 flex items-center justify-center gap-1.5 text-[12px] text-[var(--muted)]">
          <ShieldCheck size={12} />
          الدخول لموظفي المركز فقط. حساب المريض من تطبيق المريض.
        </p>
      </div>
    </main>
  );
}
