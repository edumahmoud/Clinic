import type { Metadata } from "next";

import { redirect } from "next/navigation";

import { ScheduleEditor } from "@/components/schedule-editor";
import { Card } from "@/components/ui";
import { loadCatalogue, loadOfferings, loadSchedules, primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("schedule.title");

export default async function SchedulePage({ params }: { params: Promise<{ offering: string }> }) {
  const { offering } = await params;
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const memberships = await readMemberships(session.token);
  const primary = primaryProvider(memberships);
  const { locale } = await readPrefs();
  const t = translator(locale);

  if (primary === null) {
    redirect("/app");
  }

  const [catalogue, offerings] = await Promise.all([
    loadCatalogue(session.token, primary.provider_id),
    loadOfferings(session.token, primary.provider_id),
  ]);

  const current = offerings.find((item) => item.id === offering) ?? null;

  if (current === null) {
    return (
      <div className="flex flex-col gap-4">
        <h1 className="text-2xl font-semibold tracking-tight">{t("schedule.title")}</h1>
        <Card className="p-8 text-center text-sm text-ink-soft">{t("offerings.noOfferings")}</Card>
      </div>
    );
  }

  const schedules = await loadSchedules(session.token, primary.provider_id, current.doctor_profile_id);
  const published = schedules.get(current.id) ?? null;

  const service = catalogue.services.find((item) => item.id === current.service_id) ?? null;
  const doctor = catalogue.doctors.find((item) => item.id === current.doctor_profile_id) ?? null;

  const mayManage =
    primary.roles.includes("provider_supervisor") ||
    primary.capabilities.includes("staff") ||
    primary.capabilities.includes("operations");

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("schedule.title")}</h1>
        <p className="text-sm text-ink-soft">
          {service?.name_ar ?? ""}
          {doctor !== null ? ` · ${doctor.name}` : ""}
        </p>
        <p className="text-xs text-ink-muted">{t("schedule.hint")}</p>
      </header>

      <ScheduleEditor
        provider={primary.provider_id}
        offering={current.id}
        published={published}
        readOnly={!mayManage}
        locale={locale}
      />
    </div>
  );
}
