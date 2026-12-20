import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { ServicesManager } from "@/components/services-manager";
import { Card } from "@/components/ui";
import { loadCatalogue, primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("services.title");

export default async function ServicesPage() {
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

  const catalogue = await loadCatalogue(session.token, primary.provider_id);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("services.title")}</h1>
        <p className="text-sm text-ink-soft">{t("services.hint")}</p>
      </header>

      {catalogue.services.length === 0 && catalogue.categories.length === 0 ? (
        <Card className="p-6 text-sm text-ink-soft">{t("services.noServices")}</Card>
      ) : null}

      <ServicesManager
        provider={primary.provider_id}
        services={catalogue.services}
        categories={catalogue.categories}
        locale={locale}
      />
    </div>
  );
}
