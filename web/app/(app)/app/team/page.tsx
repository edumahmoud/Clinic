import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { TeamManager, type Member } from "@/components/team-manager";
import { apiFetch } from "@/lib/api";
import { loadCatalogue, primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("team.title");

export default async function TeamPage() {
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

  const [catalogue, members] = await Promise.all([
    loadCatalogue(session.token, primary.provider_id),
    apiFetch<{ data: Member[] }>(`/api/v1/providers/${primary.provider_id}/members`, { token: session.token }),
  ]);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("team.title")}</h1>
        <p className="text-sm text-ink-soft">{t("team.hint")}</p>
      </header>

      <TeamManager
        provider={primary.provider_id}
        members={members.ok ? members.data.data : []}
        branches={catalogue.branches}
        specialties={catalogue.specialties}
        locale={locale}
      />
    </div>
  );
}
