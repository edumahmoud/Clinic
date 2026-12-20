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
  input: { name: string; phone: string; address: string },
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
