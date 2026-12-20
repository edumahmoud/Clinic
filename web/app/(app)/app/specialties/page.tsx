import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { SpecialtiesManager } from "@/components/specialties-manager";
import { loadCatalogue, primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("specialties.title");

export default async function SpecialtiesPage() {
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
        <h1 className="text-2xl font-semibold tracking-tight">{t("specialties.title")}</h1>
        <p className="text-sm text-ink-soft">{t("specialties.hint")}</p>
      </header>

      <SpecialtiesManager
        provider={primary.provider_id}
        specialties={catalogue.specialties}
        locale={locale}
      />
    </div>
  );
}
