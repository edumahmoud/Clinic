"use server";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type DoctorVisit = {
  id: string;
  booking_reference: string | null;
  starts_at: string;
  ends_at: string;
  status: string;
  provider_id: string;
  branch_id: string;
  patient_name: string | null;
  patient_phone: string | null;
  service_name_ar?: string | null;
  service_name_en?: string | null;
  category_name?: string | null;
  branch_name?: string | null;
};

export type DoctorDay = { ok: true; visits: DoctorVisit[] } | { ok: false; message: string };

export async function loadDoctorDay(from: string, to: string, status?: string): Promise<DoctorDay> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ data?: DoctorVisit[]; visits?: DoctorVisit[] }>(
    "/api/v1/me/doctor/appointments",
    { token, query: { from, to, status: status === "" ? undefined : status } },
  );

  if (!result.ok) {
    return { ok: false, message: result.status === 0 ? "unreachable" : "failed" };
  }

  return { ok: true, visits: result.data.data ?? result.data.visits ?? [] };
}

/** The doctor's own two decisions on a visit: the patient arrived, or did not come. */
export async function markVisit(
  appointment: string,
  action: "check-in" | "no-show",
): Promise<{ ok: boolean; status?: string; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ status?: string; reason?: string }>(
    `/api/v1/me/doctor/appointments/${appointment}/confirm`,
    { method: "POST", token, body: { action } },
  );

  if (!result.ok) {
    return { ok: false, message: result.reason ?? "failed" };
  }

  return { ok: true, status: result.data.status };
}
