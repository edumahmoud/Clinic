"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import type { Capability, RoleId, RoleProfile } from "@/lib/types";
import { profileFor } from "@/lib/permissions";
import { initials } from "@/lib/format";

/** One row of `/me/memberships`: where the signed-in person works, and what they may do. */
export interface Membership {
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
}

/** What the door answered: a session, or the reason it was refused and the step owed. */
export interface SignInAnswer {
  ok: boolean;
  reason?: string;
  step?: string | null;
  phone?: string | null;
  /** Whether the account belongs to a centre; false means its setup is unfinished. */
  staff?: boolean;
}

interface SessionValue {
  mounted: boolean;
  signedIn: boolean;
  role: RoleId | null;
  profile: RoleProfile | null;
  branchId: string;
  memberships: Membership[];
  providerId: string | null;
  providerName: string | null;
  /** The signed-in account's own number, and whether it has proved itself. */
  account: { name: string | null; platform: boolean; phone: string | null; phoneVerified: boolean };
  reloadAccount: () => Promise<void>;
  signIn: (email: string, password: string) => Promise<SignInAnswer>;
  switchRole: (role: RoleId) => void;
  setBranch: (id: string) => void;
  logout: () => void;
  reload: () => Promise<Membership[]>;
}

const SessionContext = createContext<SessionValue | null>(null);

const BRANCH_KEY = "clinicflow.branch";

/** The role a membership carries, in the order the app prefers to open a screen with. */
const ROLE_ORDER: RoleId[] = ["provider_supervisor", "doctor", "booking_employee", "accountant"];

const roleOf = (membership: Membership | undefined): RoleId | null => {
  if (membership === undefined) return null;

  for (const role of ROLE_ORDER) {
    if (membership.roles.includes(role)) return role;
  }

  return null;
};

/**
 * The session the API actually answered.
 *
 * Nothing here is invented: the cookie is set by `/api/session`, and every screen reads
 * the memberships and capabilities the API returned for the signed-in account. The role
 * picker in the shell switches between the memberships this account really holds.
 */
export function SessionProvider({ children }: { children: React.ReactNode }) {
  const [mounted, setMounted] = useState(false);
  const [signedIn, setSignedIn] = useState(false);
  const [memberships, setMemberships] = useState<Membership[]>([]);
  const [role, setRoleState] = useState<RoleId | null>(null);
  const [account, setAccount] = useState<{ name: string | null; platform: boolean; phone: string | null; phoneVerified: boolean }>({
    name: null,
    platform: false,
    phone: null,
    phoneVerified: false,
  });
  const [branchId, setBranchState] = useState("");

  const load = useCallback(async (): Promise<Membership[]> => {
    const me = await fetch("/api/proxy/auth/me", { cache: "no-store" });
    if (!me.ok) {
      setSignedIn(false);
      setMemberships([]);
      setRoleState(null);

      return [];
    }

    // The account's own row: the name to greet it with, and whether it carries the
    // platform grant - an account-level grant, not a membership in any centre.
    const meBody = (await me.json().catch(() => ({}))) as {
      user?: { name?: string; platform_admin?: boolean; phone?: string | null; phone_verified?: boolean };
      data?: { name?: string; platform_admin?: boolean; phone?: string | null; phone_verified?: boolean };
    };
    const accountName = meBody.user?.name ?? meBody.data?.name ?? null;
    const platform = meBody.user?.platform_admin === true || meBody.data?.platform_admin === true;
    setAccount({
      name: accountName,
      platform,
      phone: meBody.user?.phone ?? meBody.data?.phone ?? null,
      phoneVerified: (meBody.user?.phone_verified ?? meBody.data?.phone_verified) === true,
    });

    const answer = (await fetch("/api/proxy/me/memberships", { cache: "no-store" })) as Response;
    const body = answer.ok ? ((await answer.json()) as { data?: Membership[] }) : { data: [] };
    const rows = (body.data ?? []).filter((row) => row.membership_status === "active");

    setMemberships(rows);
    setSignedIn(true);
    setRoleState((current) => {
      const active = rows.find((row) => row.roles.includes(current ?? "")) ?? rows[0];

      // No centre and the platform grant: the platform console is this account's home.
      if (active === undefined) return platform ? "platform_admin" : current;

      return roleOf(active) ?? current;
    });

    return rows;
  }, []);

  useEffect(() => {
    const savedBranch = window.localStorage.getItem(BRANCH_KEY);
    if (savedBranch !== null) setBranchState(savedBranch);

    void load().finally(() => setMounted(true));
  }, [load]);

  const signIn = useCallback(
    async (email: string, password: string): Promise<SignInAnswer> => {
      const answer = await fetch("/api/session", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email, password }),
      });
      const body = (await answer.json().catch(() => ({}))) as {
        ok?: boolean;
        reason?: string;
        step?: string | null;
        phone?: string | null;
      };

      if (!answer.ok || body.ok !== true) {
        return {
          ok: false,
          reason: body.reason ?? "unreachable",
          step: body.step ?? null,
          phone: body.phone ?? null,
        };
      }

      const rows = await load();

      // Staff with no centre yet: the setup is half done, and the centre is the step
      // that finishes it.
      return { ok: true, staff: rows.length > 0 };
    },
    [load],
  );

  const switchRole = useCallback(
    (next: RoleId) => {
      const membership = memberships.find((row) => row.roles.includes(next));

      if (membership === undefined) return;

      setRoleState(next);
      setBranchState(membership.branch_id ?? "");
      window.localStorage.setItem(BRANCH_KEY, membership.branch_id ?? "");
    },
    [memberships],
  );

  const setBranch = useCallback((id: string) => {
    setBranchState(id);
    window.localStorage.setItem(BRANCH_KEY, id);
  }, []);

  const logout = useCallback(() => {
    void fetch("/api/session", { method: "DELETE" }).finally(() => {
      setSignedIn(false);
      setMemberships([]);
      setRoleState(null);
      window.localStorage.removeItem(BRANCH_KEY);
      window.location.href = "/";
    });
  }, []);

  const membership = memberships.find((row) => row.roles.includes(role ?? "")) ?? memberships[0];
  const base = role === null ? null : profileFor(role);

  // What the API says this membership may do, not what the demo profile assumed: a
  // screen the API would refuse is a screen this person should not be offered.
  const profile: RoleProfile | null =
    base === null
      ? null
      : {
          ...base,
          // The person is the account the API answered for, never the sample identity the
          // role catalogue carries: an empty name stays empty rather than becoming
          // somebody else's name on the screen.
          name: account.name ?? "",
          initials: initials(account.name ?? ""),
          email: "",
          phone: "",
          capabilities: (membership?.capabilities ?? []).filter((cap): cap is Capability =>
            ["finance", "collection", "clinical", "staff", "reports", "operations", "booking"].includes(cap),
          ),
        };

  const value = useMemo<SessionValue>(
    () => ({
      mounted,
      signedIn,
      role,
      profile,
      branchId: branchId === "" ? (membership?.branch_id ?? "") : branchId,
      memberships,
      providerId: membership?.provider_id ?? null,
      providerName: membership?.provider_name ?? null,
      account,
      reloadAccount: async () => {
        await load();
      },
      signIn,
      switchRole,
      setBranch,
      logout,
      reload: load,
    }),
    [mounted, signedIn, role, profile, branchId, membership, memberships, account, signIn, switchRole, setBranch, logout, load],
  );

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}

export function useSession(): SessionValue {
  const context = useContext(SessionContext);
  if (!context) throw new Error("useSession must be used inside SessionProvider");

  return context;
}

export function branchName(id: string): string {
  return id === "" ? "كل الفروع" : id;
}
