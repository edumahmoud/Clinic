import Link from "next/link";

import { buttonClass } from "@/components/ui";
import { primaryProvider } from "@/lib/catalogue";

import { InboxList } from "@/components/inbox-list";
import { loadInbox } from "@/lib/actions/notifications";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("inbox.title");

export default async function NotificationsPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const { locale } = await readPrefs();
  const t = translator(locale);
  const [items, memberships] = await Promise.all([loadInbox(), readMemberships(session.token)]);
  const canCompose = primaryProvider(memberships)?.roles.includes("provider_supervisor") === true;

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("inbox.title")}</h1>
        <p className="text-sm text-ink-soft">{t("inbox.hint")}</p>
      </header>

      {canCompose ? <Link href="/app/notifications/compose" className={`${buttonClass("secondary", "sm")} self-start`}>{t("broadcast.compose")}</Link> : null}
      <InboxList locale={locale} initial={items} />
    </div>
  );
}
