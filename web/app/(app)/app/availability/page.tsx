import { redirect } from "next/navigation";

import { DoctorDiary } from "@/components/doctor-diary";
import { loadDiary } from "@/lib/actions/diary";
import { primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("diary.title");

function todayInClinic(): string {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
}

export default async function AvailabilityPage() {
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

  const diary = await loadDiary();

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("diary.title")}</h1>
        <p className="text-sm text-ink-soft">{t("diary.hint")}</p>
      </header>

      <DoctorDiary locale={locale} initial={diary.ok ? diary.offerings : []} today={todayInClinic()} />
    </div>
  );
}
