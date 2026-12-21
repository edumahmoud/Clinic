"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getToken } from "@/lib/session";

export type InboxItem = {
  id: string;
  event_type: string;
  provider_id: string | null;
  payload: Record<string, unknown> | null;
  read_at: string | null;
  created_at: string | null;
};

export async function loadInbox(unreadOnly = false): Promise<InboxItem[]> {
  const token = await getToken();

  if (token === null) {
    return [];
  }

  const result = await apiFetch<{ data?: InboxItem[] }>("/api/v1/me/notifications", {
    token,
    query: { unread: unreadOnly ? 1 : undefined, per_page: 50 },
  });

  return result.ok ? (result.data.data ?? []) : [];
}

export async function markRead(notification: string): Promise<{ ok: boolean }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false };
  }

  const result = await apiFetch<unknown>(`/api/v1/me/notifications/${notification}/read`, {
    method: "POST",
    token,
    body: {},
  });

  if (result.ok) {
    revalidatePath("/app/notifications");
  }

  return { ok: result.ok };
}

export async function markAllRead(): Promise<{ ok: boolean }> {
  const token = await getToken();

  if (token === null) {
    return { ok: false };
  }

  const result = await apiFetch<unknown>("/api/v1/me/notifications/read-all", {
    method: "POST",
    token,
    body: {},
  });

  if (result.ok) {
    revalidatePath("/app/notifications");
  }

  return { ok: result.ok };
}
