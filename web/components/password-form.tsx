"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { translator, type Locale } from "@/lib/i18n";

import { Alert, Field, buttonClass, inputClass } from "./ui";

export function PasswordForm({ locale }: { locale: Locale }) {
  const t = translator(locale);
  const router = useRouter();
  const [current, setCurrent] = useState("");
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (busy) {
      return;
    }

    if (password !== confirmation) {
      setError(t("password.mismatch"));

      return;
    }

    setBusy(true);
    setError(null);

    try {
      const response = await fetch("/api/password", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ current_password: current, password }),
      });

      const payload = (await response.json().catch(() => ({}))) as {
        ok?: boolean;
        status?: number;
        errors?: Record<string, string[]>;
      };

      if (!response.ok || payload.ok !== true) {
        const fields = payload.errors ?? {};

        setError(
          fields.current_password !== undefined
            ? t("password.invalid")
            : fields.password !== undefined
              ? t("onboarding.errorPassword")
              : response.status === 503
                ? t("error.unreachable")
                : t("error.generic"),
        );

        return;
      }

      router.replace("/app");
      router.refresh();
    } catch {
      setError(t("error.unreachable"));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} className="mt-6 flex flex-col gap-4" noValidate>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <Field label={t("password.current")} htmlFor="current-password">
        <input
          id="current-password"
          type="password"
          dir="ltr"
          autoComplete="current-password"
          required
          value={current}
          onChange={(event) => setCurrent(event.target.value)}
          className={inputClass}
        />
      </Field>

      <Field label={t("password.new")} htmlFor="new-password" hint={t("onboarding.errorPassword")}>
        <input
          id="new-password"
          type="password"
          dir="ltr"
          autoComplete="new-password"
          minLength={12}
          required
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          className={inputClass}
        />
      </Field>

      <Field label={t("password.confirm")} htmlFor="confirm-password">
        <input
          id="confirm-password"
          type="password"
          dir="ltr"
          autoComplete="new-password"
          minLength={12}
          required
          value={confirmation}
          onChange={(event) => setConfirmation(event.target.value)}
          className={inputClass}
        />
      </Field>

      <button type="submit" className={buttonClass("primary")} disabled={busy} aria-busy={busy}>
        {busy ? t("loading") : t("password.save")}
      </button>
    </form>
  );
}
