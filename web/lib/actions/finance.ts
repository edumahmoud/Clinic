"use server";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type RevenuePeriod = {
  day: string;
  branch_id: string | null;
  currency: string;
  collected_minor: number;
  refunded_minor: number;
  net_minor: number;
  entries: number;
};

export type RevenueTotal = Omit<RevenuePeriod, "day" | "branch_id">;

export type Revenue = { periods: RevenuePeriod[]; totals: RevenueTotal[] };

export async function loadRevenue(
  provider: string,
  input: { from: string; to: string; branch?: string },
): Promise<{ ok: true; revenue: Revenue } | { ok: false; message: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ periods?: RevenuePeriod[]; totals?: RevenueTotal[] }>(
    `/api/v1/providers/${provider}/reports/revenue`,
    {
      token,
      query: {
        from: input.from,
        to: input.to,
        branch_id: input.branch === undefined || input.branch === "" ? undefined : input.branch,
      },
    },
  );

  if (!result.ok) {
    return { ok: false, message: result.status === 0 ? "unreachable" : "failed" };
  }

  return { ok: true, revenue: { periods: result.data.periods ?? [], totals: result.data.totals ?? [] } };
}
