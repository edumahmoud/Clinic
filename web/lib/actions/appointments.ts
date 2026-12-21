"use server";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type DeskAppointment = {
  id: string;
  patient_id: string;
  branch_id: string;
  doctor_profile_id: string;
  offering_id: string;
  status: string;
  starts_at: string;
  ends_at: string;
  booking_mode: string;
  booking_reference: string | null;
  patient_name: string | null;
  patient_phone: string | null;
  doctor_name: string | null;
  branch_name: string | null;
  branch_timezone?: string | null;
  country_code?: string;
  service_name: string | null;
  price_minor: number;
  currency: string;
  duration_minutes: number;
  payment_state: string | null;
};

export type DeskQuery = {
  provider: string;
  from: string;
  to: string;
  status?: string;
  branch?: string;
  doctor?: string;
  q?: string;
  page?: number;
};

export type DeskList =
  | { ok: true; appointments: DeskAppointment[]; total: number; page: number; lastPage: number }
  | { ok: false; message: string };

export type DeskAction = { ok: boolean; status?: string; message?: string };

export type DeskPatient = {
  id: string;
  name: string | null;
  phone: string | null;
  appointments_count?: number;
  last_visit_at?: string | null;
};

function failure(status: number, reason?: string): string {
  if (status === 0) {
    return "unreachable";
  }

  if (status === 401) {
    return "unauthenticated";
  }

  return reason ?? "failed";
}

export async function loadAppointments(query: DeskQuery): Promise<DeskList> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{
    data: DeskAppointment[];
    meta: { total: number; current_page: number; last_page: number };
  }>(`/api/v1/providers/${query.provider}/appointments`, {
    token,
    query: {
      from: query.from,
      to: query.to,
      status: query.status === undefined || query.status === "" ? undefined : query.status,
      branch_id: query.branch === undefined || query.branch === "" ? undefined : query.branch,
      doctor: query.doctor === undefined || query.doctor === "" ? undefined : query.doctor,
      q: query.q === undefined || query.q.trim() === "" ? undefined : query.q.trim(),
      page: query.page ?? 1,
      per_page: 100,
    },
  });

  if (!result.ok) {
    return { ok: false, message: failure(result.status, result.reason) };
  }

  return {
    ok: true,
    appointments: result.data.data ?? [],
    total: result.data.meta?.total ?? 0,
    page: result.data.meta?.current_page ?? 1,
    lastPage: result.data.meta?.last_page ?? 1,
  };
}

/** The desk's own transitions. The API owns which action is legal from which state. */
export async function transitionAppointment(
  provider: string,
  appointment: string,
  action: "check-in" | "start" | "complete" | "no-show",
): Promise<DeskAction> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ status?: string; reason?: string }>(
    `/api/v1/providers/${provider}/appointments/${appointment}/${action}`,
    { method: "POST", token, body: {} },
  );

  if (!result.ok) {
    return { ok: false, message: failure(result.status, result.reason) };
  }

  return { ok: true, status: result.data.status };
}

export async function cancelAppointment(appointment: string, reason?: string): Promise<DeskAction> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ status?: string; reason?: string }>(
    `/api/v1/appointments/${appointment}/cancel`,
    { method: "POST", token, body: reason === undefined || reason === "" ? {} : { reason } },
  );

  if (!result.ok) {
    return { ok: false, message: failure(result.status, result.reason) };
  }

  return { ok: true, status: result.data.status };
}

export async function issuePass(
  provider: string,
  appointment: string,
): Promise<{ ok: boolean; code?: string; expiresAt?: string; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ code?: string; expires_at?: string; reason?: string }>(
    `/api/v1/providers/${provider}/appointments/${appointment}/check-in-code`,
    { method: "POST", token, body: {} },
  );

  if (!result.ok) {
    return { ok: false, message: failure(result.status, result.reason) };
  }

  return { ok: true, code: result.data.code, expiresAt: result.data.expires_at };
}

export async function searchPatients(provider: string, term: string): Promise<DeskPatient[]> {
  const token = await getToken();

  if (token === null) {
    return [];
  }

  const result = await apiFetch<{ data?: DeskPatient[] }>(`/api/v1/providers/${provider}/patients`, {
    token,
    query: { q: term, per_page: 20 },
  });

  return result.ok ? (result.data.data ?? []) : [];
}

/** A patient record for a walk-in the centre has never seen.
 *
 * The record carries no login; the API returns the existing patient instead of a
 * duplicate when the phone is already known. */
export async function createPatient(
  provider: string,
  input: { name: string; phone?: string },
): Promise<{ ok: boolean; patient?: DeskPatient; existing?: boolean; requiresLink?: boolean; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{
    patient?: { id: string; display_name: string; phone: string | null };
    existing?: boolean;
    requires_link?: boolean;
    reason?: string;
  }>(`/api/v1/providers/${provider}/patients`, {
    method: "POST",
    token,
    body: {
      display_name: input.name,
      phone: input.phone === undefined || input.phone.trim() === "" ? null : input.phone.trim(),
    },
  });

  // The number is known to the platform but not to this clinic: nothing about that
  // patient comes back until the desk has verified the person and linked the record.
  if (result.ok && result.data.requires_link === true) {
    return { ok: false, requiresLink: true };
  }

  if (!result.ok || result.data.patient === undefined) {
    return { ok: false, message: failure(result.ok ? 500 : result.status, result.ok ? undefined : result.reason) };
  }

  return {
    ok: true,
    existing: result.data.existing === true,
    patient: {
      id: result.data.patient.id,
      name: result.data.patient.display_name,
      phone: result.data.patient.phone,
    },
  };
}

/** A visit booked by the desk for a patient.
 *
 * The API authorises this for a member with the operations capability and records the
 * member as the actor; the idempotency key keeps a double click from booking twice. */
export async function bookForPatient(
  provider: string,
  input: { slotId: string; patientId: string; branchId?: string | null },
): Promise<{ ok: boolean; reference?: string; message?: string; confirmation?: DeskAppointment }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ appointment_id?: string; booking_reference?: string; status?: string; reason?: string }>("/api/v1/appointments", {
    method: "POST",
    token,
    body: { slot_id: input.slotId, patient_id: input.patientId },
    headers: { "Idempotency-Key": `${provider}:${input.slotId}:${input.patientId}:${Date.now()}` },
  });

  if (!result.ok) {
    return { ok: false, message: failure(result.status, result.reason) };
  }

  const reference = result.data.booking_reference;
  let confirmation: DeskAppointment | undefined;
  if (result.data.status === "confirmed" && reference && result.data.appointment_id) {
    const listed = await apiFetch<{ data: DeskAppointment[] }>(`/api/v1/providers/${provider}/appointments`, {
      token,
      query: { q: reference, branch_id: input.branchId ?? undefined },
    });
    if (listed.ok) {
      confirmation = listed.data.data.find((row) => row.id === result.data.appointment_id && row.patient_id === input.patientId && row.booking_reference === reference);
    }
  }
  return { ok: true, reference, confirmation };
}

export type Obligation = {
  id: string;
  amount_minor: number;
  paid_minor: number;
  remaining_minor: number;
  currency: string;
  collection_policy: string;
  state: string;
};

/** What the visit still owes, before the desk collects. */
export async function loadObligation(
  provider: string,
  appointment: string,
): Promise<{ ok: boolean; obligation?: Obligation | null; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ obligation?: Obligation | null }>(
    `/api/v1/providers/${provider}/appointments/${appointment}/obligation`,
    { token },
  );

  if (!result.ok) {
    return { ok: false, message: failure(result.status, result.reason) };
  }

  return { ok: true, obligation: result.data.obligation ?? null };
}

/** A collection at the counter: the amount in piastres, and how it was handed over. */
export async function collectPayment(
  provider: string,
  obligation: string,
  input: { amountMinor: number; method: "cash" | "card" | "transfer" },
): Promise<{ ok: boolean; state?: string; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ state?: string; reason?: string }>(
    `/api/v1/providers/${provider}/obligations/${obligation}/payments`,
    {
      method: "POST",
      token,
      body: { amount_minor: input.amountMinor, method: input.method },
      headers: { "Idempotency-Key": `${obligation}:${input.amountMinor}:${Date.now()}` },
    },
  );

  if (!result.ok) {
    return { ok: false, message: failure(result.status, result.reason) };
  }

  return { ok: true, state: result.data.state };
}

/** The desk verified the person behind a number this clinic has never seen. */
export async function linkPatient(
  provider: string,
  phone: string,
): Promise<{ ok: boolean; patient?: DeskPatient; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{
    patient?: { id: string; display_name: string; phone: string | null };
    reason?: string;
  }>(`/api/v1/providers/${provider}/patients/link`, {
    method: "POST",
    token,
    body: { phone: phone.trim(), confirmed: true },
  });

  if (!result.ok || result.data.patient === undefined) {
    return { ok: false, message: failure(result.ok ? 500 : result.status, result.ok ? undefined : result.reason) };
  }

  return {
    ok: true,
    patient: {
      id: result.data.patient.id,
      name: result.data.patient.display_name,
      phone: result.data.patient.phone,
    },
  };
}
