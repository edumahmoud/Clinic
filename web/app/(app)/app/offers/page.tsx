import { redirect } from "next/navigation";

import { OffersManager } from "@/components/offers-manager";
import { loadOffers } from "@/lib/actions/offers";
import { primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("offers.title");

function today(): string {
  const now = new Date();

  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
}

export default async function OffersPage() {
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

  const loaded = await loadOffers(primary.provider_id);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("offers.title")}</h1>
        <p className="text-sm text-ink-soft">{t("offers.hint")}</p>
      </header>

      <OffersManager
        provider={primary.provider_id}
        locale={locale}
        initial={loaded.offers}
        form={loaded.form}
        today={today()}
      />
    </div>
  );
}
