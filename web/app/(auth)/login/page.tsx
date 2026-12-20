import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { LoginForm } from "@/components/login-form";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("signIn");

export default async function LoginPage() {
  const session = await readSession();

  if (session.kind === "ready") {
    redirect("/app");
  }

  if (session.kind === "blocked") {
    redirect(session.blocked === "phone" ? "/onboarding" : "/password");
  }

  const { locale } = await readPrefs();
  const t = translator(locale);

  return (
    <div className="rounded-panel border border-line bg-surface p-7 shadow-panel">
      <div className="mx-auto mb-5 h-[3px] w-11 rounded-full bg-brand" aria-hidden="true" />
      <h1 className="text-center text-[22px] font-bold leading-tight">{t("signIn")}</h1>
      <p className="mt-2 text-center text-[13.5px] text-ink-soft">{t("login.sub")}</p>

      <LoginForm locale={locale} />

      <p className="mt-4 text-center text-[13px] leading-relaxed text-ink-soft">{t("login.forgot")}</p>
      <p className="mt-2 text-center text-[12.5px] leading-relaxed text-ink-muted">{t("login.hint")}</p>
      <p className="mt-3 text-center text-[12.5px] leading-relaxed text-ink-muted">{t("login.patientOnly")}</p>
    </div>
  );
}
