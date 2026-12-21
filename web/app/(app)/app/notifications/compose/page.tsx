import Link from "next/link";
import { redirect } from "next/navigation";

import { BroadcastComposer } from "@/components/broadcast-composer";
import { buttonClass } from "@/components/ui";
import { loadCatalogue, primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("broadcast.compose");

export default async function ComposePage() {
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

  const catalogue = await loadCatalogue(session.token, primary.provider_id);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">{t("broadcast.compose")}</h1>
          <p className="text-sm text-ink-soft">{t("broadcast.hint")}</p>
        </div>
        <Link href="/app/notifications" className={buttonClass("ghost", "sm")}>
          {t("inbox.title")}
        </Link>
      </header>

      <BroadcastComposer
        provider={primary.provider_id}
        locale={locale}
        branches={catalogue.branches.map((branch) => ({ id: branch.id, name: branch.name }))}
        doctors={catalogue.doctors.map((doctor) => ({ id: doctor.id, name: doctor.name }))}
      />
    </div>
  );
}
