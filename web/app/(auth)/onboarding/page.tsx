import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { OnboardingForm } from "@/components/onboarding-form";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("onboarding.title");

export default async function OnboardingPage() {
  const session = await readSession();

  if (session.kind === "anonymous") {
    redirect("/login");
  }

  if (session.kind === "ready") {
    redirect("/app");
  }

  const { locale } = await readPrefs();
  const t = translator(locale);

  return (
    <div className="rounded-panel border border-line bg-surface p-7 shadow-panel">
      <h1 className="text-[21px] font-bold">{t("onboarding.title")}</h1>
      <p className="mt-2 text-[13.5px] leading-relaxed text-ink-soft">{t("onboarding.hint")}</p>

      <OnboardingForm locale={locale} startAt={session.blocked === "password" ? "password" : "phone"} />
    </div>
  );
}
