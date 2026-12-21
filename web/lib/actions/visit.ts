"use server";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type VisitRecord = { id?: string; diagnosis?: string | null; notes?: string | null; created_at?: string | null };
export async function loadRecord(
  provider: string,
  appointment: string,
): Promise<{ ok: boolean; record?: VisitRecord | null }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false };
  }

  const result = await apiFetch<{ record?: VisitRecord | null; data?: VisitRecord | null }>(
    `/api/v1/providers/${provider}/appointments/${appointment}/medical-record`,
    { token },
  );

  if (!result.ok) {
    return { ok: false };
  }

  return { ok: true, record: result.data.record ?? result.data.data ?? null };
}

export async function writeRecord(
  provider: string,
  appointment: string,
  input: { diagnosis: string; notes: string },
): Promise<{ ok: boolean; gated?: boolean; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<unknown>(`/api/v1/providers/${provider}/appointments/${appointment}/medical-record`, {
    method: "POST",
    token,
    body: { diagnosis: input.diagnosis, notes: input.notes },
  });

  if (!result.ok) {
    // The clinical gate answers 403 with its own message: a decision, not a fault.
    return { ok: false, gated: result.status === 403, message: result.message ?? result.reason ?? "failed" };
  }

  return { ok: true };
}
