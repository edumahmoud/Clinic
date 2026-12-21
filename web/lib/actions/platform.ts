"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type PlatformProvider = {
  id: string;
  legal_name: string;
  display_name: string;
  provider_type: string;
  country_code: string;
  status: string;
  created_at: string | null;
  verified_at: string | null;
  members: number;
  branches: number;
};

export async function loadProviders(
  status = "",
): Promise<{ ok: boolean; providers: PlatformProvider[]; total: number }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, providers: [], total: 0 };
  }

  const result = await apiFetch<{ data?: PlatformProvider[]; meta?: { total?: number } }>(
    "/api/v1/platform/providers",
    { token, query: { status: status === "" ? undefined : status, per_page: 50 } },
  );

  return result.ok
    ? { ok: true, providers: result.data.data ?? [], total: result.data.meta?.total ?? 0 }
    : { ok: false, providers: [], total: 0 };
}

/** Opening or closing a clinic: the largest change this API can make. */
export async function setProviderStatus(
  provider: string,
  status: "pending" | "active" | "suspended" | "closed",
): Promise<{ ok: boolean; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<unknown>(`/api/v1/providers/${provider}/status`, {
    method: "POST",
    token,
    body: { status },
  });

  if (result.ok) {
    revalidatePath("/app/platform");
  }

  return result.ok ? { ok: true } : { ok: false, message: result.reason ?? "failed" };
}
