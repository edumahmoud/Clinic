import { redirect } from "next/navigation";

import { ReminderSettings } from "@/components/reminder-settings";
import { loadProvider } from "@/lib/actions/provider";
import { primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("reminders.title");

export default async function RemindersPage() {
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
        <h1 className="text-2xl font-semibold tracking-tight">{t("reminders.title")}</h1>
        <p className="text-sm text-ink-soft">{t("reminders.hint")}</p>
      </header>

      <ReminderSettings provider={primary.provider_id} locale={locale} hours={profile?.reminder_hours ?? []} />
    </div>
  );
}
