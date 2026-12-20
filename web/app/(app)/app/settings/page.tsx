import Link from "next/link";
import { redirect } from "next/navigation";

import { ProviderSettings } from "@/components/provider-settings";
import { loadProvider } from "@/lib/actions/provider";
import { primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("settings.title");

export default async function SettingsPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const memberships = await readMemberships(session.token);
  const primary = primaryProvider(memberships);
  const { locale } = await readPrefs();
  const t = translator(locale);

  if (primary === null || !primary.roles.includes("provider_supervisor")) {
    redirect("/app");
  }

  const profile = await loadProvider(primary.provider_id);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("settings.title")}</h1>
        <p className="text-sm text-ink-soft">{t("settings.hint")}</p>
      </header>

      <ProviderSettings provider={primary.provider_id} locale={locale} profile={profile} />

      <Link
        href="/app/settings/reminders"
        className="flex items-center justify-between gap-2 rounded-card border border-line bg-surface px-4 py-3 text-sm hover:bg-line-soft"
      >
        <span>
          <strong className="block font-semibold">{t("reminders.title")}</strong>
          <span className="block text-xs text-ink-muted">{t("reminders.hint")}</span>
        </span>
        <span className="text-ink-muted">←</span>
      </Link>
    </div>
  );
}
