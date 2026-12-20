import { redirect } from "next/navigation";

import { FinanceReports } from "@/components/finance-reports";
import { loadRevenue } from "@/lib/actions/finance";
import { loadCatalogue, primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("finance.title");

function day(offset = 0): string {
  const now = new Date();
  const date = new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset);

  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

export default async function FinancePage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const memberships = await readMemberships(session.token);
  const primary = primaryProvider(memberships);
  const { locale } = await readPrefs();
  const t = translator(locale);

  const maySee =
    primary !== null &&
    (primary.roles.includes("provider_supervisor") ||
      primary.capabilities.includes("finance") ||
      primary.capabilities.includes("reports"));

  if (primary === null || !maySee) {
    redirect("/app");
  }

  const from = day(-30);
  const to = day(0);
  const [catalogue, revenue] = await Promise.all([
    loadCatalogue(session.token, primary.provider_id),
    loadRevenue(primary.provider_id, { from, to }),
  ]);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("finance.title")}</h1>
        <p className="text-sm text-ink-soft">{t("finance.hint")}</p>
      </header>

      <FinanceReports
        provider={primary.provider_id}
        locale={locale}
        branches={catalogue.branches.map((branch) => ({ id: branch.id, name: branch.name }))}
        initial={revenue.ok ? revenue.revenue : { periods: [], totals: [] }}
        range={{ from, to }}
      />
    </div>
  );
}
