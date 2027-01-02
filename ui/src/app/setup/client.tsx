"use client";

import { ArrowLeft, Eye, EyeOff, Mail, Phone, UserRound } from "lucide-react";
import { normalisePhone } from "@/lib/phone";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { DoorShell } from "@/components/door";

type Answer = {
  ok: boolean;
  status: number;
  payload: {
    message?: string;
    reason?: string;
    token?: string;
    errors?: Record<string, string[]>;
  };
};

/**
 * The first account of a deployment with nobody in it.
 *
 * The server allows this exactly once: `POST setup/admin` answers 403 `setup_complete`
 * the moment an account exists, so the door is shut there and not here. A patient's own
 * registration is a different door and stays open. What this screen
 * does is fill it - the person who runs the clinic - and then hand them to the centre
 * they will work in.
 */
export default function SetupClient() {
  const router = useRouter();
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [phoneError, setPhoneError] = useState<string | null>(null);

  // What a person types, said the way the API wants it. The number is optional on this
  // form: an empty field stays empty rather than becoming an error.
  const readPhone = (): string | null => {
    const result = normalisePhone(phone);

    if ("error" in result) {
      setPhoneError(result.error);

      return null;
    }

    setPhoneError(null);

    return result.value;
  };


  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  const create = async (event: React.FormEvent): Promise<void> => {
    event.preventDefault();
    setFailure(null);

    if (password !== confirmation) {
      setFailure("كلمتا المرور غير متطابقتين.");

      return;
    }

    if (password.length < 8) {
      setFailure("كلمة المرور يجب أن تكون 8 أحرف على الأقل.");

      return;
    }

    const e164 = readPhone();

    if (e164 === null) return;

    setBusy(true);

    const answer = await fetch("/api/proxy/setup/admin", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: name.trim(),
        email: email.trim(),
        phone: e164 === "" ? undefined : e164,
        password,
      }),
    }).catch(() => null);

    if (answer === null) {
      setFailure("تعذّر إكمال الإعداد. حاول تاني.");
      setBusy(false);

      return;
    }

    const payload = (await answer.json().catch(() => ({}))) as Answer["payload"];

    // Somebody else finished the setup first: there is nothing to create here any more.
    if (answer.status === 403 && payload.reason === "setup_complete") {
      router.replace("/");
      router.refresh();

      return;
    }

    if (!answer.ok) {
      // The server says which field failed and why; the screen names that field's own
      // reason instead of one sentence that sends the person looking at all four boxes.
      const errors = (payload.errors ?? {}) as Record<string, string[] | undefined>;
      const failedField = Object.keys(errors)[0];
      const first = failedField === undefined ? undefined : errors[failedField]?.[0];
      const reasonByField: Record<string, string> = {
        name: "الاسم مطلوب.",
        email: "هذا البريد مستخدم بالفعل، أو ليس بريدًا صحيحًا.",
        phone: "الرقم غير صحيح. اكتبه بالصيغة الدولية التي تبدأ بعلامة + ثم كود الدولة.",
        password: "كلمة المرور قصيرة: ثمانية أحرف على الأقل.",
      };
      setFailure(
        (failedField !== undefined ? reasonByField[failedField] : undefined) ??
          (typeof first === "string" && first.includes("@") ? "البريد الإلكتروني غير صحيح." : undefined) ??
          payload.message ??
          "تعذّر إنشاء الحساب. راجع البيانات وحاول مرة أخرى.",
      );
      setBusy(false);

      return;
    }

    const token = typeof payload.token === "string" ? payload.token : "";
    const kept =
      token === ""
        ? null
        : await fetch("/api/session/onboarding", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ token }),
          }).catch(() => null);

    if (kept === null || !kept.ok) {
      setFailure("أُنشئ الحساب، لكن تعذّر حفظ الجلسة. سجّل الدخول بكلمة المرور.");
      setBusy(false);

      return;
    }

    // The account exists and holds the session: the centre it works in is next.
    // The number first: the account exists, and nothing has proved the number on it. The
    // centre is the step after the code, not before it.
    router.replace("/verify-phone");
  };

  return (
    <DoorShell
      title="أنشئ حساب المدير"
      body="هذا النظام جديد وفيه حساب واحد فقط الآن: حسابك. اكتب بياناتك، وبعدها تُنشئ المركز الذي يعمل به الفريق."
      steps={["حساب المدير", "المركز"]}
      active={0}
      panelLabel="أول تشغيل"
      panelLead="حساب واحد يبدأ به النظام"
      panelTitle="لا يوجد حساب بعد،"
      panelAccent="وأنت الأول."
      panelBody="حساب المدير هو من يضيف الأطباء والاستقبال، ويضبط المركز، ويرى أرقامه. يُنشأ مرة واحدة، ولا يُنشأ غيره من هذا الباب."
      panelFooter="بعد إنشاء الحساب لا يُقبل حساب آخر من هنا؛ الباقي يُضاف من شاشة الفريق."
    >
      <form className="space-y-4" onSubmit={(event) => void create(event)}>
        <div>
          <label className="label" htmlFor="setup-name">
            الاسم
          </label>
          <div className="relative">
            <UserRound size={16} className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
            <input
              id="setup-name"
              className="input pr-10"
              required
              autoComplete="name"
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          </div>
        </div>

        <div>
          <label className="label" htmlFor="setup-email">
            البريد الإلكتروني
          </label>
          <div className="relative">
            <Mail size={16} className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
            <input
              id="setup-email"
              type="email"
              dir="ltr"
              className="input pr-10 text-start"
              required
              autoComplete="email"
              value={email}
              onChange={(event) => setEmail(event.target.value)}
            />
          </div>
        </div>

        <div>
          <label className="label" htmlFor="setup-phone">
            رقم الموبايل
          </label>
          <div className="relative">
            <Phone size={16} className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
            <input
              id="setup-phone"
              type="tel"
              dir="ltr"
              inputMode="tel"
              className="input pr-10 text-start"
              placeholder="01012345678"
              autoComplete="tel"
              value={phone}
              onChange={(event) => setPhone(event.target.value)}
            />
          </div>
          {phoneError === null ? (
            <p className="mt-1.5 text-[12px] text-[var(--muted)]">اكتبه كما تكتبه عادةً، مثل 01012345678 — ويُستخدم لاحقًا للتنبيهات.</p>
          ) : (
            <p className="mt-1.5 text-[12px] text-[var(--alert)]">{phoneError}</p>
          )}
        </div>

        <div>
          <div className="mb-1.5 flex items-baseline justify-between gap-3">
            <label className="label mb-0" htmlFor="setup-password">
              كلمة المرور
            </label>
            <span className="text-[12px] text-[var(--muted)]">8 أحرف على الأقل</span>
          </div>
          <div className="relative">
            <input
              id="setup-password"
              type={showPassword ? "text" : "password"}
              dir="ltr"
              className="input pr-11 text-start"
              minLength={12}
              required
              autoComplete="new-password"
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
          <label className="label" htmlFor="setup-confirm">
            تأكيد كلمة المرور
          </label>
          <input
            id="setup-confirm"
            type={showPassword ? "text" : "password"}
            dir="ltr"
            className="input text-start"
            minLength={12}
            required
            autoComplete="new-password"
            value={confirmation}
            onChange={(event) => setConfirmation(event.target.value)}
          />
        </div>

        {failure !== null && (
          <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]" role="alert">
            {failure}
          </p>
        )}

        <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={busy}>
          <span>{busy ? "جارٍ الإنشاء…" : "أنشئ الحساب وابدأ"}</span>
          <span className="grid size-7 place-items-center rounded-full bg-white/15">
            <ArrowLeft size={16} />
          </span>
        </button>
      </form>
    </DoorShell>
  );
}
