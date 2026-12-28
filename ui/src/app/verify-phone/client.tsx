"use client";

import { ArrowLeft, Check, Phone, ShieldCheck } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { DoorShell } from "@/components/door";
import { normalisePhone } from "@/lib/phone";
import { useSession } from "@/components/session";
import { afterVerifyTarget } from "@/lib/after-verify";

type Step = "phone" | "code";

/**
 * The number on the account, proved before anything else opens.
 *
 * A founder types their number on the setup screen, and nothing has proved that number is
 * theirs: a digit typed wrong sends every later code to a stranger, and a centre whose
 * owner cannot receive a code cannot recover its own account. So the number is asked for
 * again here, a code goes to it, and only the code that comes back writes it down - the
 * same order, the same provider and the same limits a patient's registration follows.
 */
export default function VerifyPhoneClient() {
  const router = useRouter();
  const { account, reloadAccount, memberships } = useSession();
  const [step, setStep] = useState<Step>("phone");
  const [phone, setPhone] = useState(account.phone ?? "");
  const [code, setCode] = useState("");
  const [demoCode, setDemoCode] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  // The number the account already holds is the one being confirmed: it is filled in when
  // the session answers, not left for the person to retype.
  useEffect(() => {
    if (account.phone !== null && account.phone !== "") setPhone(account.phone);
  }, [account.phone]);

  // The number as the API reads it, from whatever the person typed.
  const e164 = (): string | null => {
    const result = normalisePhone(phone);

    if ("error" in result) {
      setFailure(result.error);

      return null;
    }

    return result.value;
  };

  const send = async (event: React.FormEvent): Promise<void> => {
    event.preventDefault();
    setBusy(true);
    setFailure(null);

    const number = e164();

    if (number === null) {
      setBusy(false);

      return;
    }

    const answer = await fetch("/api/proxy/auth/me/phone/code", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ phone: number }),
    }).catch(() => null);

    if (answer === null) {
      setFailure("تعذّر إرسال الرمز. حاول تاني.");
      setBusy(false);

      return;
    }

    const body = (await answer.json().catch(() => ({}))) as {
      message?: unknown;
      reason?: string;
      sent?: boolean;
      demo_code?: string;
      errors?: Record<string, string[]>;
    };

    // A deployment with no message provider answers 502 and still hands back the code it
    // wrote, so the flow can be walked without a WhatsApp message. That code is the
    // answer, not a failure: the screen moves to its own step and shows it.
    const demo = typeof body.demo_code === "string" ? body.demo_code : null;

    if (!answer.ok && demo === null) {
      const first = body.errors === undefined ? undefined : Object.values(body.errors)[0]?.[0];
      const said = typeof body.message === "string" && body.message.trim() !== "" ? body.message : null;
      setFailure(first ?? said ?? "لم يُرسل الرمز. راجع الرقم وحاول مرة أخرى.");
      setBusy(false);

      return;
    }

    setDemoCode(demo);
    setStep("code");
    setBusy(false);
  };

  const verify = async (event: React.FormEvent): Promise<void> => {
    event.preventDefault();
    setBusy(true);
    setFailure(null);

    const number = e164();

    if (number === null) {
      setBusy(false);

      return;
    }

    const answer = await fetch("/api/proxy/auth/me/phone/verify", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ phone: number, code: code.trim() }),
    }).catch(() => null);

    if (answer === null) {
      setFailure("تعذّر إرسال الرمز. حاول تاني.");
      setBusy(false);

      return;
    }

    const body = (await answer.json().catch(() => ({}))) as { message?: string; verified?: boolean };

    if (!answer.ok || body.verified !== true) {
      setFailure(body.message ?? "الرمز غير صحيح. راجع الأرقام وحاول مرة أخرى.");
      setBusy(false);

      return;
    }

    // The centres as they are *now*: the number was just verified, and the list read
    // before this moment was refused for that reason. Routing on the old list sent a
    // member with a centre to the setup step and left them there until a reload.
    const centres = await reloadAccount().catch(() => null);

    // A centre of its own is the next step when the account has none; otherwise the day.
    router.replace(afterVerifyTarget(centres));
  };

  return (
    <DoorShell
      title="أكّد رقم موبايلك"
      body="رقمك هو مفتاح حسابك: عليه يصلك رمز الدخول، وبه تستعيد الحساب لو نسيت كلمة المرور."
      steps={["الرقم", "الرمز", "المركز"]}
      active={step === "phone" ? 0 : 1}
      panelLabel="خطوة الأمان"
      panelLead="قبل أن يبدأ العمل"
      panelTitle="الرقم الذي"
      panelAccent="يعرفك."
      panelBody="نرسل رمزًا من ستة أرقام إلى رقمك على واتساب. لا يُحفظ الرقم على الحساب إلا بعد أن يعود الرمز صحيحًا، فالرقم الذي كُتب بالخطأ لا يصبح مفتاحًا لأحد."
      panelFooter="رمز واحد كل دقيقة، وخمسة في الساعة، وصلاحية عشر دقائق. الرمز لا يُكتب في أي سجل."
    >
      {step === "phone" ? (
        <form className="space-y-4" onSubmit={(event) => void send(event)}>
          <div>
            <label className="label" htmlFor="phone">
              رقم الموبايل بالصيغة الدولية
            </label>
            <div className="relative">
              <Phone size={16} className="pointer-events-none absolute start-3 top-3.5 text-[var(--muted)]" />
              <input
                id="phone"
                dir="ltr"
                className="input ps-10 text-start"
                placeholder="01012345678"
                autoComplete="tel"
                required
                value={phone}
                onChange={(event) => setPhone(event.target.value)}
              />
            </div>
            <p className="mt-1.5 text-[12px] text-[var(--muted)]">مثال: ‎+201001234567‎ — البداية بكود الدولة.</p>
          </div>

          {failure === null ? null : (
            <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]" role="alert">
              {failure}
            </p>
          )}

          <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={busy}>
            <span>{busy ? "جارٍ الإرسال…" : "أرسل الرمز"}</span>
            <span className="grid size-7 place-items-center rounded-full bg-white/15">
              <ArrowLeft size={16} />
            </span>
          </button>
        </form>
      ) : (
        <form className="space-y-4" onSubmit={(event) => void verify(event)}>
          <p className="rounded-xl bg-[var(--wash)] px-3 py-2 text-[12px] leading-5 text-[var(--muted-strong)]">
            أرسلنا رمزًا من ستة أرقام إلى <span dir="ltr" className="font-bold">{phone}</span>. إن لم يصل، راجع الرقم أو اطلب رمزًا آخر بعد دقيقة.
          </p>

          {demoCode === null ? null : (
            <p className="rounded-xl border border-[var(--amber-line)] bg-[var(--amber-soft)] px-3 py-2 text-[12px] text-[var(--amber)]">
              نسخة تجريبية بلا مزوّد رسائل: الرمز هو <span dir="ltr" className="font-bold">{demoCode}</span>.
            </p>
          )}

          <div>
            <label className="label" htmlFor="code">
              الرمز
            </label>
            <input
              id="code"
              dir="ltr"
              inputMode="numeric"
              maxLength={6}
              className="input text-center text-[20px] tracking-[0.4em]"
              placeholder="000000"
              required
              value={code}
              onChange={(event) => setCode(event.target.value.replace(/\D/g, ""))}
            />
          </div>

          {failure === null ? null : (
            <p className="rounded-xl border border-[var(--alert-line)] bg-[var(--alert-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--alert)]" role="alert">
              {failure}
            </p>
          )}

          <button type="submit" className="btn btn-primary w-full justify-between py-3.5 text-[15px]" disabled={busy}>
            <span>{busy ? "جارٍ التأكيد…" : "أكّد الرقم"}</span>
            <span className="grid size-7 place-items-center rounded-full bg-white/15">
              <Check size={16} />
            </span>
          </button>

          <button
            type="button"
            onClick={() => {
              setStep("phone");
              setCode("");
              setFailure(null);
            }}
            className="btn btn-ghost w-full"
          >
            <ShieldCheck size={14} /> غيّر الرقم أو أعد الإرسال
          </button>
        </form>
      )}
    </DoorShell>
  );
}
