"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export const AUDIENCES = ["all", "patients", "doctors", "staff", "appointments"] as const;

export type Audience = (typeof AUDIENCES)[number];

export type BroadcastFilters = { branch: string; doctor: string };

/** How many people a message would reach, asked before it is sent. */
export async function countAudience(
  provider: string,
  audience: Audience,
  filters: BroadcastFilters,
): Promise<{ ok: boolean; count: number }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, count: 0 };
  }

  const result = await apiFetch<{ count?: number }>(`/api/v1/providers/${provider}/broadcast/audience`, {
    token,
    query: {
      audience,
      branch_id: filters.branch === "" ? undefined : filters.branch,
      doctor_profile_id: filters.doctor === "" ? undefined : filters.doctor,
    },
  });

  return result.ok ? { ok: true, count: result.data.count ?? 0 } : { ok: false, count: 0 };
}

/** Send the message the sender has confirmed the audience and the count for. */
export async function sendBroadcast(
  provider: string,
  input: { title: string; body: string; audience: Audience; filters: BroadcastFilters },
): Promise<{ ok: boolean; recipients?: number; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ recipients?: number; reason?: string }>(
    `/api/v1/providers/${provider}/broadcast`,
    {
      method: "POST",
      token,
      body: {
        title: input.title,
        body: input.body,
        audience: input.audience,
        branch_id: input.filters.branch === "" ? null : input.filters.branch,
        doctor_profile_id: input.filters.doctor === "" ? null : input.filters.doctor,
        confirmed: true,
      },
    },
  );

  if (result.ok) {
    revalidatePath("/app/notifications");
  }

  return result.ok
    ? { ok: true, recipients: result.data.recipients ?? 0 }
    : { ok: false, message: result.reason ?? "failed" };
}
