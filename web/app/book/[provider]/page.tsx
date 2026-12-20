import type { Metadata } from "next";


import { BookingPicker, type OfferingChoice } from "@/components/booking-picker";
import { Card } from "@/components/ui";
import { apiFetch } from "@/lib/api";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { getToken } from "@/lib/session";

export const generateMetadata = () => pageMetadata("booking.title");

type OfferingsResponse = {
  services?: Array<{ id: string; name_ar: string }>;
  offerings?: Array<{
    id: string;
    service_id: string;
    branch_id: string | null;
    duration_minutes: number;
    price_minor: number;
    currency: string;
  }>;
};

export default async function BookingPage({ params }: { params: Promise<{ provider: string }> }) {
  const { provider } = await params;
  const token = await getToken();
  const { locale } = await readPrefs();
  const t = translator(locale);

  const result = await apiFetch<OfferingsResponse>(`/api/v1/marketplace/providers/${provider}/offerings`, {
    token,
  });

  const services = new Map<string, string>();

  for (const service of result.ok ? (result.data.services ?? []) : []) {
    services.set(service.id, service.name_ar);
  }

  const choices: OfferingChoice[] = (result.ok ? (result.data.offerings ?? []) : []).map((offering) => ({
    id: offering.id,
    service: services.get(offering.service_id) ?? "",
    doctor: "",
    branch: null,
    price: `${(offering.price_minor / 100).toFixed(2)} ${offering.currency}`,
    duration: offering.duration_minutes,
  }));

  return (
    <main className="mx-auto flex w-full max-w-[1180px] flex-col gap-5 p-6">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("booking.title")}</h1>
        <p className="text-sm text-ink-soft">{t("booking.hint")}</p>
      </header>

      {choices.length === 0 ? (
        <Card className="p-8 text-center text-sm text-ink-soft">{t("booking.pickDay")}</Card>
      ) : (
        <BookingPicker offerings={choices} locale={locale} />
      )}
    </main>
  );
}
