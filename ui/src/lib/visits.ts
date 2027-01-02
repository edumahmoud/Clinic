"use client";

import { readThrough, forgetReads } from "@/lib/read-cache";
import { useCallback, useEffect, useRef, useState } from "react";
import type { AppointmentStatus } from "@/lib/types";
import { shiftDay, todayInBranch, visitDay } from "@/lib/days";
import { proxied } from "@/lib/url";
import { countByDay } from "./week-counts.js";

/**
 * One row of `GET /providers/{provider}/appointments`, in the shape the screens draw.
 *
 * The API stores `starts_at` in UTC and keeps the branch's own timezone beside it, so
 * the day and the clock time below are the branch's, not the browser's: a clinic in
 * Cairo and a browser in London must agree on which visits belong to today.
 */
export interface VisitHistoryRow {
  fromStatus: string | null;
  toStatus: string;
  /** True when the row did not change the state: the visit moved, it did not transition. */
  moved: boolean;
  reason: string | null;
  actorName: string;
  at: string;
}

export interface Visit {
  id: string;
  ref: string;
  patientId: string;
  patientName: string;
  /** The patient's picture on this visit, when the API sends one: the drawer draws it. */
  patientPhotoUrl: string | null;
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
  /** The instant the visit starts, as the API stores it (UTC, `Y-m-d H:i:s`). */
  startsAt: string;
  duration: number;
  status: AppointmentStatus;
  /**
   * How the visit was confirmed: `booked` until somebody says so, `confirmed` for a
   * phone call, `confirmed_in_person` for a person who was at the desk - a record that
   * never claims a call that did not happen.
   */
  confirmation: "booked" | "confirmed" | "confirmed_in_person" | "not_confirmed" | "cancelled";
  /** Who recorded that confirmation, and when: the desk for an in-person one. */
  recordedByName: string;
  recordedAt: string | null;
  /** The employee who took this call, and whether that is the signed-in one. */
  claimedByMe: boolean;
  hasOwner: boolean;
  /** The holder's name and the instant he took it, for the sheet's own line. */
  ownerName: string;
  claimedAt: string | null;
  /** A visit past its end with nothing recorded: the desk still owes it an answer. */
  needsOutcome: boolean;
  /** When the patient arrived, and when the doctor took them: null until it happens. */
  checkedInAt: string | null;
  startedAt: string | null;
  /**
   * The visit's own log, oldest first.
   *
   * A row whose status did not change is a note on the visit rather than a transition:
   * a move says confirmed to confirmed and carries the two times in its reason.
   */
  history: VisitHistoryRow[];
  /** The API's per-action answer; empty when the API does not send one. */
  can: Record<string, boolean>;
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
  /**
   * Whether the API says a charge was raised on this visit.
   *
   * True and false are the API's answers; null is the field being absent, which is what
   * the live API sends today and is not the same thing as false. A moved visit carries its
   * charge to the new one, so a visit that was moved correctly owes nothing - and a screen
   * must say that rather than print a zero that reads as paid.
   */
  billed: boolean | null;
  currency: string;
  obligationId: string | null;
}

/**
 * What a screen may say about its data.
 *
 * `stale` is the one that matters on a screen the clinic works from: the list on screen
 * was read once and is no longer being updated, so it is still worth drawing and must
 * never be mistaken for the day as it is now. `no-provider` is not an empty day either:
 * there is no centre to ask about yet.
 */
export type LoadState = "idle" | "loading" | "ready" | "stale" | "error" | "no-provider";

interface ApiVisit {
  id: string;
  patient_id: string;
  patient_name: string | null;
  patient_photo_url?: string | null;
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
  /** Who holds the call, and since when: the API's own fields, null when unheld. */
  confirmation_owner_name?: string | null;
  confirmation_claimed_at?: string | null;
  /** Who recorded the confirmation itself, and when: the desk for an in-person one. */
  confirmation_updated_by_name?: string | null;
  confirmation_updated_at?: string | null;
  checked_in_at?: string | null;
  needs_outcome?: boolean;
  started_at?: string | null;
  /** The API's own answer to "may this person do this", per action. */
  can?: Record<string, boolean> | null;
  starts_at: string;
  duration_minutes: number;
  booking_reference: string | null;
  price_minor: number;
  amount_due_minor: number | null;
  /** Whether a charge was ever raised on this visit. Absent from the API as it stands. */
  billed?: boolean | null;
  currency: string;
  obligation_id: string | null;
  /** The visit's log, sent on the single visit and absent from the lists. */
  history?: ApiHistoryRow[] | null;
}

interface ApiHistoryRow {
  from_status: string | null;
  to_status: string;
  moved?: boolean;
  reason: string | null;
  actor_role?: string | null;
  actor_name?: string | null;
  at: string;
}

const FALLBACK_TIMEZONE = "Africa/Cairo";

/** The API writes `Y-m-d H:i:s` in UTC, with no marker on it. */
const asInstant = (value: string): Date =>
  new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

const clockIn = (value: string, timezone: string): string =>
  new Intl.DateTimeFormat("en-GB", {
    timeZone: timezone,
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).format(asInstant(value));

// The day the centre is living, not the day in Greenwich. A report's from/to are the
// branch's own dates, and the API reads them that way: asking for the UTC day at 1am in
// Cairo asks for yesterday, and the home screen then reports yesterday's money as today's.
const dayOffset = (days: number): string => {
  const date = new Date(Date.now() + days * 86_400_000);

  return new Intl.DateTimeFormat("en-CA", { timeZone: FALLBACK_TIMEZONE, year: "numeric", month: "2-digit", day: "2-digit" }).format(date);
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
  "cancelled_by_patient",
  "cancelled_by_provider",
  "cancelled_by_platform",
  "no_show",
  "needs_reschedule",
  "rescheduled",
  "expired",
];

/** The statuses a visit has left behind: nothing more is written on it. */
const CLOSED: string[] = [
  "completed",
  "no_show",
  "cancelled_by_patient",
  "cancelled_by_provider",
  "cancelled_by_platform",
  "rescheduled",
];

/** Whether the visit is still open for its doctor to write in. */
export const visitIsOpen = (status: string): boolean => !CLOSED.includes(status);

/**
 * Whether the visit has begun.
 *
 * The API writes UTC without a marker, so a bare timestamp is read as UTC rather than
 * as the browser's own zone - the same rule the visit sheet has always used.
 */
export const visitHasStarted = (startsAt: string | null | undefined, now: number = Date.now()): boolean => {
  if (startsAt === null || startsAt === undefined || startsAt === "") return false;

  return new Date(/[zZ]|[+-]\d\d:\d\d$/.test(startsAt) ? startsAt : `${startsAt.replace(" ", "T")}Z`).getTime() <= now;
};

const statusOf = (value: string): AppointmentStatus =>
  (STATUSES as string[]).includes(value) ? (value as AppointmentStatus) : "unknown";

const mapVisit = (row: ApiVisit): Visit => {
  const timezone = row.branch_timezone ?? FALLBACK_TIMEZONE;

  return {
    id: row.id,
    ref: row.booking_reference ?? "",
    patientId: row.patient_id,
    patientName: row.patient_name ?? "",
    patientPhotoUrl: patientPhoto(row.patient_photo_url),
    patientPhone: row.patient_phone ?? "",
    doctorId: row.doctor_profile_id,
    doctorName: row.doctor_name ?? "",
    serviceId: row.offering_id,
    serviceName: row.service_name_ar ?? row.service_name_en ?? "",
    branchId: row.branch_id,
    branchName: row.branch_name ?? "",
    timezone,
    date: visitDay(row.starts_at, timezone),
    time: clockIn(row.starts_at, timezone),
    startsAt: row.starts_at,
    duration: row.duration_minutes,
    status: statusOf(row.status),
    confirmation: (row.confirmation_state === "confirmed" || row.confirmation_state === "confirmed_in_person" || row.confirmation_state === "not_confirmed" || row.confirmation_state === "cancelled"
      ? row.confirmation_state
      : "booked") as "booked" | "confirmed" | "confirmed_in_person" | "not_confirmed" | "cancelled",
    recordedByName: row.confirmation_updated_by_name ?? "",
    recordedAt: row.confirmation_updated_at ?? null,
    claimedByMe: row.confirmation_claimed_by_me === true,
    hasOwner: typeof row.confirmation_owner_user_id === "string" && row.confirmation_owner_user_id !== "",
    ownerName: row.confirmation_owner_name ?? "",
    claimedAt: row.confirmation_claimed_at ?? null,
    needsOutcome: row.needs_outcome === true,
    checkedInAt: row.checked_in_at ?? null,
    startedAt: row.started_at ?? null,
    history: (row.history ?? []).map((entry) => ({
      fromStatus: entry.from_status,
      toStatus: entry.to_status,
      moved: entry.moved === true || (entry.from_status !== null && entry.from_status === entry.to_status),
      reason: entry.reason,
      actorName: entry.actor_name ?? "",
      at: entry.at,
    })),
    can: row.can ?? {},
    amountMinor: row.price_minor,
    // Null is "the desk has not set the price yet": not a due, and never a zero.
    // A number the API sent, or nothing. A value in any other shape is "not determined"
    // rather than NaN: the owed filter would drop NaN without a trace, and a visit with a
    // due would vanish from the list instead of reading that its amount is unknown.
    dueMinor: typeof row.amount_due_minor === "number" ? Math.max(0, row.amount_due_minor) : null,
    priceUndetermined: typeof row.amount_due_minor !== "number",
    hasObligation: row.obligation_id !== null,
    // Only a boolean the API actually sent counts; a missing field stays missing.
    billed: typeof row.billed === "boolean" ? row.billed : null,
    currency: row.currency,
    obligationId: row.obligation_id,
  };
};

const get = async <T,>(path: string, fresh = false): Promise<T> =>
  readThrough(
    path,
    async () => {
      const answer = await fetch(`/api/proxy/${path}`, { cache: "no-store" });

      if (!answer.ok) throw new Error(String(answer.status));

      return (await answer.json()) as T;
    },
    { fresh },
  );

/**
 * One day's visits for the signed-in person's centre.
 *
 * The list is fetched over a three-day window in UTC and then narrowed to the branch's
 * own day, because the API's date filters compare against the UTC column: a Cairo day
 * starts two hours before the UTC one ends, and asking for one UTC date would lose the
 * first two hours of the clinic's morning.
 *
 * The call centre works the day it is calling, which is rarely today, so the day is an
 * argument. While the screen is open the list keeps itself current: one small request
 * every ten seconds, and nothing is written to state when the answer is the same as the
 * one already on screen - a poll that redraws an unchanged list is a poll that makes the
 * screen flicker and the browser work for nothing. The timer stops while the tab is in
 * the background and the list catches up the moment it comes back.
 */
/**
 * One visit, read by its own id.
 *
 * A door carries the visit it was opened from, and that visit is not always in a day's
 * live list: a cancelled or missed visit is history the lists leave out on purpose. Read
 * by id, the record shows the visit that was asked for instead of falling back to
 * whichever row the list happened to hold.
 */
export function useVisitById(
  providerId: string | null,
  id: string | null,
  nonce = 0,
): { visit: Visit | null; state: LoadState } {
  const [visit, setVisit] = useState<Visit | null>(null);
  const [state, setState] = useState<LoadState>("idle");

  useEffect(() => {
    if (providerId === null || providerId === "" || id === null || id === "") {
      setVisit(null);
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const body = await get<{ data?: ApiVisit }>(`providers/${providerId}/appointments/${id}`, true);

        if (!live) return;

        if (body.data === undefined) {
          setVisit(null);
          setState("error");

          return;
        }

        setVisit(mapVisit(body.data));
        setState("ready");
      } catch {
        if (live) {
          setVisit(null);
          setState("error");
        }
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, id, nonce]);

  return { visit, state };
}

export function useDayVisits(
  providerId: string | null,
  day: string,
  branchId = "",
  poll = false,
): {
  visits: Visit[];
  state: LoadState;
  error: string | null;
  /** When the rows on screen were last read successfully, while `state` is `stale`. */
  staleSince: string | null;
  reload: () => void;
} {
  const [visits, setVisits] = useState<Visit[]>([]);
  const [state, setState] = useState<LoadState>("idle");
  const [error, setError] = useState<string | null>(null);
  const [staleSince, setStaleSince] = useState<string | null>(null);
  const [tick, setTick] = useState(0);
  // Whether the screen is holding rows that were read successfully. A failure with rows
  // is stale; a failure without them is an error. The two are not the same screen.
  const have = useRef(false);
  // The last token the server answered with, and the question it answered about. A poll
  // that carries the same token has nothing to say, so nothing is written and nothing is
  // drawn again - and a screen that re-renders for another reason does not fetch the day
  // a second time, because the question has not changed either.
  const seen = useRef<{ key: string; token: string | null }>({ key: "", token: null });
  // What the last read actually drew, and whether the last question failed. A screen
  // that drew nothing, or that could not read at all, has nothing to keep: the next
  // probe must read the rows even when the token has not moved. Without this a screen
  // whose first read was empty stayed empty for as long as the token stood still - a
  // booking made after it never appeared, and refreshing did not help.
  const drew = useRef<{ empty: boolean; failed: boolean }>({ empty: true, failed: false });

  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setVisits([]);
      have.current = false;
      setState("no-provider");

      return;
    }

    // A new day, a new branch or a reloaded screen is a new question: the token from the
    // last one says nothing about this one, and neither do the rows it drew.
    const key = `${providerId}|${day}|${branchId}|${tick}`;

    if (seen.current.key !== key) {
      seen.current = { key, token: null };
      have.current = false;
      drew.current = { empty: true, failed: false };
    }

    let live = true;
    let timer: number | null = null;

    const range = `from=${shiftDay(day, -1)}&to=${shiftDay(day, 1)}${branchId === "" ? "" : `&branch_id=${encodeURIComponent(branchId)}`}`;

    /** The rows themselves, read only when the token says they changed. */
    const read = async (): Promise<void> => {
      const collected: ApiVisit[] = [];

      // Every page is read: a clinic with more than a hundred visits must not see a
      // short list.
      for (let page = 1; page <= 10; page += 1) {
        const body = await get<{ data?: ApiVisit[]; meta?: { last_page?: number } }>(
          `providers/${providerId}/appointments?${range}&per_page=100&page=${page}`,
        );
        collected.push(...(body.data ?? []));

        if (page >= (body.meta?.last_page ?? 1)) break;
      }

      if (!live) return;

      const rows = collected.map(mapVisit).filter((visit) => visit.date === day);

      setVisits(rows);
      have.current = true;
      drew.current = { empty: rows.length === 0, failed: false };
      setState("ready");
      setError(null);
      setStaleSince(null);
    };

    /**
     * One short question: did anything change?
     *
     * The answer is a token built from the row count, the last write and a checksum of
     * the fields a screen draws, so a poll costs a handful of bytes instead of the day.
     */
    const probe = async (): Promise<void> => {
      try {
        const body = await get<{ revision?: string }>(`providers/${providerId}/appointments/revision?${range}`, true);
        const token = typeof body.revision === "string" ? body.revision : "";

        if (!live) return;

        // The shortcut is only worth taking when there is something on screen to keep:
        // an empty day and a failed read both ask again, so a screen can never sit on a
        // stale empty list while the day fills up behind it.
        if (token === seen.current.token && seen.current.token !== null && !drew.current.empty && !drew.current.failed) {
          setState("ready");

          return;
        }

        seen.current = { key: seen.current.key, token };
        await read();
      } catch (failure) {
        if (!live) return;

        // A failed read is never drawn as an empty day. With rows already on screen the
        // list stays and is marked stale, with the moment it was last current; with
        // nothing on screen the screen says the read failed.
        const message = failure instanceof Error ? failure.message : "unreachable";

        drew.current = { ...drew.current, failed: true };
        setError(message);

        if (have.current) {
          setState("stale");
          setStaleSince((previous) => previous ?? new Date().toISOString());
        } else {
          setVisits([]);
          setState("error");
          setStaleSince(null);
        }
      }
    };

    const start = (): void => {
      if (timer !== null || !poll) return;

      // A minute, not a few seconds: this is the clinic's own server and the manager's own
      // account, and a queue that is a minute old is a queue, not a lie.
      timer = window.setInterval(() => void probe(), 60_000);
    };

    const stop = (): void => {
      if (timer === null) return;

      window.clearInterval(timer);
      timer = null;
    };

    const onVisibility = (): void => {
      if (document.visibilityState === "hidden") {
        stop();

        return;
      }

      // Coming back is a reason to ask once, immediately, before the timer resumes.
      void probe();
      start();
    };

    setState("loading");
    void probe();
    start();
    document.addEventListener("visibilitychange", onVisibility);

    // Screens that do not poll still refresh when the person comes back to them: a
    // console left open all morning must not show the morning's list at noon. Focus is
    // the browser's own signal, so a screen the desk switched away from and back to asks
    // once, and one that is not on screen asks nothing.
    const onFocus = (): void => {
      if (document.visibilityState === "visible") void probe();
    };

    window.addEventListener("focus", onFocus);

    return () => {
      live = false;
      stop();
      document.removeEventListener("visibilitychange", onVisibility);
      window.removeEventListener("focus", onFocus);
    };
  }, [providerId, day, branchId, poll, tick]);

  return { visits, state, error, staleSince, reload };
}

/** Today's visits, for the screens that work the day as it happens. */
export function useTodayVisits(providerId: string | null, branchId = ""): {
  visits: Visit[];
  state: LoadState;
  error: string | null;
  staleSince: string | null;
  reload: () => void;
} {
  return useDayVisits(providerId, todayInBranch(), branchId);
}

/**
 * A week of visits, in one read.
 *
 * The appointments endpoint already answers a range (`from`/`to`), so the week is one
 * request rather than seven. The rows come back for the whole range; the grid decides
 * which day each one belongs to, so nothing here filters by date.
 */
/**
 * The worklist: every booking still waiting for its confirmation call.
 *
 * Not a day's view - the calls owed are owed whatever day the visit falls on - so the
 * question is asked of the API by state rather than by date, oldest first, which is the
 * order the list answers them in. It empties as the calls are made, and a booking leaves
 * the moment it is confirmed or cancelled.
 *
 * One bound, and it only looks backwards: a visit whose day has ended cannot be called
 * any more. The sweep has already recorded it as a no-show, and leaving it here would put
 * a visit nobody can ring at the top of a list of calls to make, forever. There is no
 * forward bound, because a booking for next month owes the same call as one for this
 * afternoon - capping the list at today hid every booking made ahead of its day.
 */
export function useCallWorklist(
  providerId: string | null,
  branchId = "",
): { visits: Visit[]; state: LoadState; error: string | null; reload: () => void } {
  const [visits, setVisits] = useState<Visit[]>([]);
  const [state, setState] = useState<LoadState>("idle");
  const [error, setError] = useState<string | null>(null);
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setVisits([]);
      setState("no-provider");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const collected: ApiVisit[] = [];
        const scope = branchId === "" ? "" : `&branch_id=${encodeURIComponent(branchId)}`;

        for (let page = 1; page <= 10; page += 1) {
          // From today onwards, with no end: every booking that still owes a call,
          // whenever its day is. The API drops the closed statuses on its own.
          const body = await get<{ data?: ApiVisit[]; meta?: { last_page?: number } }>(
            `providers/${providerId}/appointments?confirmation_state=booked&from=${todayInBranch()}&per_page=100&page=${page}${scope}`,
          );
          collected.push(...(body.data ?? []));

          if (page >= (body.meta?.last_page ?? 1)) break;
        }

        if (!live) return;

        // Oldest first: the call owed longest is the one to make next.
        setVisits(
          collected
            .map(mapVisit)
            // A visit that is over is a record, not a call: its confirmation still says
            // `booked` because nobody rang, and that is exactly why it must not sit in the
            // list of people to ring. Only the two states still ahead of the phone line
            // belong in the queue.
            .filter((visit) => visit.confirmation === "booked" && (visit.status === "confirmed" || visit.status === "checked_in"))
            .sort((left, right) => `${left.date} ${left.time}`.localeCompare(`${right.date} ${right.time}`)),
        );
        setState("ready");
        setError(null);
      } catch (failure) {
        if (!live) return;

        setError(failure instanceof Error ? failure.message : null);
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, branchId, tick]);

  return { visits, state, error, reload };
}

export function useWeekVisits(
  providerId: string | null,
  startDay: string,
  branchId = "",
): { visits: Visit[]; state: LoadState; error: string | null; reload: () => void } {
  const [visits, setVisits] = useState<Visit[]>([]);
  const [state, setState] = useState<LoadState>("idle");
  const [error, setError] = useState<string | null>(null);
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setVisits([]);
      setState("no-provider");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const collected: ApiVisit[] = [];
        const range = `from=${startDay}&to=${shiftDay(startDay, 6)}${branchId === "" ? "" : `&branch_id=${encodeURIComponent(branchId)}`}`;

        for (let page = 1; page <= 10; page += 1) {
          const body = await get<{ data?: ApiVisit[]; meta?: { last_page?: number } }>(
            `providers/${providerId}/appointments?${range}&per_page=100&page=${page}`,
          );
          collected.push(...(body.data ?? []));

          if (page >= (body.meta?.last_page ?? 1)) break;
        }

        if (!live) return;

        setVisits(collected.map(mapVisit));
        setError(null);
        setState("ready");
      } catch {
        if (!live) return;

        setVisits([]);
        setError("failed");
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, startDay, branchId, tick]);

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

  if (answer === null) return { ok: false, status: 0, message: "تعذّر تحميل البيانات. حاول تاني." };

  const body = (await answer.json().catch(() => ({}))) as { message?: string; reason?: string };

  if (answer.ok) forgetReads();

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
export function useWeekCounts(
  providerId: string | null,
  fromReports = true,
): {
  byDay: Record<string, number>;
  state: LoadState;
  reload: () => void;
} {
  const [byDay, setByDay] = useState<Record<string, number>>({});
  const [state, setState] = useState<LoadState>("idle");
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        // The report is one request, and it is the supervisor's and the accountant's to
        // read. Everyone else - the desk, the phone line, a doctor's home - counts the
        // same week from the appointments list, which is the data their role may read.
        if (fromReports) {
          const body = await get<{ by_day?: Record<string, number> }>(
            `providers/${providerId}/reports/appointments?from=${dayOffset(-6)}&to=${dayOffset(0)}`,
          );

          if (!live) return;

          setByDay(body.by_day ?? {});
          setState("ready");

          return;
        }

        const collected: ApiVisit[] = [];
        const range = `from=${dayOffset(-6)}&to=${dayOffset(0)}`;

        for (let page = 1; page <= 10; page += 1) {
          const body = await get<{ data?: ApiVisit[]; meta?: { last_page?: number } }>(
            `providers/${providerId}/appointments?${range}&per_page=100&page=${page}`,
          );
          collected.push(...(body.data ?? []));

          if (page >= (body.meta?.last_page ?? 1)) break;
        }

        if (!live) return;

        setByDay(countByDay(collected.map(mapVisit)));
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
  }, [providerId, fromReports, tick]);

  return { byDay, state, reload };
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
  /** Null for a registered person the desk may not open: the row says the account
   *  exists and carries no address, so there is nothing to click through to. */
  id: string | null;
  name: string;
  phone: string;
  visits: number;
  /** Registered here and never seen. The manager's list carries these rows and says so
   *  on the row; nobody else is given them at all. */
  registeredNoVisit: boolean;
  /** The last visit this centre holds, whatever the branch. */
  lastVisitAt: string | null;
  /** The patient's picture, when the centre has one; null draws the initials. */
  photoUrl: string | null;
}

/** The directory's two questions about visits: everyone, or only the never-seen. */
export type PatientVisitFilter = "all" | "none";

/** The directory's order: the name, or the most recently seen first. */
export type PatientSort = "name" | "recent";

/**
 * A patient's picture, as the API hands it.
 *
 * The address is minted by the API at read time and served on its own origin, so it
 * comes through the proxy that carries the session - the console never builds it and
 * never stores one, which is what made a stored address expire ten minutes after an
 * upload.
 */
const patientPhoto = (path: string | null | undefined): string | null =>
  typeof path === "string" && path !== "" ? proxied(path) : null;

/** One visit row on the patient's own page, as the centre recorded it. */
export interface PatientVisit {
  id: string;
  /** What the visit is: an ordinary visit, or the follow-up a doctor asked for. */
  kind?: "visit" | "followup";
  startsAt: string;
  status: AppointmentStatus;
  /**
   * The call centre's decision, when the endpoint sends it.
   *
   * A visit is محجوز until the phone line decides مؤكد or لم يرد or ملغي; the status is
   * the visit's own state on the day. The patient endpoint does not send this field yet,
   * so the row falls back to the status rather than inventing a confirmation.
   */
  confirmation?: "booked" | "confirmed" | "not_confirmed" | "cancelled";
  reference: string;
  doctorName: string;
  serviceName: string;
  branchName: string;
  timezone: string;
}

export interface PatientPage {
  id: string;
  name: string;
  phone: string;
  dateOfBirth: string | null;
  since: string | null;
  stats: {
    visits: number;
    completed: number;
    noShows: number;
    lastVisitAt: string | null;
    nextVisitAt: string | null;
  };
  medicalFileAllowed: boolean;
  photoUrl: string | null;
  visits: PatientVisit[];
}

/**
 * One patient of this centre, with the visits it gave them.
 *
 * The API answers the operational record only. The medical file is a separate door with
 * its own rule, and the page is told whether that door opens to this reader - never the
 * clinical content itself.
 */
export function useProviderPatient(
  providerId: string | null,
  patientId: string,
  /** The branch the reader is working in. A grant made for one branch is answered for
   *  that branch only, so a request that names none is refused - which read on screen as
   *  "no permission" for a member who holds the grant on their own branch. */
  branchId: string | null = null,
): { patient: PatientPage | null; state: LoadState; error: string; reload: () => void } {
  const [patient, setPatient] = useState<PatientPage | null>(null);
  const [state, setState] = useState<LoadState>("idle");
  const [error, setError] = useState("");
  const [tick, setTick] = useState(0);

  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "" || patientId === "") {
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const where = branchId === null || branchId === "" ? "" : `?branch_id=${encodeURIComponent(branchId)}`;
        const answer = await fetch(
          `/api/proxy/providers/${encodeURIComponent(providerId)}/patients/${encodeURIComponent(patientId)}${where}`,
          { cache: "no-store" },
        );
        const body = (await answer.json().catch(() => ({}))) as {
          patient?: {
            id: string;
            name: string;
            phone: string | null;
            date_of_birth: string | null;
            since: string | null;
            photo_url?: string | null;
          };
          stats?: {
            visits?: number;
            completed?: number;
            no_shows?: number;
            last_visit_at?: string | null;
            next_visit_at?: string | null;
          };
          medical_file_allowed?: boolean;
          visits?: {
            id: string;
            starts_at: string;
            status: string;
            confirmation_state?: string | null;
            booking_reference: string | null;
            doctor_name: string | null;
            service_name: string | null;
            kind?: string | null;
            branch_name: string | null;
            branch_timezone: string | null;
          }[];
          reason?: string;
        };

        if (!live) return;

        if (!answer.ok || body.patient === undefined) {
          setPatient(null);
          setError(answer.status === 403 ? "forbidden" : answer.status === 404 ? "missing" : "failed");
          setState("error");

          return;
        }

        setPatient({
          id: body.patient.id,
          name: body.patient.name,
          phone: body.patient.phone ?? "",
          dateOfBirth: body.patient.date_of_birth,
          since: body.patient.since,
          stats: {
            visits: body.stats?.visits ?? 0,
            completed: body.stats?.completed ?? 0,
            noShows: body.stats?.no_shows ?? 0,
            lastVisitAt: body.stats?.last_visit_at ?? null,
            nextVisitAt: body.stats?.next_visit_at ?? null,
          },
          medicalFileAllowed: body.medical_file_allowed === true,
          photoUrl: patientPhoto(body.patient.photo_url),
          visits: (body.visits ?? []).map((visit) => ({
            id: visit.id,
            startsAt: visit.starts_at,
            kind: visit.kind === "followup" ? "followup" : "visit",
            status: statusOf(visit.status),
            confirmation:
              visit.confirmation_state === "confirmed" ||
              visit.confirmation_state === "not_confirmed" ||
              visit.confirmation_state === "cancelled" ||
              visit.confirmation_state === "booked"
                ? visit.confirmation_state
                : undefined,
            reference: visit.booking_reference ?? "",
            doctorName: visit.doctor_name ?? "",
            serviceName: visit.service_name ?? "",
            branchName: visit.branch_name ?? "",
            timezone: visit.branch_timezone ?? FALLBACK_TIMEZONE,
          })),
        });
        setError("");
        setState("ready");
      } catch {
        if (!live) return;

        setPatient(null);
        setError("failed");
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, patientId, branchId, tick]);

  return { patient, state, error, reload };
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
  /** Wait for a query before asking at all: a screen that must not open on the whole
   *  directory passes true, and no request is made until something is typed. */
  requireQuery = false,
  /** Everyone, or only the people this centre has registered and never seen. */
  filter: PatientVisitFilter = "all",
  sort: PatientSort = "name",
  /** The branch the search belongs to: the API answers a branch-scoped grant only when
   *  the request names its branch. */
  branchId: string | null = null,
): {
  patients: PatientRow[];
  total: number;
  state: LoadState;
  refusal: string | null;
  /** Ask the same question again - after a file was opened, the list is a new answer. */
  reload: () => void;
} {
  const [tick, setTick] = useState(0);
  const [patients, setPatients] = useState<PatientRow[]>([]);
  const [total, setTotal] = useState(0);
  const [state, setState] = useState<LoadState>("idle");
  // The status the API refused with, when it refused: the screen says why, not just
  // "failed", and a refusal is never drawn as an empty list.
  const [refusal, setRefusal] = useState<string | null>(null);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setState("idle");

      return;
    }

    if (requireQuery && query.trim() === "") {
      setPatients([]);
      setTotal(0);
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    const timer = window.setTimeout(() => {
      void (async () => {
        try {
          const search = query.trim() === "" ? "" : `&q=${encodeURIComponent(query.trim())}`;
          const only = filter === "none" ? "&visits=none" : "";
          const order = sort === "recent" ? "&sort=recent" : "";
          const where = branchId === null || branchId === "" ? "" : `&branch_id=${encodeURIComponent(branchId)}`;
          const body = await get<{
            data?: {
              patient_id: string | null;
              display_name: string;
              phone: string | null;
              appointment_count: number;
              registered_no_visit?: boolean;
              last_visit_at?: string | null;
              photo_url?: string | null;
            }[];
            meta?: { total?: number };
          }>(`providers/${providerId}/patients?per_page=100${search}${only}${order}${where}`);

          if (!live) return;

          setPatients(
            (body.data ?? []).map((row) => ({
              id: row.patient_id ?? null,
              name: row.display_name,
              phone: row.phone ?? "",
              visits: row.appointment_count,
              registeredNoVisit: row.registered_no_visit === true,
              lastVisitAt: row.last_visit_at ?? null,
              photoUrl: patientPhoto(row.photo_url),
            })),
          );
          setTotal(body.meta?.total ?? (body.data ?? []).length);
          setRefusal(null);
          setState("ready");
        } catch (error) {
          if (!live) return;

          setPatients([]);
          setTotal(0);
          setRefusal(error instanceof Error && error.message !== "" ? error.message : null);
          setState("error");
        }
      })();
    }, 250);

    return () => {
      live = false;
      window.clearTimeout(timer);
    };
  }, [providerId, query, requireQuery, filter, sort, branchId, tick]);

  return {
    patients,
    total,
    state,
    refusal,
    reload: () => setTick((value) => value + 1),
  };
}

/**
 * One row of the archive: a visit that is over.
 *
 * The archive is not a list to work from. It answers the questions a dispute asks - when
 * the booking was taken, when the visit was meant to happen, whether anyone rang, and who
 * closed it and when - so a row carries all of them and none of the actions.
 */
export interface ArchivedVisit {
  id: string;
  ref: string | null;
  patientName: string;
  patientPhone: string | null;
  doctorName: string | null;
  branchName: string | null;
  date: string;
  time: string;
  bookedOn: string | null;
  outcome: "no_show" | "passed" | "no_answer";
  called: boolean;
  calledAt: string | null;
  calledBy: string | null;
  closedAt: string | null;
  closedBy: string | null;
  closedReason: string | null;
}

interface ApiArchived {
  id: string;
  booking_reference: string | null;
  patient: { name: string | null; phone: string | null };
  doctor: { name: string | null };
  branch: { name: string | null };
  starts_at: string;
  booked_at: string | null;
  outcome: "no_show" | "passed" | "no_answer";
  called: boolean;
  called_at: string | null;
  called_by: string | null;
  closed_at: string | null;
  closed_by: string | null;
  closed_reason: string | null;
}

/**
 * The archive, read a month at a time.
 *
 * A month is the API's own bound on a list, and it is also the honest shape of the
 * question: «what happened last month» is read once, at the desk or by the manager, not
 * scrolled through for a year.
 */
export function useArchive(providerId: string | null, from: string, to: string): {
  visits: ArchivedVisit[];
  state: LoadState;
  error: string | null;
  more: boolean;
  loadMore: () => void;
} {
  const [visits, setVisits] = useState<ArchivedVisit[]>([]);
  const [state, setState] = useState<LoadState>("idle");
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);

  useEffect(() => {
    setPage(1);
  }, [from, to]);

  useEffect(() => {
    if (providerId === null || providerId === "") {
      setVisits([]);
      setState("no-provider");

      return;
    }

    let live = true;
    setState("loading");

    void (async () => {
      try {
        const body = await get<{ data?: ApiArchived[]; meta?: { last_page?: number } }>(
          `providers/${providerId}/appointments/archive?from=${from}&to=${to}&per_page=50&page=${page}`,
        );

        if (!live) return;

        const rows = (body.data ?? []).map(
          (row): ArchivedVisit => ({
            id: row.id,
            ref: row.booking_reference,
            patientName: row.patient?.name ?? "",
            patientPhone: row.patient?.phone ?? null,
            doctorName: row.doctor?.name ?? null,
            branchName: row.branch?.name ?? null,
            date: visitDay(row.starts_at),
            // The archive answers with the same UTC column as every other list, so the
            // hour is converted the same way: slicing the string showed 8:30 م for a
            // 10:30 م visit, and a record that is two hours off is a record somebody
            // argues with at the door.
            time: clockIn(row.starts_at, FALLBACK_TIMEZONE),
            bookedOn: row.booked_at === null ? null : visitDay(row.booked_at),
            outcome: row.outcome,
            called: row.called,
            calledAt: row.called_at,
            calledBy: row.called_by,
            closedAt: row.closed_at,
            closedBy: row.closed_by,
            closedReason: row.closed_reason,
          }),
        );

        setVisits((held) => (page === 1 ? rows : [...held, ...rows]));
        setLastPage(body.meta?.last_page ?? 1);
        setState("ready");
        setError(null);
      } catch (failure) {
        if (!live) return;

        setError(failure instanceof Error ? failure.message : null);
        setState("error");
      }
    })();

    return () => {
      live = false;
    };
  }, [providerId, from, to, page]);

  return {
    visits,
    state,
    error,
    more: page < lastPage,
    loadMore: () => setPage((held) => held + 1),
  };
}

/**
 * One row of `GET /me/doctor/appointments`: the doctor's own day.
 *
 * The API decides what this doctor may do to each visit and sends it as `can`, so the
 * screen offers only what the server would accept. The rows are the doctor's own: the
 * endpoint filters on their profile, which is the whole reason it exists.
 */
export interface DoctorRow {
  id: string;
  ref: string;
  date: string;
  time: string;
  durationMinutes: number;
  status: AppointmentStatus;
  patientName: string;
  serviceName: string;
  paymentState: string | null;
  canStart: boolean;
  canComplete: boolean;
}

interface DoctorApiRow {
  id: string;
  booking_reference?: string;
  starts_at: string;
  ends_at: string;
  status: string;
  patient_name?: string | null;
  service_name?: string | null;
  kind?: string | null;
  payment_state?: string | null;
  can?: Record<string, boolean>;
}

const mapDoctorRow = (row: DoctorApiRow): DoctorRow => {
  const start = new Date(row.starts_at.replace(" ", "T") + "Z");
  const end = new Date(row.ends_at.replace(" ", "T") + "Z");
  const minutes = Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())
    ? 0
    : Math.max(0, Math.round((end.getTime() - start.getTime()) / 60000));

  return {
    id: row.id,
    ref: row.booking_reference ?? "",
    date: visitDay(row.starts_at, FALLBACK_TIMEZONE),
    time: clockIn(row.starts_at, FALLBACK_TIMEZONE),
    durationMinutes: minutes,
    status: statusOf(row.status),
    patientName: row.patient_name ?? "",
    serviceName: row.service_name ?? "",
    paymentState: row.payment_state ?? null,
    canStart: row.can?.start === true,
    canComplete: row.can?.complete === true,
  };
};

/** The doctor's own day, read from the doctor's own endpoint. */
export function useDoctorDay(day: string, poll = false): {
  rows: DoctorRow[];
  state: LoadState;
  error: string | null;
  reload: () => void;
} {
  const [rows, setRows] = useState<DoctorRow[]>([]);
  const [state, setState] = useState<LoadState>("idle");
  const [error, setError] = useState<string | null>(null);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    let live = true;

    const read = async (): Promise<void> => {
      setState((current) => (current === "ready" ? current : "loading"));

      try {
        const body = await get<{ data?: DoctorApiRow[] }>(
          `me/doctor/appointments?from=${day}&to=${day}`,
          true,
        );

        if (!live) return;

        setRows((body.data ?? []).map(mapDoctorRow));
        setState("ready");
        setError(null);
      } catch (failure) {
        if (!live) return;

        setState("error");
        setError(failure instanceof Error ? failure.message : "تعذر تحميل مواعيد اليوم");
      }
    };

    void read();

    return () => {
      live = false;
    };
  }, [day, tick]);

  useEffect(() => {
    if (!poll) return;

    const timer = window.setInterval(() => {
      if (document.visibilityState === "visible") setTick((one) => one + 1);
    }, 60000);

    return () => window.clearInterval(timer);
  }, [poll]);

  const reload = useCallback(() => setTick((one) => one + 1), []);

  return { rows, state, error, reload };
}
