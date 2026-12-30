"use client";

import { useEffect, useState } from "react";
import { proxied } from "@/lib/url";
import { readThrough } from "@/lib/read-cache";
import type { LoadState } from "@/lib/visits";

const get = async <T,>(path: string): Promise<T> =>
  readThrough(path, async () => {
    const answer = await fetch(`/api/proxy/${path}`, { cache: "no-store" });

    if (!answer.ok) throw new Error(String(answer.status));

    return (await answer.json()) as T;
  });

export interface Member {
  membershipId: string;
  name: string;
  email: string;
  phone: string | null;
  jobTitle: string | null;
  /** The post the person was hired into: reception and the call centre share a role. */
  post: string;
  specialty: string | null;
  photoUrl: string | null;
  status: string;
  roles: string[];
  capabilities: string[];
  /** The branches this member works on. Empty is the whole centre, by the API's own rule. */
  branchIds: string[];
}

interface ApiMember {
  membership_id: string;
  user: { name: string; email: string; phone?: string | null };
  job_title: string | null;
  post?: string | null;
  specialty: string | null;
  photo_url?: string | null;
  status: string;
  roles: string[];
  capabilities: string[];
  branch_ids?: string[];
}

/** The centre's team, exactly as the API names it. */
export function useTeam(providerId: string | null): {
  members: Member[];
  state: LoadState;
  forbidden: boolean;
  reload: () => void;
} {
  const [members, setMembers] = useState<Member[]>([]);
  const [state, setState] = useState<LoadState>("idle");
  const [forbidden, setForbidden] = useState(false);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const body = await get<{ data?: ApiMember[] }>(`providers/${providerId}/members`);

        if (!live) return;

        setMembers(
          (body.data ?? []).map((row) => ({
            membershipId: row.membership_id,
            name: row.user.name,
            email: row.user.email,
            phone: row.user.phone ?? null,
            jobTitle: row.job_title,
            post: row.post ?? "reception",
            specialty: row.specialty,
            // The API answers its own path (`/v1/doctors/…/photo`); the browser reads
            // from this app's origin, so the face has to come through the proxy that
            // carries the session. Without this the row drew initials over a photograph
            // that exists - which is what he saw on the staff list.
            photoUrl: row.photo_url ? proxied(row.photo_url) : null,
            status: row.status,
            roles: row.roles ?? [],
            capabilities: row.capabilities ?? [],
            branchIds: row.branch_ids ?? [],
          })),
        );
        setState("ready");
      } catch (error) {
        if (!live) return;

        setMembers([]);
        setForbidden(error instanceof Error && error.message === "403");
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, tick]);

  return { members, state, forbidden, reload: () => setTick((was) => was + 1) };
}

export interface ReportBundle {
  appointments: { total: number; byStatus: Record<string, number>; byDay: Record<string, number> } | null;
  rates: { noShowRate: number | null; cancellationRate: number | null; total: number } | null;
  revenue: { currency: string; collected: number; refunded: number; net: number; hasCollected: boolean; hasNet: boolean }[];
}

/** The provider's own reports for one range, from the same service the exports use. */
export function useReports(
  providerId: string | null,
  from: string,
  to: string,
  // The report endpoints take a branch, and the shell already says which one the reader
  // is looking at: a strip that ignored it would print the centre's day above one
  // branch's list without saying so.
  branchId: string | null = null,
  // A counter the screen bumps when it knows the ledger moved. The hook has no other way
  // to hear about a payment recorded through another request: its deps are the range.
  revision = 0,
): { data: ReportBundle; state: LoadState; forbidden: boolean } {
  const [data, setData] = useState<ReportBundle>({ appointments: null, rates: null, revenue: [] });
  const [state, setState] = useState<LoadState>("idle");
  const [forbidden, setForbidden] = useState(false);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const query = `from=${from}&to=${to}${branchId === null || branchId === "" ? "" : `&branch_id=${branchId}`}`;
        const [appointments, rates, revenue] = await Promise.all([
          get<{ totals?: { appointments?: number; by_status?: Record<string, number> }; by_day?: Record<string, number> }>(
            `providers/${providerId}/reports/appointments?${query}`,
          ),
          get<{ counts?: Record<string, number>; no_show_rate?: number | null; cancellation_rate?: number | null }>(
            `providers/${providerId}/reports/rates?${query}`,
          ),
          get<{ totals?: { currency?: string; collected_minor?: number; refunded_minor?: number; net_minor?: number }[] }>(
            `providers/${providerId}/reports/revenue?${query}`,
          ),
        ]);

        if (!live) return;

        setData({
          appointments: {
            total: appointments.totals?.appointments ?? 0,
            byStatus: appointments.totals?.by_status ?? {},
            byDay: appointments.by_day ?? {},
          },
          rates: {
            noShowRate: rates.no_show_rate ?? null,
            cancellationRate: rates.cancellation_rate ?? null,
            total: rates.counts?.total ?? 0,
          },
          // A total the API did not send is not a zero: the row says whether each
          // figure came back, and the screen prints only the ones that did.
          revenue: (revenue.totals ?? []).map((row) => ({
            currency: row.currency ?? "EGP",
            collected: row.collected_minor ?? 0,
            refunded: row.refunded_minor ?? 0,
            net: row.net_minor ?? 0,
            hasCollected: row.collected_minor !== undefined && row.collected_minor !== null,
            hasNet: row.net_minor !== undefined && row.net_minor !== null,
          })),
        });
        setState("ready");
      } catch (error) {
        if (!live) return;

        setForbidden(error instanceof Error && error.message === "403");
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, from, to, branchId, revision]);

  return { data, state, forbidden };
}

/** Today's money, in the currencies the ledger actually holds. */
export function useLedgerToday(
  providerId: string | null,
  branchId: string | null = null,
  revision = 0,
): { rows: ReportBundle["revenue"]; state: LoadState; forbidden: boolean } {
  const today = new Intl.DateTimeFormat("en-CA", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
  const { data, state, forbidden } = useReports(providerId, today, today, branchId, revision);

  return { rows: data.revenue, state, forbidden };
}
