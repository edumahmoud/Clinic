import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { PasswordForm } from "@/components/password-form";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("password.title");

export default async function PasswordPage() {
  const session = await readSession();

  if (session.kind === "anonymous") {
    redirect("/login");
  }

  if (session.kind === "ready") {
    redirect("/app");
  }

  if (session.kind === "blocked" && session.blocked === "phone") {
    redirect("/onboarding");
  }

  const { locale } = await readPrefs();
  const t = translator(locale);

  return (
    <div className="rounded-panel border border-line bg-surface p-7 shadow-panel">
      <h1 className="text-[21px] font-bold">{t("password.title")}</h1>
      <p className="mt-2 text-[13.5px] leading-relaxed text-ink-soft">{t("password.hint")}</p>

      <PasswordForm locale={locale} />
    </div>
  );
}
