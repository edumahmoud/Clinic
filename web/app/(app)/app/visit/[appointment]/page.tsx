import Link from "next/link";
import { redirect } from "next/navigation";

import { Badge, Card, buttonClass } from "@/components/ui";
import { VisitActions } from "@/components/visit-actions";
import { primaryProvider } from "@/lib/catalogue";
import { loadVisit } from "@/lib/actions/staff-visit";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("visit.facts");

function when(value: string, locale: "ar" | "en"): string {
  const date = new Date(value.replace(" ", "T"));

  if (Number.isNaN(date.getTime())) {
    return value;
  }

  return new Intl.DateTimeFormat(locale === "en" ? "en-GB" : "ar-EG", {
    dateStyle: "full",
    timeStyle: "short",
    timeZone: "Africa/Cairo",
  }).format(date);
}

/**
 * The screen behind a row on the desk's list: who, when, where, what is owed, and the
 * receipt. Nothing clinical — the note, the diagnosis and the plan belong to the visit's
 * doctor, and the API does not hand them to this screen at all.
 */
export default async function VisitPage({ params }: { params: Promise<{ appointment: string }> }) {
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

  const { appointment } = await params;
  const visit = await loadVisit(primary.provider_id, appointment);

  if (visit === null) {
    return (
      <div className="flex flex-col gap-4">
        <Link href="/app/appointments" className="text-sm font-semibold text-brand hover:underline">
          {t("visit.backToDay")}
        </Link>
        <Card className="p-6 text-center text-sm text-ink-soft">{t("visit.notFound")}</Card>
      </div>
    );
  }

  const service = locale === "en" ? visit.service_name_en ?? visit.service_name_ar : visit.service_name_ar ?? visit.service_name_en;

  const facts: Array<[string, string]> = [
    [t("visit.patient"), visit.patient_name ?? "—"],
    [t("visit.phone"), visit.patient_phone ?? "—"],
    [t("visit.when"), when(visit.starts_at, locale)],
    [t("visit.where"), [visit.branch_name, visit.doctor_name].filter(Boolean).join(" · ") || "—"],
    [t("visit.service"), service ?? "—"],
    [t("visit.booking"), visit.booking_reference ?? visit.id],
  ];

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">{t("visit.facts")}</h1>
          <p className="text-sm text-ink-soft">{t("visit.noClinical")}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Badge tone="info">
            {t(`desk.statuses.${visit.status}` as never) === `desk.statuses.${visit.status}`
              ? visit.status
              : t(`desk.statuses.${visit.status}` as never)}
          </Badge>
          <Link href={`/app/receipt/${visit.id}`} className={buttonClass("primary", "sm")}>
            {t("visit.openReceipt")}
          </Link>
        </div>
      </header>

      <Card className="flex flex-col divide-y divide-line">
        {facts.map(([label, value]) => (
          <div key={label} className="flex flex-wrap items-baseline gap-2 p-3">
            <span className="w-32 shrink-0 text-xs font-semibold text-ink-muted">{label}</span>
            <span className="min-w-0 flex-1 text-sm">
              {label === t("visit.phone") ? <span className="ltr-island">{value}</span> : value}
            </span>
          </div>
        ))}
        <div className="flex flex-wrap items-baseline gap-2 p-3">
          <span className="w-32 shrink-0 text-xs font-semibold text-ink-muted">{t("visit.payment")}</span>
          <span className="min-w-0 flex-1 text-sm">
            {visit.payment_state === null || visit.payment_state === ""
              ? "—"
              : t(`desk.payments.${visit.payment_state}` as never) === `desk.payments.${visit.payment_state}`
                ? visit.payment_state
                : t(`desk.payments.${visit.payment_state}` as never)}
            {` · `}<span className="ltr-island num">{(visit.price_minor / 100).toFixed(2)} {visit.currency}</span>
          </span>
        </div>
      </Card>

      <Card className="flex flex-col gap-3 p-4">
        <span className="text-xs font-semibold text-ink-muted">{t("visit.actions")}</span>
        <VisitActions
          provider={primary.provider_id}
          appointment={visit.id}
          status={visit.status}
          locale={locale}
        />
        <div className="flex flex-wrap gap-2">
          <Link href="/app/appointments" className={buttonClass("secondary", "sm")}>
            {t("visit.backToDay")}
          </Link>
        </div>
      </Card>
    </div>
  );
}
