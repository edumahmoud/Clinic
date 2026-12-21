import Link from "next/link";
import { redirect } from "next/navigation";

import { AppointmentsBoard } from "@/components/appointments-board";
import { loadAppointments } from "@/lib/actions/appointments";
import { loadCatalogue, primaryProvider } from "@/lib/catalogue";
import { buttonClass } from "@/components/ui";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("desk.title");

function todayInClinic(): string {
  // The desk works the clinic's own calendar day, not the server's.
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
}

export default async function AppointmentsPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const memberships = await readMemberships(session.token);
  const primary = primaryProvider(memberships);
  const { locale } = await readPrefs();
  const t = translator(locale);

  const mayWork =
    primary !== null &&
    (primary.roles.includes("provider_supervisor") || primary.capabilities.includes("operations"));

  if (primary === null || !mayWork) {
    redirect("/app");
  }

  const today = todayInClinic();
  const [catalogue, listed] = await Promise.all([
    loadCatalogue(session.token, primary.provider_id),
    loadAppointments({ provider: primary.provider_id, from: today, to: today }),
  ]);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">{t("desk.title")}</h1>
          <p className="text-sm text-ink-soft">{t("desk.hint")}</p>
        </div>
        <Link href="/app/appointments/book" className={buttonClass("primary", "sm")}>
          {t("desk.book")}
        </Link>
      </header>

      <AppointmentsBoard
        provider={primary.provider_id}
        locale={locale}
        branches={catalogue.branches.map((branch) => ({ id: branch.id, name: branch.name }))}
        doctors={catalogue.doctors.map((doctor) => ({ id: doctor.id, name: doctor.name }))}
        initial={listed.ok ? { appointments: listed.appointments, total: listed.total } : { appointments: [], total: 0 }}
        today={today}
      />
    </div>
  );
}
