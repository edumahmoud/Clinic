"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

import type { ActionState } from "./catalogue";

export type RuleInput = {
  weekday: number;
  local_start: string;
  local_end: string;
  break_start: string | null;
  break_end: string | null;
};

export async function publishSchedule(
  provider: string,
  offering: string,
  timezone: string,
  rules: RuleInput[],
): Promise<ActionState> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch(`/api/v1/providers/${provider}/offerings/${offering}/schedule`, {
    method: "POST",
    token,
    body: { timezone, rules },
  });

  if (!result.ok) {
    return {
      ok: false,
      message: result.status === 0 ? "unreachable" : (result.reason ?? "failed"),
    };
  }

  revalidatePath("/app/schedule");

  return { ok: true };
}
