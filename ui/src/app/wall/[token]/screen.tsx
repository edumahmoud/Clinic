"use client";

import { useEffect, useState } from "react";
import { QueueView, useClock } from "@/app/queue/view";
import type { LoadState, Visit } from "@/lib/visits";

/**
 * The wall, drawn from its link.
 *
 * It reads one address - this screen's own branch's day - every half minute, and it keeps
 * drawing the last day it read when the API cannot be reached, saying so in the footer
 * rather than going blank. The payload carries references, doctors, states and times, and
 * nothing about a person; the component that draws it is the same one the console's own
 * wall screen uses, so the two can never disagree about what a waiting room looks like.
 */
interface DisplayRow {
  reference: string;
  doctor: string | null;
  state: string;
  starts_at: string;
  checked_in_at: string | null;
  started_at: string | null;
}

interface DisplayDay {
  provider: { name: string; colour: string | null; logo_url: string | null };
  branch: { name: string; timezone: string };
  date: string;
  rows: DisplayRow[];
  read_at: string;
}

/** The API's state names in the words this screen's own rows use. */
const STATE: Record<string, Visit["status"]> = {
  pending_approval: "pending_approval",
  confirmed: "confirmed",
  checked_in: "checked_in",
  in_progress: "in_progress",
  completed: "completed",
};

/**
 * An instant from the API, read as what it is.
 *
 * The API sends UTC. A string without a zone - "2026-12-30 19:59:36" - is read by the
 * browser as its own local time, which put every time on this screen two hours behind
 * the room. A bare value is UTC; one that carries its zone is taken as given.
 */
const instantOf = (iso: string): Date => {
  const bare = /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(\.\d+)?$/.test(iso);

  return new Date(bare ? `${iso.replace(" ", "T")}Z` : iso);
};

const clockOf = (iso: string, timezone: string): string => {
  const at = instantOf(iso);

  if (Number.isNaN(at.getTime())) return "—";

  return at.toLocaleTimeString("ar-EG", { hour: "2-digit", minute: "2-digit", hour12: true, timeZone: timezone });
};

/** One row of the day, in the shape the queue component already knows how to draw. */
const asVisit = (row: DisplayRow, timezone: string, index: number): Visit =>
  ({
    id: `${row.reference}-${index}`,
    ref: row.reference,
    patientId: "",
    patientName: "",
    patientPhotoUrl: null,
    patientPhone: "",
    doctorId: "",
    doctorName: row.doctor ?? "",
    serviceId: "",
    // The link does not carry the service: what a person is being treated for is not the
    // room's business, and this screen is in the room.
    serviceName: "",
    branchId: "",
    branchName: "",
    timezone,
    date: "",
    time: clockOf(row.starts_at, timezone),
    duration: 0,
    status: STATE[row.state] ?? "confirmed",
    confirmation: "confirmed",
    claimedByMe: false,
    hasOwner: false,
    ownerName: "",
    claimedAt: null,
    needsOutcome: false,
    checkedInAt: row.checked_in_at,
    startedAt: row.started_at,
    can: {},
    amountMinor: 0,
    dueMinor: 0,
  }) as Visit;

export function WallScreen({ token }: { token: string }) {
  const now = useClock();
  const [day, setDay] = useState<DisplayDay | null>(null);
  const [state, setState] = useState<LoadState>("loading");
  const [staleSince, setStaleSince] = useState<string | null>(null);

  useEffect(() => {
    let live = true;
    let timer: number | null = null;

    const read = async (): Promise<void> => {
      const answer = await fetch(`/api/wall/${encodeURIComponent(token)}`, { cache: "no-store" }).catch(() => null);

      if (!live) return;

      if (answer === null || !answer.ok) {
        // A link that is not a link says so once and stops asking: a monitor polling a
        // revoked address all night is a monitor nobody is watching.
        setState((current) => (current === "ready" ? "stale" : "error"));

        return;
      }

      const body = (await answer.json()) as DisplayDay;

      if (!live) return;

      setDay(body);
      setState("ready");
      setStaleSince(null);
    };

    void read();
    timer = window.setInterval(() => void read(), 30_000);

    return () => {
      live = false;
      if (timer !== null) window.clearInterval(timer);
    };
  }, [token]);

  // A read that fails after a good one keeps the rows on the wall and says when they were
  // last read; the footer is the only place that changes.
  useEffect(() => {
    if (state !== "stale" || staleSince !== null) return;

    setStaleSince(new Date().toLocaleTimeString("ar-EG", { hour: "2-digit", minute: "2-digit", hour12: true }));
  }, [state, staleSince]);

  const rows = day === null ? [] : day.rows.map((row, index) => asVisit(row, day.branch.timezone, index));

  return (
    <div className="flex h-[100svh] flex-col overflow-hidden bg-[var(--surface)]">
      <QueueView
        rows={rows}
        state={state}
        staleSince={staleSince}
        branding={{
          name: day === null ? null : day.provider.name,
          colour: day === null ? null : day.provider.colour,
          logoUrl: day === null ? null : day.provider.logo_url,
        }}
        now={now}
      />
    </div>
  );
}
