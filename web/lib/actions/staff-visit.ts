"use server";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type VisitFacts = {
  id: string;
  patient_name: string | null;
  patient_phone: string | null;
  starts_at: string;
  status: string;
  booking_reference: string | null;
  branch_name: string | null;
  doctor_name: string | null;
  service_name_ar: string | null;
  service_name_en: string | null;
  price_minor: number;
  currency: string;
  payment_state: string | null;
  duration_minutes: number;
};

export type ReceiptEntry = {
  type: string;
  amount_minor: number;
  method: string;
  occurred_at: string;
  actor_name: string | null;
};

export type Receipt = {
  provider_name: string;
  branch_name: string;
  branch_city: string | null;
  patient_name: string | null;
  doctor_name: string | null;
  service_name: string | null;
  starts_at: string;
  booking_reference: string;
  receipt_number: string;
  currency: string;
  amount_minor: number;
  original_amount_minor: number;
  discount_minor: number;
  offer_label: string | null;
  paid_minor: number;
  refunded_minor: number;
  remaining_minor: number;
  method: string;
  entries: ReceiptEntry[];
  printed_by: string;
  printed_at: string;
};

/** One visit of the centre, for the screen behind a desk row. */
export async function loadVisit(provider: string, appointment: string): Promise<VisitFacts | null> {
  const token = await getToken();

  if (token === null) {
    return null;
  }

  const result = await apiFetch<{ data?: VisitFacts }>(`/api/v1/providers/${provider}/appointments/${appointment}`, {
    token,
  });

  return result.ok ? (result.data.data ?? null) : null;
}

/** The receipt of one visit: the same numbers the counter prints. */
export async function loadReceipt(provider: string, appointment: string): Promise<Receipt | null> {
  const token = await getToken();

  if (token === null) {
    return null;
  }

  const result = await apiFetch<{ receipt?: Receipt }>(`/api/v1/providers/${provider}/appointments/${appointment}/receipt`, {
    token,
  });

  return result.ok ? (result.data.receipt ?? null) : null;
}
