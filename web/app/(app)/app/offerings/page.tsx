import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { OfferingsManager } from "@/components/offerings-manager";
import { loadCatalogue, loadOfferings, primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("offerings.title");

export default async function OfferingsPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const memberships = await readMemberships(session.token);
  const primary = primaryProvider(memberships);
  const { locale } = await readPrefs();
  const t = translator(locale);

  const mayManage =
    primary !== null &&
    (primary.roles.includes("provider_supervisor") ||
      primary.capabilities.includes("staff") ||
      primary.capabilities.includes("operations"));

  if (primary === null || !mayManage) {
    redirect("/app");
  }

  const [catalogue, offerings] = await Promise.all([
    loadCatalogue(session.token, primary.provider_id),
    loadOfferings(session.token, primary.provider_id),
  ]);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("offerings.title")}</h1>
        <p className="text-sm text-ink-soft">{t("offerings.hint")}</p>
      </header>

      <OfferingsManager
        provider={primary.provider_id}
        offerings={offerings}
        services={catalogue.services}
        doctors={catalogue.doctors}
        branches={catalogue.branches}
        locale={locale}
      />
    </div>
  );
}
