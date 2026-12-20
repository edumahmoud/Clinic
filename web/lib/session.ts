import { cookies } from "next/headers";
import { cache } from "react";

import { apiFetch, type ApiFailure } from "./api";
import { TOKEN_COOKIE, type Prefs } from "./cookies";

export type SessionUser = {
  id: string;
  name: string;
  email: string | null;
  phone: string | null;
  phone_verified?: boolean;
  password_change_required?: boolean;
  /** An account-level grant: the platform screens open without a clinic. */
  platform_admin?: boolean;
  preferences?: Partial<Prefs>;
};

export type Membership = {
  provider_id: string;
  provider_name: string;
  provider_status: string;
  membership_id: string;
  membership_status: string;
  branch_id: string | null;
  branch_name: string | null;
  provider_wide: boolean;
  roles: string[];
  capabilities: string[];
};

/** The step an account still owes before anything else opens. */
export type Blocked = "phone" | "password";

export type SessionState =
  | { kind: "anonymous" }
  | { kind: "blocked"; token: string; blocked: Blocked }
  | { kind: "ready"; token: string; user: SessionUser };

export async function getToken(): Promise<string | null> {
  const jar = await cookies();

  return jar.get(TOKEN_COOKIE)?.value ?? null;
}

function blockedFrom(failure: ApiFailure): Blocked | null {
  if (failure.status !== 403) {
    return null;
  }

  if (failure.reason === "phone_unverified") {
    return "phone";
  }

  if (failure.reason === "password_change_required") {
    return "password";
  }

  return null;
}

/** One read per request: the layout and the page that follows it ask the same question,
 * and the API is asked once. */
export const readSession = cache(async (): Promise<SessionState> => {
  const token = await getToken();

  if (token === null) {
    return { kind: "anonymous" };
  }

  const result = await apiFetch<{ user: SessionUser }>("/api/v1/auth/me", { token });

  if (result.ok) {
    return { kind: "ready", token, user: result.data.user };
  }

  const blocked = blockedFrom(result);

  if (blocked !== null) {
    return { kind: "blocked", token, blocked };
  }

  return { kind: "anonymous" };
});

export async function readMemberships(token: string): Promise<Membership[]> {
  const result = await apiFetch<{ data: Membership[] }>("/api/v1/me/memberships", { token });

  return result.ok ? result.data.data : [];
}

export async function readUnreadCount(token: string): Promise<number> {
  const result = await apiFetch<{ meta?: { unread?: number } }>("/api/v1/me/notifications", {
    token,
    query: { per_page: 1 },
  });

  return result.ok ? (result.data.meta?.unread ?? 0) : 0;
}
