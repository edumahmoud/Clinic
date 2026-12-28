"use client";

import { proxied } from "@/lib/url";
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import type { Capability, RoleId, RoleProfile } from "@/lib/types";
import { profileFor, postLabel, ROLE_LABEL } from "@/lib/permissions";
import { initials } from "@/lib/format";
import type { CentreBranding } from "@/lib/centre";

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
  account: { name: string | null; phone: string | null; phoneVerified: boolean; photoUrl: string | null };
  /**
   * Re-reads the account and the centres it belongs to, and answers with the centres.
   *
   * The caller that has just changed what the server knows - a verified number, an
   * accepted invitation - has to route on the new answer, not on the one it held
   * before the read. Returning it is what makes that possible without a page reload.
   */
  reloadAccount: () => Promise<Membership[]>;
  /** The centre's own face: its name, its two colours and its logo. */
  branding: CentreBranding;
  reloadBranding: () => Promise<void>;
  /** Why the session could not be read, when it could not. Null once it is read. */
  error: string | null;
  /** Signed in, on the staff list, and not yet activated: the shell is not theirs to see. */
  pending: boolean;
  /** The memberships request has come back (with an answer or a failure). */
  answered: boolean;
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
  // A phone on a moving connection loses a request now and then. That is not a verdict on
  // the account, and it must not become an endless spinner: the failure is kept here and
  // the shell offers the retry.
  const [error, setError] = useState<string | null>(null);
  // A member whose activation is still owed. The API answers with the row, so the account
  // is real; what it lacks is the centre's yes. That is a screen with words, not a wait.
  const [pending, setPending] = useState(false);
  // Whether the memberships request has come back at all. The shell may not decide where a
  // signed-in person belongs before this is true: a member still waiting for activation
  // answers "no active membership" too, and that is not "no centre".
  const [answered, setAnswered] = useState(false);
  const [memberships, setMemberships] = useState<Membership[]>([]);
  const [role, setRoleState] = useState<RoleId | null>(null);
  const [account, setAccount] = useState<{ name: string | null; phone: string | null; phoneVerified: boolean; photoUrl: string | null }>({
    name: null,
    phone: null,
    phoneVerified: false,
    photoUrl: null,
  });
  const [branchId, setBranchState] = useState("");
  // «كل الفروع» is a real choice, not the absence of one. Without this flag an empty
  // branchId means "nothing picked yet" and the session falls back to the member's own
  // branch, so choosing every branch would silently snap back to one of them.
  const [branchChosen, setBranchChosen] = useState(false);
  // The centre's face, read once with the session and refreshed by whoever changes it. A
  // screen that saved a new colour had no way to tell the shell, so the variables it
  // writes stayed the old ones until the page was reloaded - which is the bug this shape
  // removes: one source, one refresh.
  const [branding, setBranding] = useState<CentreBranding>({
    name: null,
    secondary: null,
    slogan: null,
    colour: null,
    logoUrl: null,
    logoTransparentUrl: null,
    patternUrl: null,
    patternSupported: false,
    currency: null,
  });

  const loadBranding = useCallback(async (providerId: string | null): Promise<void> => {
    if (providerId === null || providerId === "") {
      setBranding({
        name: null,
        secondary: null,
        slogan: null,
        colour: null,
        logoUrl: null,
        logoTransparentUrl: null,
        patternUrl: null,
        patternSupported: false,
        currency: null,
      });

      return;
    }

    const answer = await fetch(`/api/proxy/providers/${providerId}`, { cache: "no-store" }).catch(() => null);

    if (answer === null || !answer.ok) return;

    const body = (await answer.json().catch(() => ({}))) as {
      provider?: {
        display_name?: string | null;
        name_ar?: string | null;
        slogan?: string | null;
        brand_color?: string | null;
        secondary_color?: string | null;
        logo_url?: string | null;
        logo_transparent_url?: string | null;
        pattern_url?: string | null;
        currency?: string | null;
      };
    };
    const row = body.provider;

    if (row === undefined) return;

    setBranding({
      name: row.name_ar ?? row.display_name ?? null,
      secondary: typeof row.secondary_color === "string" && row.secondary_color.trim() !== "" ? row.secondary_color : null,
      slogan: typeof row.slogan === "string" && row.slogan.trim() !== "" ? row.slogan : null,
      colour: typeof row.brand_color === "string" ? row.brand_color : null,
      logoUrl:
        typeof row.logo_url === "string" && row.logo_url !== ""
          ? proxied(row.logo_url)
          : null,
      // The copy with its white background taken out, for the coloured surfaces. Null
      // when the upload was already transparent, and then they draw the original.
      logoTransparentUrl:
        typeof row.logo_transparent_url === "string" && row.logo_transparent_url !== ""
          ? proxied(row.logo_transparent_url)
          : null,
      // The texture the header and the rail repeat over their colour. Null keeps the
      // flat colour, which is what every centre had before patterns existed.
      patternUrl:
        typeof row.pattern_url === "string" && row.pattern_url !== ""
          ? proxied(row.pattern_url)
          : null,
      // Absent on a server built before the feature: the settings screen disables the
      // field instead of offering an upload no route can take.
      patternSupported: "pattern_url" in row,
      currency: typeof row.currency === "string" ? row.currency : null,
    });
  }, []);

  const load = useCallback(async (): Promise<Membership[]> => {
    const me = await fetch("/api/proxy/auth/me", { cache: "no-store" }).catch(() => null);

    if (me === null) {
      // The request never got an answer. That says nothing about the credential, so the
      // session it was holding stays: signing someone out because a connection dropped
      // mid-navigation is how the app lost its own state.
      return [];
    }

    if (!me.ok) {
      // Only the API saying "no session" ends the session. A 5xx is the server's problem,
      // not a verdict on the person.
      if (me.status === 401 || me.status === 403) {
        setSignedIn(false);
        setMemberships([]);
        setRoleState(null);
      }

      return [];
    }

    // The account's own row: the name to greet it with, and the number it answers on.
    const meBody = (await me.json().catch(() => ({}))) as {
      user?: { name?: string; phone?: string | null; phone_verified?: boolean; photo_url?: string | null };
      data?: { name?: string; phone?: string | null; phone_verified?: boolean; photo_url?: string | null };
    };
    const accountName = meBody.user?.name ?? meBody.data?.name ?? null;
    setAccount({
      name: accountName,
      phone: meBody.user?.phone ?? meBody.data?.phone ?? null,
      phoneVerified: (meBody.user?.phone_verified ?? meBody.data?.phone_verified) === true,
      photoUrl: (() => {
        const path = meBody.user?.photo_url ?? meBody.data?.photo_url ?? null;

        // The API serves the picture on its own origin; the browser talks to this app's,
        // so the bytes come through the proxy that carries the session.
        return typeof path === "string" && path !== "" ? proxied(path) : null;
      })(),
    });

    // Where this person works decides which screen they get, so a lost answer is asked for
    // once more before it is called a failure. Without this the account was signed in with
    // no role, and the shell spun on «جارٍ التحميل…» for ever on a flaky phone connection.
    let answer: Response | null = null;

    for (let attempt = 0; attempt < 2; attempt++) {
      answer = await fetch("/api/proxy/me/memberships", { cache: "no-store" }).catch(() => null);

      if (answer !== null && answer.ok) break;

      await new Promise((resolve) => setTimeout(resolve, 600));
    }

    if (answer === null || !answer.ok) {
      setError("memberships_unreachable");
      setAnswered(true);

      return [];
    }

    setError(null);

    const body = (await answer.json().catch(() => ({ data: [] }))) as { data?: Membership[] };
    const reported = body.data ?? [];
    const rows = reported.filter((row) => row.membership_status === "active");

    setPending(rows.length === 0 && reported.length > 0);
    setAnswered(true);

    setMemberships(rows);
    setBranchNames(rows);
    setSignedIn(true);
    void loadBranding(rows[0]?.provider_id ?? null);
    setRoleState((current) => {
      const active = rows.find((row) => row.roles.includes(current ?? "")) ?? rows[0];

      // No centre: there is no role profile to draw, and the centre step is where the
      // account belongs - the shell sends it there.
      if (active === undefined) return current;

      return roleOf(active) ?? current;
    });

    return rows;
  }, [loadBranding]);

  useEffect(() => {
    const savedBranch = window.localStorage.getItem(BRANCH_KEY);
    if (savedBranch !== null) {
      setBranchState(savedBranch);
      setBranchChosen(true);
    }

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
      setBranchChosen(true);
      window.localStorage.setItem(BRANCH_KEY, membership.branch_id ?? "");
    },
    [memberships],
  );

  const setBranch = useCallback((id: string) => {
    setBranchState(id);
    setBranchChosen(true);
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
          // The membership's own doctor profile, when the API sends one: starting a
          // visit is the visit's own doctor's act, so the console has to know which
          // doctor this person is. Null means the API does not say, and the gate then
          // treats the member as not that doctor.
          doctorProfileId:
            (membership as { doctor_profile_id?: string | null } | undefined)?.doctor_profile_id ?? null,
          // The post the API hired this member into says the job; the role id says what
          // they may do. The owner is the exception: the centre's own manager is never
          // labelled with a desk's post, whatever field the record carries.
          title:
            role === "provider_supervisor"
              ? ROLE_LABEL.provider_supervisor
              : postLabel((membership as { post?: string | null } | undefined)?.post, role ?? ""),
          post: (membership as { post?: string | null } | undefined)?.post ?? null,
          capabilities: (membership?.capabilities ?? []).filter((cap): cap is Capability =>
            ["finance", "collection", "clinical", "staff", "reports", "operations", "booking", "calls"].includes(cap),
          ),
        };

  const value = useMemo<SessionValue>(
    () => ({
      mounted,
      signedIn,
      role,
      profile,
      branchId: branchChosen ? branchId : (membership?.branch_id ?? ""),
      memberships,
      providerId: membership?.provider_id ?? null,
      providerName: membership?.provider_name ?? null,
      account,
      error,
      pending,
      answered,
      reloadAccount: async () => {
        setError(null);

        return await load();
      },
      branding,
      reloadBranding: async () => {
        await loadBranding(membership?.provider_id ?? null);
      },
      signIn,
      switchRole,
      setBranch,
      logout,
      reload: load,
    }),
    [mounted, signedIn, role, profile, branchId, branchChosen, membership, memberships, account, branding, error, pending, answered, loadBranding, signIn, switchRole, setBranch, logout, load],
  );

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}

export function useSession(): SessionValue {
  const context = useContext(SessionContext);
  if (!context) throw new Error("useSession must be used inside SessionProvider");

  return context;
}

/**
 * Branch names, as the memberships gave them.
 *
 * A branch the screen knows only by id used to print the id: the desk's title read
 * «طابور 22222222-2222-…» whenever the day's list had no row to borrow a name from. The
 * memberships are the one place the names are already known, so they are kept here and
 * every screen that asks for a branch name gets the name, not the identifier.
 */
let BRANCH_NAMES: Record<string, string> = {};

export function setBranchNames(rows: { branch_id: string | null; branch_name: string | null }[]): void {
  const next: Record<string, string> = {};

  for (const row of rows) {
    if (typeof row.branch_id === "string" && row.branch_id !== "" && typeof row.branch_name === "string" && row.branch_name !== "") {
      next[row.branch_id] = row.branch_name;
    }
  }

  BRANCH_NAMES = next;
}

export function branchName(id: string): string {
  if (id === "") return "كل الفروع";

  return BRANCH_NAMES[id] ?? "الفرع";
}
