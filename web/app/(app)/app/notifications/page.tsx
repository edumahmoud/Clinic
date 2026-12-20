import { redirect } from "next/navigation";

import { InboxList } from "@/components/inbox-list";
import { loadInbox } from "@/lib/actions/notifications";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("inbox.title");

export default async function NotificationsPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const { locale } = await readPrefs();
  const t = translator(locale);
  const items = await loadInbox();

  if (session.kind !== "ready") {
    redirect("/login");
  }

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("inbox.title")}</h1>
        <p className="text-sm text-ink-soft">{t("inbox.hint")}</p>
      </header>

      <InboxList locale={locale} initial={items} />
    </div>
  );
}
