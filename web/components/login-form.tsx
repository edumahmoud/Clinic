"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { translator, type Locale } from "@/lib/i18n";

import { PasswordInput } from "./password-input";
import { Alert, Field, buttonClass, inputClass } from "./ui";

export function LoginForm({ locale }: { locale: Locale }) {
  const t = translator(locale);
  const router = useRouter();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (busy) {
      return;
    }

    setBusy(true);
    setError(null);

    try {
      const response = await fetch("/api/session", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email, password }),
      });

      const payload = (await response.json().catch(() => ({}))) as { ok?: boolean; next?: string };

      if (!response.ok || payload.ok !== true) {
        setError(
          response.status === 429
            ? t("login.errorThrottled")
            : response.status === 422 || response.status === 401
              ? t("login.errorCredentials")
              : response.status === 503
                ? t("error.unreachable")
                : t("login.errorGeneric"),
        );

        return;
      }

      router.replace(payload.next ?? "/app");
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

      <Field label={t("email")} htmlFor="email">
        <input
          id="email"
          name="email"
          type="email"
          dir="ltr"
          autoComplete="username"
          required
          value={email}
          onChange={(event) => setEmail(event.target.value)}
          className={inputClass}
        />
      </Field>

      <Field label={t("password")} htmlFor="password">
        <PasswordInput
          id="password"
          name="password"
          autoComplete="current-password"
          required
          value={password}
          onChange={setPassword}
          showLabel={t("password.show")}
          hideLabel={t("password.hide")}
        />
      </Field>

      <button type="submit" className={buttonClass("primary")} disabled={busy} aria-busy={busy}>
        {busy ? t("loading") : t("login.submit")}
      </button>
    </form>
  );
}
