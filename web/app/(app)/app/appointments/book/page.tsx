import { redirect } from "next/navigation";

import { DeskBooking } from "@/components/desk-booking";
import type { OfferingChoice } from "@/components/booking-picker";
import { apiFetch } from "@/lib/api";
import { primaryProvider } from "@/lib/catalogue";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("desk.bookTitle");

type OfferingsResponse = {
  services?: Array<{ id: string; name_ar: string }>;
  offerings?: Array<{
    id: string;
    service_id: string;
    doctor_name: string | null;
    branch_name: string | null;
    branch_id: string | null;
    duration_minutes: number;
    price_minor: number;
    currency: string;
  }>;
};

export default async function DeskBookingPage() {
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

  const result = await apiFetch<OfferingsResponse>(
    `/api/v1/marketplace/providers/${primary.provider_id}/offerings`,
    { token: session.token },
  );

  const serviceNames = new Map<string, string>();

  for (const service of result.ok ? (result.data.services ?? []) : []) {
    serviceNames.set(service.id, service.name_ar);
  }

  const choices: OfferingChoice[] = (result.ok ? (result.data.offerings ?? []) : []).map((offering) => ({
    id: offering.id,
    service: serviceNames.get(offering.service_id) ?? "—",
    doctor: offering.doctor_name ?? "—",
    branch: offering.branch_name,
    branchId: offering.branch_id,
    price: `${(offering.price_minor / 100).toFixed(2)} ${offering.currency}`,
    duration: offering.duration_minutes,
  }));

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("desk.bookTitle")}</h1>
        <p className="text-sm text-ink-soft">{t("desk.bookHint")}</p>
      </header>

      <DeskBooking provider={primary.provider_id} locale={locale} offerings={choices} />
    </div>
  );
}
