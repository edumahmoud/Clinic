import Link from "next/link";
import { redirect } from "next/navigation";

import { VisitDetail } from "@/components/visit-detail";
import { buttonClass } from "@/components/ui";
import { loadDoctorDay } from "@/lib/actions/doctor";
import { loadRecord } from "@/lib/actions/visit";
import { primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("visit.title");

function todayInClinic(): string {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
}

export default async function VisitPage({
  params,
  searchParams,
}: {
  params: Promise<{ appointment: string }>;
  searchParams: Promise<{ date?: string }>;
}) {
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

  const { appointment } = await params;
  const { date } = await searchParams;
  const day = date ?? todayInClinic();

  const listed = await loadDoctorDay(day, day);
  const visit = listed.ok ? listed.visits.find((row) => row.id === appointment) : undefined;

  if (visit === undefined) {
    return (
      <div className="flex flex-col gap-4">
        <p className="text-sm text-ink-soft">{t("visit.notFound")}</p>
        <Link href="/app/doctor" className={buttonClass("secondary", "sm")}>
          {t("visit.back")}
        </Link>
      </div>
    );
  }

  const record = await loadRecord(visit.provider_id, appointment);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">{t("visit.title")}</h1>
          <p className="text-sm text-ink-soft">{t("doctor.hint")}</p>
        </div>
        <Link href="/app/doctor" className={buttonClass("ghost", "sm")}>
          {t("visit.back")}
        </Link>
      </header>

      <VisitDetail
        provider={visit.provider_id}
        appointment={appointment}
        locale={locale}
        patientName={visit.patient_name}
        serviceName={visit.service_name_ar ?? visit.service_name_en ?? null}
        startsAt={visit.starts_at}
        record={record.ok ? (record.record ?? null) : null}
      />
    </div>
  );
}
