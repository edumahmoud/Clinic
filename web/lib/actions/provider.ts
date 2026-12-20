"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type ProviderProfile = { id: string; display_name: string | null; status: string | null; branches: number };

export async function loadProvider(provider: string): Promise<ProviderProfile | null> {
  const token = await getToken();

  if (token === null) {
    return null;
  }

  const result = await apiFetch<{ provider?: ProviderProfile }>(`/api/v1/providers/${provider}`, { token });

  return result.ok ? (result.data.provider ?? null) : null;
}

export async function renameProvider(provider: string, name: string): Promise<{ ok: boolean; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<unknown>(`/api/v1/providers/${provider}`, {
    method: "PATCH",
    token,
    body: { display_name: name },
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
