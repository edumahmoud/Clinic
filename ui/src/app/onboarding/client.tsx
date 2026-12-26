"use client";

import { ArrowLeft, Eye, EyeOff, KeyRound, Phone, ShieldCheck } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { DoorShell } from "@/components/door";
import { normalisePhone } from "@/lib/phone";
import { PHONE_KEY } from "@/lib/onboarding-key";

type Step = "phone" | "code" | "password";

type Answer = {
  ok: boolean;
  status: number;
  payload: {
    message?: string;
    reason?: string;
    error?: string;
    errors?: Record<string, string[]>;
    demo_code?: string;
    token?: string;
  };
};

const STEPS = ["رقم الموبايل", "الكود", "كلمة المرور"];

/**
 * The first sign-in of an account somebody else created.
 *
 * Three steps, in the server's order: the number, the code it answers, then a password
 * only the holder knows. The server decides what the next step is - a call out of order
 * is refused there - so this screen only draws the step it is told it is on.
 */
export default function OnboardingClient() {
  const router = useRouter();
  const [step, setStep] = useState<Step>("phone");
  const [phone, setPhone] = useState("");
  const [code, setCode] = useState("");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    const kept = window.sessionStorage.getItem(PHONE_KEY);

    if (kept !== null && kept !== "") setPhone(kept);

    // The step the server named when the sign-in came back. An account that owes only a
    // password is not asked for a number first: it has none, and the code would go
    // nowhere. Read from the address rather than a hook so the page stays prerenderable.
    const named = new URLSearchParams(window.location.search).get("step");

    if (named === "password") setStep("password");
  }, []);

  const call = async (path: string, body: Record<string, unknown>): Promise<Answer> => {
    try {
      const answer = await fetch(`/api/proxy/${path}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });

      return {
        ok: answer.ok,
        status: answer.status,
        payload: (await answer.json().catch(() => ({}))) as Answer["payload"],
      };
    } catch {
      return { ok: false, status: 0, payload: {} };
    }
  };

  // The server's own reason, in the reader's words where this screen knows it, and the
  // server's message where it does not.
  const reason = (answer: Answer, field: string): string => {
    const first = answer.payload.errors?.[field]?.[0];
    const code = typeof first === "string" ? first : (answer.payload.reason ?? answer.payload.error ?? "");

    const known: Record<string, string> = {
      phone_taken: "هذا الرقم مسجّل على حساب آخر. تواصل مع المركز لتعديله.",
      phone_invalid: "رقم الموبايل غير صحيح. اكتبه كما تكتبه عادةً، مثل 01012345678.",
      code_invalid: "الكود غير صحيح أو انتهت صلاحيته. اطلب كودًا جديدًا.",
      phone_unverified: "أكّد رقم الموبايل أولًا.",
      onboarding_complete: "الحساب مكتمل بالفعل. سجّل الدخول بكلمة المرور.",
      code_not_sent: "لم يُرسل الرمز. تحقّق من الرقم وحاول تاني.",
      provider_rate_limited: "أُرسل كود لهذا الرقم قبل قليل. انتظر دقيقة ثم أعد المحاولة.",
      code_limit_reached: "تجاوزت عدد الأكواد المسموح بها اليوم. تواصل مع المركز.",
      provider_unreachable: "تعذّر إرسال الكود الآن. أعد المحاولة بعد قليل.",
      phone_not_verified: "أكّد رقم الموبايل أولًا.",
    };

    if (known[code] !== undefined) return known[code];

    const message = typeof answer.payload.message === "string" ? answer.payload.message : "";

    return message !== "" ? message : "تعذّر إتمام الخطوة. حاول مرة أخرى.";
  };

  // The number as the API reads it, from whatever the person typed.
  const readNumber = (): string | null => {
    const result = normalisePhone(phone);

    if ("error" in result) {
      setFailure(result.error);

      return null;
    }

    return result.value;
  };

  const sendCode = async (): Promise<void> => {
    setBusy(true);
    setFailure(null);
    setNotice(null);

    const number = readNumber();

    if (number === null) {
      setBusy(false);

      return;
    }

    // The number first: the centre may have made the account without one, and this is
    // the step that puts the holder's own number on it. An account with no session, or
    // one that owes nothing, is answered 401 or 409 and the flow goes on regardless.
    const attached = await call("auth/onboarding/phone", { phone: number });

    if (attached.status === 422) {
      setFailure(reason(attached, "phone"));
      setBusy(false);

      return;
    }

    const sent = await call("auth/onboarding/code", { phone: number });

    if (!sent.ok) {
      setFailure(reason(sent, "phone"));
      setBusy(false);

      return;
    }

    window.sessionStorage.setItem(PHONE_KEY, number);
    setStep("code");
    setNotice(
      typeof sent.payload.demo_code === "string" && sent.payload.demo_code !== ""
        ? `الكود التجريبي: ${sent.payload.demo_code}`
        : "أرسلنا كودًا إلى هذا الرقم. اكتبه لإكمال الخطوة.",
    );
    setBusy(false);
  };

  const verify = async (): Promise<void> => {
    setBusy(true);
    setFailure(null);

    const stored = window.sessionStorage.getItem(PHONE_KEY);
    const answer = await call("auth/onboarding/verify", { phone: stored === null || stored === "" ? readNumber() ?? "" : stored, code });

    if (!answer.ok) {
      setFailure(reason(answer, "code"));
      setBusy(false);

      return;
    }

    const token = typeof answer.payload.token === "string" ? answer.payload.token : "";

    // The code's token opens the password step and nothing else, so it is kept in the
    // onboarding cookie: the page never holds it, and the app's screens never see it.
    const kept =
      token === ""
        ? null
        : await fetch("/api/session/onboarding", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ token }),
          }).catch(() => null);

    if (kept === null || !kept.ok) {
      setFailure("تعذّر حفظ الجلسة. أعد المحاولة.");
      setBusy(false);

      return;
    }

    setStep("password");
    setNotice("تم تأكيد الرقم. اختر كلمة المرور التي ستدخل بها من الآن.");
    setBusy(false);
  };

  const save = async (): Promise<void> => {
    setBusy(true);
    setFailure(null);

    if (password !== confirmation) {
      setFailure("كلمتا المرور غير متطابقتين.");
      setBusy(false);

      return;
    }

    if (password.length < 8) {
      setFailure("كلمة المرور يجب أن تكون 8 أحرف على الأقل.");
      setBusy(false);

      return;
    }

    const answer = await call("auth/onboarding/password", {
      email: email.trim(),
      password,
      password_confirmation: confirmation,
    });

    if (!answer.ok) {
      setFailure(reason(answer, "password"));
      setBusy(false);

      return;
    }

    const token = typeof answer.payload.token === "string" ? answer.payload.token : "";
    const kept =
      token === ""
        ? null
        : await fetch("/api/session/onboarding", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ token }),
          }).catch(() => null);

    if (kept === null || !kept.ok) {
      setFailure("تعذّر حفظ الجلسة. أعد المحاولة.");
      setBusy(false);

      return;
    }

    window.sessionStorage.removeItem(PHONE_KEY);
    // The account is complete; what is left is the centre it works for.
    router.replace("/start");
  };

  const active = step === "phone" ? 0 : step === "code" ? 1 : 2;

  return (
    <DoorShell
      title={step === "phone" ? "أكمل حسابك" : step === "code" ? "أكّد رقمك" : "اختر كلمة المرور"}
      body={
        step === "phone"
          ? "اكتب رقم الموبايل الذي وصلك به الحساب. سنرسل إليه كودًا للتأكيد."
          : step === "code"
            ? `أرسلنا كودًا إلى ${phone}. اكتبه لإكمال الخطوة.`
            : "كلمة مرور واحدة تعرفها أنت وحدك. لا تُرسل إلى أحد ولا تُكتب في ورقة."
      }
      steps={STEPS}
      active={active}
    >
      {step === "phone" && (
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            void sendCode();
          }}
        >
          <div>
            <label className="label" htmlFor="phone">
              رقم الموبايل
            </label>
            <div className="relative">
              <Phone size={16} className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
              <input
                id="phone"
                type="tel"
                dir="ltr"
                inputMode="tel"
                autoComplete="tel"
                className="input pr-10 text-start"
                placeholder="01012345678"
                required
                value={phone}
                onChange={(event) => setPhone(event.target.value)}
              />
            </div>
          </div>

          {failure !== null && (
            <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]" role="alert">
              {failure}
            </p>
          )}

          <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={busy}>
            <span>{busy ? "جارٍ الإرسال…" : "أرسل الكود"}</span>
            <span className="grid size-7 place-items-center rounded-full bg-white/15">
              <ArrowLeft size={16} />
            </span>
          </button>
        </form>
      )}

      {step === "code" && (
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            void verify();
          }}
        >
          <div>
            <label className="label" htmlFor="code">
              الكود
            </label>
            <div className="relative">
              <KeyRound size={16} className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
              <input
                id="code"
                dir="ltr"
                inputMode="numeric"
                autoComplete="one-time-code"
                maxLength={8}
                className="input pr-10 text-center text-[20px] font-bold tracking-[.35em]"
                required
                value={code}
                onChange={(event) => setCode(event.target.value)}
              />
            </div>
          </div>

          {notice !== null && (
            <p className="rounded-xl border border-[#cfe6df] bg-[var(--wash)] px-3 py-2 text-[12px] leading-5 text-[var(--brand)]">
              {notice}
            </p>
          )}
          {failure !== null && (
            <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]" role="alert">
              {failure}
            </p>
          )}

          <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={busy}>
            <span>{busy ? "جارٍ التحقق…" : "تأكيد الكود"}</span>
            <span className="grid size-7 place-items-center rounded-full bg-white/15">
              <ShieldCheck size={16} />
            </span>
          </button>

          <div className="flex items-center justify-between text-[12px] font-semibold text-[var(--brand)]">
            <button type="button" className="hover:underline" disabled={busy} onClick={() => void sendCode()}>
              إعادة إرسال الكود
            </button>
            <button
              type="button"
              className="hover:underline"
              disabled={busy}
              onClick={() => {
                setStep("phone");
                setCode("");
                setFailure(null);
                setNotice(null);
              }}
            >
              تغيير الرقم
            </button>
          </div>
        </form>
      )}

      {step === "password" && (
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            void save();
          }}
        >
          <div>
            <label className="label" htmlFor="email">
              البريد الإلكتروني <span className="font-normal text-[var(--muted)]">(تدخل به من الآن)</span>
            </label>
            <input
              id="email"
              type="email"
              dir="ltr"
              autoComplete="email"
              className="input text-start"
              required
              value={email}
              onChange={(event) => setEmail(event.target.value)}
            />
          </div>

          <div>
            <div className="mb-1.5 flex items-baseline justify-between gap-3">
              <label className="label mb-0" htmlFor="new-password">
                كلمة المرور
              </label>
              <span className="text-[12px] text-[var(--muted)]">8 أحرف على الأقل</span>
            </div>
            <div className="relative">
              <input
                id="new-password"
                type={showPassword ? "text" : "password"}
                dir="ltr"
                autoComplete="new-password"
                minLength={12}
                className="input pr-11 text-start"
                required
                value={password}
                onChange={(event) => setPassword(event.target.value)}
              />
              <button
                type="button"
                onClick={() => setShowPassword((value) => !value)}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)] transition hover:text-[var(--brand)]"
                aria-label={showPassword ? "إخفاء كلمة المرور" : "إظهار كلمة المرور"}
              >
                {showPassword ? <EyeOff size={17} /> : <Eye size={17} />}
              </button>
            </div>
          </div>

          <div>
            <label className="label" htmlFor="confirm-password">
              تأكيد كلمة المرور
            </label>
            <input
              id="confirm-password"
              type={showPassword ? "text" : "password"}
              dir="ltr"
              autoComplete="new-password"
              minLength={12}
              className="input text-start"
              required
              value={confirmation}
              onChange={(event) => setConfirmation(event.target.value)}
            />
          </div>

          {notice !== null && (
            <p className="rounded-xl border border-[#cfe6df] bg-[var(--wash)] px-3 py-2 text-[12px] leading-5 text-[var(--brand)]">
              {notice}
            </p>
          )}
          {failure !== null && (
            <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]" role="alert">
              {failure}
            </p>
          )}

          <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={busy}>
            <span>{busy ? "جارٍ الحفظ…" : "حفظ ومتابعة"}</span>
            <span className="grid size-7 place-items-center rounded-full bg-white/15">
              <ArrowLeft size={16} />
            </span>
          </button>
        </form>
      )}
    </DoorShell>
  );
}
