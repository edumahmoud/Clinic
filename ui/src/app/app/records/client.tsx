"use client";

import { VISIT_COUNT, counted, visitState } from "@/lib/format";
import { useEffect, useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { useSession } from "@/components/session";
import { dayLabel } from "@/lib/format";
import { todayInBranch } from "@/lib/days";
import { time12 } from "@/lib/format";
import { VisitRecord } from "@/components/visit-record";
import { useDayVisits, useTodayVisits, useVisitById, type Visit } from "@/lib/visits";
import { recordTarget, recordsScope } from "@/lib/records-scope";

/**
 * Today's clinical notes, one visit at a time.
 *
 * The API answers a record per appointment, not a list of records, so the left column is
 * the day's visits and the right column is the note of the visit that was opened - the
 * same sheet the doctor opens from the waiting list, so there is one implementation of
 * the note and not two.
 */
export default function RecordsPage() {
  const { providerId, branchId, profile } = useSession();
  const { visits, state, staleSince, reload } = useTodayVisits(providerId, branchId);
  const [selected, setSelected] = useState<string | null>(null);
  // The day the requested visit belongs to, when the screen was sent to one that is not
  // today's: a visit checked in early, or one being written up after the fact, is still
  // the doctor's own visit and the record is where it is read.
  const [day, setDay] = useState<string | null>(null);
  const other = useDayVisits(providerId, day ?? todayInBranch(), branchId, day !== null);

  // A screen that was sent to a visit opens that visit: the doctor pressed start on it,
  // so the note, the files and the prescription are about that visit and not about
  // whichever row the list would have chosen. Read from the address rather than a hook,
  // so the page stays prerenderable, and cleared once it has been honoured so a reload
  // does not keep dragging the screen back.
  useEffect(() => {
    if (typeof window === "undefined") return;

    const params = new URLSearchParams(window.location.search);
    const wanted = params.get("visit");
    if (wanted === null || wanted === "") return;

    const wantedDay = params.get("date");
    if (wantedDay !== null && wantedDay !== "" && wantedDay !== todayInBranch()) setDay(wantedDay);

    setSelected(wanted);
    window.history.replaceState(null, "", "/app/records");
  }, []);

  // A doctor's screen is their own visits, and nothing else: the note is the visit's own
  // doctor's to write, the server refuses anyone else, and a list that opens on somebody
  // else's visit shows a read-only screen to the one person who could have written it.
  const doctorProfileId = profile?.doctorProfileId ?? null;
  // The rule lives in `lib/records-scope.js` so a test can hold it to account.
  // Today's visits plus, when the screen was sent to another day, that day's: the pool
  // the requested visit is looked for in.
  const pool = day === null ? visits : [...visits, ...other.visits];
  // A cancelled visit is not a medical record: it carries no note, no prescription and
  // no file, and it is read where it happened - in the appointments screens, which keep
  // their own words for it (owner, 2026-12-30). The record lists what was written.
  // A medical record is a record of what happened. A booking that has not begun is a
  // plan, and plans belong to the appointments screens; a visit whose time has come -
  // arrived, in the room, written up, or missed - has happened and is read here. A
  // cancelled one carries nothing to read, so it stays out too (owner, 2026-12-30).
  // A time that has passed is not a visit that happened: a booking nobody arrived for,
  // and nobody wrote up, is the same non-event as a missed one. The record lists the
  // visit that began - arrived, in the room, or closed as done (owner, 2026-12-30).
  const BEGAN = ["checked_in", "in_progress", "completed"];
  const started = (row: Visit): boolean => {
    if (!BEGAN.includes(row.status)) return false;
    const at = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(row.startsAt) ? row.startsAt : `${row.startsAt.replace(" ", "T")}Z`).getTime();

    return Number.isNaN(at) || at <= Date.now();
  };
  // A missed visit has nothing behind it either, and the appointments screens are where
  // that fact is useful (owner, 2026-12-30).
  const listed = (recordsScope(pool, doctorProfileId) as Visit[]).filter(
    (row) => !row.status.startsWith("cancelled") && row.status !== "no_show" && started(row),
  );

  // The day's list leaves history out on purpose: a cancelled or missed visit is not
  // work, so it is not in the pool the door's visit is looked for in. Read by id, the
  // visit that was asked for is shown as itself - a cancelled visit opened from its own
  // door reads «ألغى المركز», not whichever completed row the list happened to hold.
  const missing = selected !== null && !listed.some((row) => row.id === selected);
  const direct = useVisitById(providerId, missing ? selected : null);
  const mine =
    direct.visit === null || listed.some((row) => row.id === direct.visit?.id)
      ? listed
      : [...listed, direct.visit];

  // The visit the screen was sent to, if it is one this member may see; otherwise the
  // most recent one, open, so the screen is never blank on arrival.
  const newest = [...mine].sort((a, b) => b.startsAt.localeCompare(a.startsAt))[0]?.id ?? null;
  const current = recordTarget(mine, selected) ?? newest;

  return (
    <div className="page-enter">
      {/* A day's notes: the visits on one side, the note on the other, both on the same
          plane with rules between rows. Nothing here is a card. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">السجلات الطبية</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">
            {state === "loading" ? "جارٍ التحميل" : counted(mine.length, VISIT_COUNT)}
          </span>
        </div>
      </header>

      <DataNotice state={state} staleSince={staleSince} onRetry={reload} what="زيارات اليوم" />

      {/* One column of rows, each opening in place: the visit that is open is the one the
          doctor is reading, and the rest stay closed so a day of ten visits is a list and
          not ten documents. The first row is open on arrival so the screen is not blank
          (owner, 2026-12-30). */}
      <div className="[&>*]:min-w-0">
        <section>
          {mine.length === 0 ? (
            <p className="border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">لا زيارات في هذا اليوم.</p>
          ) : (
            <ul>
              {mine.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    onClick={() => setSelected(row.id)}
                    aria-expanded={row.id === current}
                    aria-current={row.id === current ? "true" : undefined}
                    className={`flex min-h-11 w-full flex-col justify-center gap-0.5 border-b border-[var(--line-soft)] px-2 py-1.5 text-start ${
                      row.id === current ? "border-s-2 border-s-[var(--ink)] bg-[var(--wash)]" : "border-s-2 border-s-transparent hover:bg-[var(--wash)]"
                    }`}
                  >
                    <span className="flex items-baseline gap-2">
                      <span className="w-[52px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[var(--muted)]">
                        {time12(row.time)}
                      </span>
                      {/* The pool is today's visits plus the day the screen was sent to,
                          so two visits at the same clock time are two different days.
                          The day is printed on the row that is not today's, and only
                          there: today's rows stay as quiet as they were. */}
                      {row.date === todayInBranch() ? null : (
                        <span className="shrink-0 text-[11px] tabular-nums text-[var(--muted)]">{dayLabel(row.date)}</span>
                      )}
                      <span className="min-w-0 flex-1 truncate text-[14px] text-[var(--ink)]">{row.patientName}</span>
                    </span>
                    <span className="flex items-baseline gap-2 ps-[60px]">
                      <span className="min-w-0 flex-1 truncate text-[12px] text-[var(--muted)]">{row.doctorName}</span>
                      <span className="shrink-0 text-[12px] text-[var(--muted)]">{visitState(row.status).label}</span>
                    </span>
                  </button>
                  {row.id === current ? (
                    <div className="border-b border-[var(--line-soft)] pb-3">
                      <VisitRecord
                        visit={row}
                        providerId={providerId}
                        doctorProfileId={doctorProfileId}
                        onEnded={reload}
                      />
                    </div>
                  ) : null}
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </div>
  );
}
