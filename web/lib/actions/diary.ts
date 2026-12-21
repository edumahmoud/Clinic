"use server";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type DiaryRule = {
  weekday: number;
  local_start: string;
  local_end: string;
  break_start: string | null;
  break_end: string | null;
};

export type DiaryLeave = {
  id?: string;
  starts_at?: string;
  ends_at?: string;
  reason?: string | null;
};

export type DiaryOffering = {
  id: string;
  provider_id: string;
  service_ar: string | null;
  service_en: string | null;
  branch_name: string | null;
  timezone: string;
  schedule: { version: number | null; timezone: string | null; rules: DiaryRule[] };
  leaves: DiaryLeave[];
};

export type Diary = { ok: true; offerings: DiaryOffering[] } | { ok: false; message: string };

export async function loadDiary(): Promise<Diary> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ offerings?: DiaryOffering[] }>("/api/v1/me/doctor/diary", { token });

  if (!result.ok) {
    return { ok: false, message: result.status === 0 ? "unreachable" : "failed" };
  }

  return { ok: true, offerings: result.data.offerings ?? [] };
}

/** The one scheduling decision the doctor keeps: a window he cannot work. */
export async function recordApology(
  offering: string,
  input: { from: string; to: string; reason?: string },
): Promise<{ ok: boolean; cancelled?: number; refunds?: number; message?: string }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false, message: "unauthenticated" };
  }

  const result = await apiFetch<{ cancelled?: number; needs_refund?: number; reason?: string }>(
    `/api/v1/me/doctor/offerings/${offering}/apology`,
    {
      method: "POST",
      token,
      body: {
        from: input.from,
        to: input.to,
        reason: input.reason === undefined || input.reason.trim() === "" ? null : input.reason.trim(),
      },
    },
  );

  if (!result.ok) {
    return { ok: false, message: result.reason ?? "failed" };
  }

  return { ok: true, cancelled: result.data.cancelled ?? 0, refunds: result.data.needs_refund ?? 0 };
}
