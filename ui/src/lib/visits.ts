"use client";

import { useCallback, useEffect, useState } from "react";
import type { AppointmentStatus } from "@/lib/types";

/**
 * One row of `GET /providers/{provider}/appointments`, in the shape the screens draw.
 *
 * The API stores `starts_at` in UTC and keeps the branch's own timezone beside it, so
 * the day and the clock time below are the branch's, not the browser's: a clinic in
 * Cairo and a browser in London must agree on which visits belong to today.
 */
export interface Visit {
  id: string;
  ref: string;
  patientId: string;
  patientName: string;
  patientPhone: string;
  doctorId: string;
  doctorName: string;
  serviceId: string;
  serviceName: string;
  branchId: string;
  branchName: string;
  timezone: string;
  date: string;
  time: string;
  duration: number;
  status: AppointmentStatus;
  /** The confirmation call's answer: booked until the call centre decides. */
  confirmation: "booked" | "confirmed" | "not_confirmed" | "cancelled";
  /** The employee who took this call, and whether that is the signed-in one. */
  claimedByMe: boolean;
  hasOwner: boolean;
  amountMinor: number;
  /**
   * What is still owed on this visit, as the API's own obligation ledger says.
   *
   * Zero means one of three things - paid, voided, or never billed - so the screens
   * must not read it as "collected". Money collected is read from the ledger report,
   * never from a price minus a remainder.
   *
   * Null is a fourth thing: the price has not been set yet, so nothing is owed *and*
   * nothing has been settled. It is not zero.
   */
  dueMinor: number | null;
  /** True when the desk has not set this visit's price yet. */
  priceUndetermined: boolean;
  hasObligation: boolean;
  currency: string;
  obligationId: string | null;
}

export type LoadState = "idle" | "loading" | "ready" | "error";

interface ApiVisit {
  id: string;
  patient_id: string;
  patient_name: string | null;
  patient_phone: string | null;
  doctor_profile_id: string;
  doctor_name: string | null;
  offering_id: string;
  service_name_ar: string | null;
  service_name_en: string | null;
  branch_id: string;
  branch_name: string | null;
  branch_timezone: string | null;
  status: string;
  confirmation_state?: string;
  confirmation_owner_user_id?: string | null;
  confirmation_claimed_by_me?: boolean;
  starts_at: string;
  duration_minutes: number;
  booking_reference: string | null;
  price_minor: number;
  amount_due_minor: number | null;
  currency: string;
  obligation_id: string | null;
}

const FALLBACK_TIMEZONE = "Africa/Cairo";

/** The API writes `Y-m-d H:i:s` in UTC, with no marker on it. */
const asInstant = (value: string): Date =>
  new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

const dayIn = (value: string, timezone: string): string =>
  new Intl.DateTimeFormat("en-CA", {
    timeZone: timezone,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(asInstant(value));

const clockIn = (value: string, timezone: string): string =>
  new Intl.DateTimeFormat("en-GB", {
    timeZone: timezone,
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).format(asInstant(value));

const dayOffset = (days: number): string => {
  const date = new Date(Date.now() + days * 86_400_000);

  return new Intl.DateTimeFormat("en-CA", { timeZone: "UTC", year: "numeric", month: "2-digit", day: "2-digit" }).format(date);
};

const todayIn = (timezone: string): string =>
  new Intl.DateTimeFormat("en-CA", { timeZone: timezone, year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date());

const STATUSES: AppointmentStatus[] = [
  "pending_approval",
  "awaiting_payment",
  "confirmed",
  "checked_in",
  "in_progress",
  "completed",
  "cancelled",
  "no_show",
  "needs_reschedule",
];

const statusOf = (value: string): AppointmentStatus =>
  (STATUSES as string[]).includes(value) ? (value as AppointmentStatus) : "confirmed";

const mapVisit = (row: ApiVisit): Visit => {
  const timezone = row.branch_timezone ?? FALLBACK_TIMEZONE;

  return {
    id: row.id,
    ref: row.booking_reference ?? "",
    patientId: row.patient_id,
    patientName: row.patient_name ?? "",
    patientPhone: row.patient_phone ?? "",
    doctorId: row.doctor_profile_id,
    doctorName: row.doctor_name ?? "",
    serviceId: row.offering_id,
    serviceName: row.service_name_ar ?? row.service_name_en ?? "",
    branchId: row.branch_id,
    branchName: row.branch_name ?? "",
    timezone,
    date: dayIn(row.starts_at, timezone),
    time: clockIn(row.starts_at, timezone),
    duration: row.duration_minutes,
    status: statusOf(row.status),
    confirmation: (row.confirmation_state === "confirmed" || row.confirmation_state === "not_confirmed" || row.confirmation_state === "cancelled"
      ? row.confirmation_state
      : "booked") as "booked" | "confirmed" | "not_confirmed" | "cancelled",
    claimedByMe: row.confirmation_claimed_by_me === true,
    hasOwner: typeof row.confirmation_owner_user_id === "string" && row.confirmation_owner_user_id !== "",
    amountMinor: row.price_minor,
    // Null is "the desk has not set the price yet": not a due, and never a zero.
    dueMinor: row.amount_due_minor === null ? null : Math.max(0, row.amount_due_minor),
    priceUndetermined: row.amount_due_minor === null,
    hasObligation: row.obligation_id !== null,
    currency: row.currency,
    obligationId: row.obligation_id,
  };
};

const get = async <T,>(path: string): Promise<T> => {
  const answer = await fetch(`/api/proxy/${path}`, { cache: "no-store" });

  if (!answer.ok) throw new Error(String(answer.status));

  return (await answer.json()) as T;
};

/**
 * Today's visits for the signed-in person's centre.
 *
 * The list is fetched over a three-day window in UTC and then narrowed to the branch's
 * own day, because the API's date filters compare against the UTC column: a Cairo day
 * starts two hours before the UTC one ends, and asking for "today" as a single UTC date
 * would lose the first two hours of the clinic's morning.
 */
export function useTodayVisits(providerId: string | null): {
  visits: Visit[];
  state: LoadState;
  error: string | null;
  reload: () => void;
} {
  const [visits, setVisits] = useState<Visit[]>([]);
  const [state, setState] = useState<LoadState>("idle");
  const [error, setError] = useState<string | null>(null);
  const [tick, setTick] = useState(0);

  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setVisits([]);
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");
    setError(null);

    void (async () => {
      try {
        // The window is three days wide because the API filters on the UTC column, so
        // a day on either side can hold part of the branch's own day. Every page is
        // read: a clinic with more than a hundred visits must not see a short list.
        const collected: ApiVisit[] = [];

        for (let page = 1; page <= 10; page += 1) {
          const body = await get<{ data?: ApiVisit[]; meta?: { last_page?: number } }>(
            `providers/${providerId}/appointments?from=${dayOffset(-1)}&to=${dayOffset(1)}&per_page=100&page=${page}`,
          );
          collected.push(...(body.data ?? []));

          if (page >= (body.meta?.last_page ?? 1)) break;
        }

        const rows = collected
          .map(mapVisit)
          .filter((visit) => visit.date === todayIn(visit.timezone));

        if (!live) return;

        setVisits(rows);
        setState("ready");
      } catch (failure) {
        if (!live) return;

        setVisits([]);
        setState("error");
        setError(failure instanceof Error ? failure.message : "unreachable");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, tick]);

  return { visits, state, error, reload };
}

/**
 * One staff transition on a visit.
 *
 * The action is the state machine's own name (`check-in`, `start`, `complete`,
 * `no-show`), and the server refuses one the visit's state does not allow: this
 * function reports what the API answered rather than assuming it worked.
 */
export const transition = async (
  providerId: string,
  appointmentId: string,
  action: "check-in" | "start" | "complete" | "no-show",
  reason?: string,
): Promise<{ ok: boolean; status: number; message: string | null }> => {
  const answer = await fetch(`/api/proxy/providers/${providerId}/appointments/${appointmentId}/${action}`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(reason === undefined ? {} : { reason }),
  }).catch(() => null);

  if (answer === null) return { ok: false, status: 0, message: "تعذّر الوصول إلى الخادم." };

  const body = (await answer.json().catch(() => ({}))) as { message?: string; reason?: string };

  return { ok: answer.ok, status: answer.status, message: body.message ?? body.reason ?? null };
};

/**
 * Today's collected money, from the ledger the finance screens read.
 *
 * This is the only honest source: an appointment row says what is still owed, not what
 * was taken, and a voided or unbilled visit looks exactly like a paid one from there.
 */
export function useTodayRevenue(providerId: string | null): { net: number; state: LoadState } {
  const [net, setNet] = useState(0);
  const [state, setState] = useState<LoadState>("idle");

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const day = dayOffset(0);
        const body = await get<{ rows?: { day: string; net_minor?: number }[] }>(
          `providers/${providerId}/reports/revenue?from=${day}&to=${day}`,
        );

        if (!live) return;

        // Minor units, like every other amount the screens format with `money()`.
        setNet((body.rows ?? []).reduce((sum, row) => sum + (row.net_minor ?? 0), 0));
        setState("ready");
      } catch {
        if (!live) return;

        setNet(0);
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId]);

  return { net, state };
}

/** The last seven days, as the provider's own report counts them. */
export function useWeekCounts(providerId: string | null): { byDay: Record<string, number>; state: LoadState } {
  const [byDay, setByDay] = useState<Record<string, number>>({});
  const [state, setState] = useState<LoadState>("idle");

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const body = await get<{ by_day?: Record<string, number> }>(
          `providers/${providerId}/reports/appointments?from=${dayOffset(-6)}&to=${dayOffset(0)}`,
        );

        if (!live) return;

        setByDay(body.by_day ?? {});
        setState("ready");
      } catch {
        if (!live) return;

        setByDay({});
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId]);

  return { byDay, state };
}

/** The last seven days of money, from the ledger the finance screens read. */
export function useWeekRevenue(providerId: string | null): {
  byDay: Record<string, number>;
  currency: string;
  state: LoadState;
} {
  const [byDay, setByDay] = useState<Record<string, number>>({});
  const [currency, setCurrency] = useState("");
  const [state, setState] = useState<LoadState>("idle");

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const body = await get<{
          rows?: { day: string; net_minor?: number; currency?: string }[];
        }>(`providers/${providerId}/reports/revenue?from=${dayOffset(-6)}&to=${dayOffset(0)}`);

        // The report gives one row per day, branch and currency. Currencies are never
        // added together, so the chart keeps the first currency it sees, says which one
        // it drew, and leaves the other currencies out of the line rather than pretending
        // a riyal and a pound are the same money.
        const flat: Record<string, number> = {};
        let drawn = "";

        for (const row of body.rows ?? []) {
          const code = (row.currency ?? "").trim().toUpperCase();

          if (drawn === "") drawn = code;

          if (code !== drawn) continue;

          flat[row.day] = (flat[row.day] ?? 0) + (row.net_minor ?? 0) / 100;
        }

        if (!live) return;

        setByDay(flat);
        setCurrency(drawn);
        setState("ready");
      } catch {
        if (!live) return;

        setByDay({});
        setCurrency("");
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId]);

  return { byDay, currency, state };
}

/** The seven local days ending today, oldest first, as `YYYY-MM-DD`. */
export const lastSevenDays = (): string[] => {
  const days: string[] = [];

  for (let offset = -6; offset <= 0; offset += 1) {
    const date = new Date(Date.now() + offset * 86_400_000);
    days.push(new Intl.DateTimeFormat("en-CA", { timeZone: FALLBACK_TIMEZONE, year: "numeric", month: "2-digit", day: "2-digit" }).format(date));
  }

  return days;
};

export const shortDay = (day: string): string => {
  const [, month, date] = day.split("-");

  return `${Number(date)}/${Number(month)}`;
};

/** One row of `GET /providers/{provider}/patients`. */
export interface PatientRow {
  id: string;
  name: string;
  phone: string;
  visits: number;
}

/**
 * The centre's patients, searched on the server.
 *
 * The API answers one row per patient of this provider with how many appointments that
 * patient has here; it does not carry a balance or a clinical record, and this hook does
 * not invent either.
 */
export function useProviderPatients(
  providerId: string | null,
  query: string,
): { patients: PatientRow[]; total: number; state: LoadState } {
  const [patients, setPatients] = useState<PatientRow[]>([]);
  const [total, setTotal] = useState(0);
  const [state, setState] = useState<LoadState>("idle");

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    const timer = window.setTimeout(() => {
      void (async () => {
        try {
          const search = query.trim() === "" ? "" : `&q=${encodeURIComponent(query.trim())}`;
          const body = await get<{
            data?: { patient_id: string; display_name: string; phone: string | null; appointment_count: number }[];
            meta?: { total?: number };
          }>(`providers/${providerId}/patients?per_page=100${search}`);

          if (!live) return;

          setPatients(
            (body.data ?? []).map((row) => ({
              id: row.patient_id,
              name: row.display_name,
              phone: row.phone ?? "",
              visits: row.appointment_count,
            })),
          );
          setTotal(body.meta?.total ?? (body.data ?? []).length);
          setState("ready");
        } catch {
          if (!live) return;

          setPatients([]);
          setTotal(0);
          setState("error");
        }
      })();
    }, 250);

    return () => {
      live = false;
      window.clearTimeout(timer);
    };
  }, [providerId, query]);

  return { patients, total, state };
}
