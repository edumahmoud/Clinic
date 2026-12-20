import Link from "next/link";
import { redirect } from "next/navigation";

import { PrintButton } from "@/components/print-button";
import { Card, buttonClass } from "@/components/ui";
import { primaryProvider } from "@/lib/catalogue";
import { loadReceipt } from "@/lib/actions/staff-visit";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

/** A word the platform knows, or the raw value when it does not. */
function said(t: ReturnType<typeof translator>, key: string, raw: string): string {
  const word = t(key as Parameters<typeof t>[0]);

  return word === key ? raw : word;
}

export const generateMetadata = () => pageMetadata("receipt.title");

function when(value: string, locale: "ar" | "en", withTime: boolean): string {
  const date = new Date(value.replace(" ", "T"));

  if (Number.isNaN(date.getTime())) {
    return value;
  }

  return new Intl.DateTimeFormat(locale === "en" ? "en-GB" : "ar-EG", {
    dateStyle: "medium",
    ...(withTime ? { timeStyle: "short" as const } : {}),
    timeZone: "Africa/Cairo",
  }).format(date);
}

/**
 * The receipt the patient keeps, drawn by the app from the same numbers the counter
 * prints. Money only: what was collected, by whom and how — never a clinical word.
 */
export default async function ReceiptPage({ params }: { params: Promise<{ appointment: string }> }) {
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
  const receipt = await loadReceipt(primary.provider_id, appointment);

  if (receipt === null) {
    return (
      <div className="flex flex-col gap-4">
        <Link href={`/app/visit/${appointment}`} className="text-sm font-semibold text-brand hover:underline">
          {t("receipt.back")}
        </Link>
        <Card className="p-6 text-center text-sm text-ink-soft">{t("visit.notFound")}</Card>
      </div>
    );
  }

  const money = (minor: number) => `${(minor / 100).toFixed(2)} ${receipt.currency}`;

  // Amounts are read left to right even on an RTL page.
  const amount = (minor: number) => <span className="ltr-island num">{money(minor)}</span>;

  const rows: Array<[string, string]> = [
    [t("receipt.number"), receipt.receipt_number],
    [t("receipt.booking"), receipt.booking_reference],
    [t("receipt.patient"), receipt.patient_name ?? "—"],
    [t("receipt.doctor"), receipt.doctor_name ?? "—"],
    [t("receipt.service"), receipt.service_name ?? "—"],
    [t("receipt.visitTime"), when(receipt.starts_at, locale, true)],
    [t("receipt.method"), said(t, `receipt.methods.${receipt.method}`, receipt.method)],
  ];

  return (
    <div className="mx-auto flex w-full max-w-2xl flex-col gap-4 print:max-w-none">
      <header className="flex flex-wrap items-start justify-between gap-3 print:hidden">
        <div className="flex flex-col gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">{t("receipt.title")}</h1>
          <p className="text-sm text-ink-soft">
            {receipt.provider_name} · {receipt.branch_name}
            {receipt.branch_city === null ? "" : ` · ${receipt.branch_city}`}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <PrintButton label={t("receipt.print")} />
          <Link href={`/app/visit/${appointment}`} className={buttonClass("secondary", "sm")}>
            {t("receipt.back")}
          </Link>
        </div>
      </header>

      <Card className="flex flex-col gap-0 divide-y divide-line">
        <div className="flex flex-col gap-1 p-4">
          <strong className="text-lg">{receipt.provider_name}</strong>
          <span className="text-sm text-ink-soft">
            {receipt.branch_name}
            {receipt.branch_city === null ? "" : ` · ${receipt.branch_city}`}
          </span>
        </div>

        {rows.map(([label, value]) => (
          <div key={label} className="flex flex-wrap items-baseline gap-2 px-4 py-2">
            <span className="w-40 shrink-0 text-xs font-semibold text-ink-muted">{label}</span>
            <span className="min-w-0 flex-1 text-sm">{value}</span>
          </div>
        ))}

        {receipt.discount_minor > 0 ? (
          <>
            <div className="flex flex-wrap items-baseline gap-2 px-4 py-2">
              <span className="w-40 shrink-0 text-xs font-semibold text-ink-muted">{t("receipt.original")}</span>
              <span className="min-w-0 flex-1 text-sm line-through text-ink-muted">{amount(receipt.original_amount_minor)}</span>
            </div>
            <div className="flex flex-wrap items-baseline gap-2 px-4 py-2">
              <span className="w-40 shrink-0 text-xs font-semibold text-ink-muted">{t("receipt.discount")}</span>
              <span className="min-w-0 flex-1 text-sm">
                {amount(receipt.discount_minor)}
                {receipt.offer_label === null ? "" : ` · ${receipt.offer_label}`}
              </span>
            </div>
          </>
        ) : null}

        <div className="flex flex-wrap items-baseline gap-2 px-4 py-2">
          <span className="w-40 shrink-0 text-xs font-semibold text-ink-muted">{t("receipt.amount")}</span>
          <span className="min-w-0 flex-1 text-sm font-semibold">{amount(receipt.amount_minor)}</span>
        </div>
        <div className="flex flex-wrap items-baseline gap-2 px-4 py-2">
          <span className="w-40 shrink-0 text-xs font-semibold text-ink-muted">{t("receipt.paid")}</span>
          <span className="min-w-0 flex-1 text-sm">{amount(receipt.paid_minor)}</span>
        </div>
        {receipt.refunded_minor > 0 ? (
          <div className="flex flex-wrap items-baseline gap-2 px-4 py-2">
            <span className="w-40 shrink-0 text-xs font-semibold text-ink-muted">{t("receipt.refunded")}</span>
            <span className="min-w-0 flex-1 text-sm">{amount(receipt.refunded_minor)}</span>
          </div>
        ) : null}
        <div className="flex flex-wrap items-baseline gap-2 px-4 py-2">
          <span className="w-40 shrink-0 text-xs font-semibold text-ink-muted">{t("receipt.remaining")}</span>
          <span className="min-w-0 flex-1 text-sm font-semibold">{amount(receipt.remaining_minor)}</span>
        </div>

        {receipt.entries.length > 0 ? (
          <div className="flex flex-col gap-1 p-4">
            <span className="text-xs font-semibold text-ink-muted">{t("receipt.entryType")}</span>
            {receipt.entries.map((entry, index) => (
              <div key={`${entry.occurred_at}-${index}`} className="flex flex-wrap items-baseline gap-2 text-sm">
                <span className="w-32 shrink-0 num">{when(entry.occurred_at, locale, true)}</span>
                <span className="flex-1">
                  {said(t, `receipt.entryTypes.${entry.type}`, entry.type)}
                  {entry.actor_name === null ? "" : ` · ${entry.actor_name}`}
                </span>
                <span className="font-semibold num"><span className="ltr-island">{money(entry.amount_minor)}</span></span>
              </div>
            ))}
          </div>
        ) : null}

        <div className="flex flex-wrap items-baseline gap-2 px-4 py-2 text-xs text-ink-muted">
          <span>
            {t("receipt.printedBy")}: {receipt.printed_by} · {when(receipt.printed_at, locale, true)}
          </span>
        </div>
      </Card>
    </div>
  );
}
