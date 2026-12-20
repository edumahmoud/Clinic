"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type ProviderProfile = {
  id: string;
  display_name: string | null;
  legal_name: string | null;
  phone: string | null;
  address: string | null;
  status: string | null;
  branches: number;
  reminder_hours?: number[];
};

export async function loadProvider(provider: string): Promise<ProviderProfile | null> {
  const token = await getToken();

  if (token === null) {
    return null;
  }

  const result = await apiFetch<{ provider?: ProviderProfile }>(`/api/v1/providers/${provider}`, { token });

  return result.ok ? (result.data.provider ?? null) : null;
}

export async function saveProvider(
  provider: string,
  input: { name: string; phone: string; address: string; reminderHours?: number[] },
): Promise<{ ok: boolean; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<unknown>(`/api/v1/providers/${provider}`, {
    method: "PATCH",
    token,
    body: {
      display_name: input.name,
      phone: input.phone.trim() === "" ? null : input.phone.trim(),
      address: input.address.trim() === "" ? null : input.address.trim(),
      ...(input.reminderHours === undefined ? {} : { reminder_hours: input.reminderHours }),
    },
  });

  if (result.ok) {
    revalidatePath("/app/settings");
  }

  return result.ok ? { ok: true } : { ok: false, message: result.reason ?? "failed" };
}

export async function uploadLogo(provider: string, file: File): Promise<{ ok: boolean; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const form = new FormData();
  form.set("logo", file);

  const result = await apiFetch<unknown>(`/api/v1/providers/${provider}/logo`, { method: "POST", token, form });

  if (result.ok) {
    revalidatePath("/app/settings");
  }

  return result.ok ? { ok: true } : { ok: false, message: result.reason ?? "failed" };
}

/** The centre's reminder rhythm on its own: hours before a visit, one to six of them. */
export async function saveReminderHours(
  provider: string,
  hours: number[],
): Promise<{ ok: boolean; hours?: number[]; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ reminder_hours?: number[] }>(`/api/v1/providers/${provider}`, {
    method: "PATCH",
    token,
    body: { display_name: (await loadProvider(provider))?.display_name ?? "", reminder_hours: hours },
  });

  if (!result.ok) {
    return { ok: false, message: result.reason ?? "failed" };
  }

  revalidatePath("/app/settings/reminders");

  return { ok: true, hours: result.data.reminder_hours ?? hours };
}
