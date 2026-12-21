import { redirect } from "next/navigation";

import { DoctorQueue } from "@/components/doctor-queue";
import { loadDoctorDay } from "@/lib/actions/doctor";
import { primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("doctor.title");

function todayInClinic(): string {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
}

export default async function DoctorPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const memberships = await readMemberships(session.token);
  const primary = primaryProvider(memberships);
  const { locale } = await readPrefs();
  const t = translator(locale);

  if (primary === null || !primary.roles.includes("doctor")) {
    redirect("/app");
  }

  const today = todayInClinic();
  const day = await loadDoctorDay(today, today);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("doctor.title")}</h1>
        <p className="text-sm text-ink-soft">{t("doctor.hint")}</p>
      </header>

      <DoctorQueue locale={locale} initial={day.ok ? day.visits : []} today={today} />
    </div>
  );
}
