"use server";

import { apiFetch } from "@/lib/api";
import type { Prefs } from "@/lib/cookies";
import { getToken } from "@/lib/session";

export async function savePreferences(changes: Partial<Prefs>): Promise<boolean> {
  const token = await getToken();
  if (token === null) return false;

  const result = await apiFetch("/api/v1/auth/me/preferences", { method: "PATCH", token, body: changes });
  return result.ok;
}
