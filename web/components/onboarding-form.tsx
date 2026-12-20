"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { translator, type Locale } from "@/lib/i18n";

import { PasswordInput } from "./password-input";
import { Alert, Field, buttonClass, inputClass } from "./ui";

type Step = "phone" | "code" | "password";

const TOTAL_STEPS = 3;

export function OnboardingForm({ locale, startAt }: { locale: Locale; startAt: Step }) {
  const t = translator(locale);
  const router = useRouter();

  const [step, setStep] = useState<Step>(startAt);
  const [phone, setPhone] = useState("");
  const [code, setCode] = useState("");
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [demoCode, setDemoCode] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const stepNumber = step === "phone" ? 1 : step === "code" ? 2 : 3;

  async function call(path: string, body: unknown) {
    setBusy(true);
    setError(null);

    try {
      const response = await fetch(path, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(body),
      });

      const payload = (await response.json().catch(() => ({}))) as {
        ok?: boolean;
        sent?: boolean;
        demoCode?: string | null;
        errors?: Record<string, string[]>;
        reason?: string;
      };

      return { response, payload };
    } catch {
      setError(t("error.unreachable"));

      return null;
    } finally {
      setBusy(false);
    }
  }

  async function sendCode(event?: React.FormEvent) {
    event?.preventDefault();

    if (busy) {
      return;
    }

    const answer = await call("/api/onboarding/code", { phone });

    if (answer === null) {
      return;
    }

    if (!answer.response.ok || answer.payload.ok !== true) {
      const field = answer.payload.errors?.phone;

      setError(
        field !== undefined
          ? t("onboarding.errorPhone")
          : answer.response.status === 429
            ? t("onboarding.errorTooSoon")
            : answer.response.status === 503
              ? t("error.unreachable")
              : t("error.generic"),
      );

      return;
    }

    setDemoCode(answer.payload.demoCode ?? null);
    setNotice(answer.payload.sent === true ? t("onboarding.codeSent") : t("onboarding.codeFailed"));
    setStep("code");
  }

  async function verify(event: React.FormEvent) {
    event.preventDefault();

    if (busy) {
      return;
    }

    const answer = await call("/api/onboarding/verify", { phone, code });

    if (answer === null) {
      return;
    }

    if (!answer.response.ok || answer.payload.ok !== true) {
      setError(
        answer.payload.errors?.code !== undefined
          ? t("onboarding.errorCode")
          : answer.response.status === 503
            ? t("error.unreachable")
            : t("error.generic"),
      );

      return;
    }

    setNotice(t("onboarding.phoneConfirmed"));
    setStep("password");
  }

  async function savePassword(event: React.FormEvent) {
    event.preventDefault();

    if (busy) {
      return;
    }

    if (password !== confirmation) {
      setError(t("onboarding.errorMismatch"));

      return;
    }

    const answer = await call("/api/onboarding/password", {
      password,
      password_confirmation: confirmation,
    });

    if (answer === null) {
      return;
    }

    if (!answer.response.ok || answer.payload.ok !== true) {
      const fields = answer.payload.errors ?? {};

      setError(
        fields.password !== undefined
          ? t("onboarding.errorPassword")
          : answer.payload.reason === "phone_unverified"
            ? t("onboarding.errorPhone")
            : answer.response.status === 503
              ? t("error.unreachable")
              : t("error.generic"),
      );

      return;
    }

    router.replace("/app");
    router.refresh();
  }

  return (
    <div className="mt-5 flex flex-col gap-4">
      <div className="flex items-center gap-2" aria-hidden="true">
        {[1, 2, 3].map((index) => (
          <span
            key={index}
            className={
              index <= stepNumber
                ? "h-1.5 flex-1 rounded-full bg-brand"
                : "h-1.5 flex-1 rounded-full bg-line-soft"
            }
          />
        ))}
      </div>
      <p className="text-xs font-semibold text-ink-muted">
        {t("onboarding.step", { current: stepNumber, total: TOTAL_STEPS })}
      </p>

      {notice !== null ? <Alert tone="info">{notice}</Alert> : null}
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      {step === "phone" ? (
        <form onSubmit={sendCode} className="flex flex-col gap-4" noValidate>
          <Field label={t("onboarding.phone")} htmlFor="phone">
            <input
              id="phone"
              type="tel"
              dir="ltr"
              inputMode="tel"
              autoComplete="tel"
              placeholder={t("onboarding.phonePlaceholder")}
              required
              value={phone}
              onChange={(event) => setPhone(event.target.value)}
              className={inputClass}
            />
          </Field>

          <button type="submit" className={buttonClass("primary")} disabled={busy} aria-busy={busy}>
            {busy ? t("loading") : t("onboarding.sendCode")}
          </button>
        </form>
      ) : null}

      {step === "code" ? (
        <form onSubmit={verify} className="flex flex-col gap-4" noValidate>
          <Field label={t("onboarding.code")} htmlFor="code">
            <input
              id="code"
              type="text"
              dir="ltr"
              inputMode="numeric"
              autoComplete="one-time-code"
              required
              value={code}
              onChange={(event) => setCode(event.target.value)}
              className={inputClass}
            />
          </Field>

          {demoCode !== null ? (
            <p className="text-sm text-ink-soft">
              {t("onboarding.demoCode")} <strong className="ltr-island num">{demoCode}</strong>
            </p>
          ) : null}

          <div className="flex gap-2">
            <button type="submit" className={buttonClass("primary")} disabled={busy} aria-busy={busy}>
              {busy ? t("loading") : t("onboarding.confirm")}
            </button>
            <button type="button" className={buttonClass("secondary")} onClick={() => void sendCode()} disabled={busy}>
              {t("onboarding.resend")}
            </button>
          </div>
        </form>
      ) : null}

      {step === "password" ? (
        <form onSubmit={savePassword} className="flex flex-col gap-4" noValidate>
          <Field label={t("onboarding.newPassword")} htmlFor="new-password" hint={t("onboarding.errorPassword")}>
            <PasswordInput
              id="new-password"
              autoComplete="new-password"
              minLength={12}
              required
              value={password}
              onChange={setPassword}
              showLabel={t("password.show")}
              hideLabel={t("password.hide")}
            />
          </Field>

          <Field label={t("onboarding.confirmPassword")} htmlFor="confirm-password">
            <PasswordInput
              id="confirm-password"
              autoComplete="new-password"
              minLength={12}
              required
              value={confirmation}
              onChange={setConfirmation}
              showLabel={t("password.show")}
              hideLabel={t("password.hide")}
            />
          </Field>

          <button type="submit" className={buttonClass("primary")} disabled={busy} aria-busy={busy}>
            {busy ? t("loading") : t("onboarding.finish")}
          </button>
        </form>
      ) : null}
    </div>
  );
}
