"use client";

import { useEffect, useState } from "react";
import { centreMark } from "@/lib/format";
import { brandVariables } from "@/lib/palette";
import type { Visit } from "@/lib/visits";
import type { LoadState } from "@/lib/visits";

/**
 * The waiting room's own screen: what is on the wall, not a page in the console.
 *
 * A person sitting in a reception looks up at this. It answers three questions and no
 * others - who is in with the doctor now, who goes next, and who is still waiting - and it
 * answers them with the booking reference, because that is the only name the room is
 * allowed to read. A patient's name on a screen by the door tells everyone in the room who
 * is being treated and for what, so the reference is the whole of what it shows.
 *
 * No console chrome: no sidebar, no header, no buttons. It is meant to sit open on a
 * monitor all day, so it refreshes itself and says, in one quiet line at the bottom, when
 * it last managed to read and whether that read is current.
 */
export function QueueView({
  rows,
  state,
  staleSince,
  branding,
  now,
}: {
  rows: Visit[];
  state: LoadState;
  staleSince: string | null;
  /** The centre's own face: the same branding every other screen draws, not a copy. */
  branding: { name: string | null; colour: string | null; logoUrl: string | null };
  now: Date | null;
}) {
  // One colour in, the ramp out - the same function the console's shell uses, so the
  // wall shows the centre's colour rather than the deployment's.
  const palette = brandVariables(branding.colour, null);
  const brand = palette["--brand"];
  const onBrand = palette["--brand-on"];
  const mark = centreMark(branding.name);
  const serving = pickServing(rows);
  const waiting = pickWaiting(rows);
  const next = pickNext(rows);
  const finished = rows.filter((row) => row.status === "completed").length;

  return (
    // One screen and no page scrollbar: a monitor by a door is read from across a room,
    // and a scrollbar on it means the bottom row is a person nobody can see. So the page
    // is exactly the viewport, the type scales with its height, and the only thing that
    // ever scrolls is the waiting list itself.
    <main className="flex min-h-0 flex-1 flex-col gap-[clamp(10px,2.2vh,32px)] overflow-hidden p-[clamp(14px,3vh,48px)]">
      <header
        className="flex flex-wrap items-center justify-between gap-4 border-b-[3px] pb-[clamp(8px,1.6vh,24px)]"
        style={{ borderColor: brand }}
      >
        <div className="flex min-w-0 items-center gap-[clamp(10px,1.8vh,22px)]">
          {/* The centre's own mark, or the two letters it wears until it has one: a centre
              that has not uploaded a logo still has a face on this screen. */}
          {branding.logoUrl === null ? (
            <span
              aria-hidden="true"
              className="grid shrink-0 place-items-center rounded-[4px] font-bold"
              style={{
                background: brand,
                color: onBrand,
                width: "clamp(44px, 9vh, 92px)",
                height: "clamp(44px, 9vh, 92px)",
                fontSize: "clamp(16px, 3.4vh, 34px)",
              }}
            >
              {mark === "" ? "م" : mark}
            </span>
          ) : (
            <img
              src={branding.logoUrl}
              alt={branding.name ?? ""}
              className="shrink-0 object-contain"
              style={{ height: "clamp(44px, 9vh, 92px)", width: "auto", maxWidth: "clamp(120px, 22vh, 260px)" }}
            />
          )}
          <div className="min-w-0">
            <p className="truncate text-[clamp(17px,3vh,32px)] font-bold leading-tight text-[var(--ink)]">
              {branding.name ?? "المركز"}
            </p>
            <h1 className="mt-[2px] text-[clamp(12px,1.7vh,16px)] font-semibold tracking-wide text-[var(--muted)]">
              قائمة الانتظار
            </h1>
          </div>
        </div>
        <p className="text-[clamp(20px,4vh,38px)] font-bold tabular-nums text-[var(--ink-soft)]" dir="ltr">
          {clock(now)}
        </p>
      </header>

      <div className="grid min-h-0 flex-1 items-stretch gap-[clamp(12px,2.4vh,32px)] lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
        <div className="flex min-h-0 flex-col gap-[clamp(10px,2vh,32px)]">
          <section aria-labelledby="serving" className="flex min-h-0 flex-1 flex-col">
            <h2 id="serving">
              <span
                className="inline-block rounded-[4px] px-2 py-[3px] text-[clamp(12px,1.6vh,15px)] font-semibold tracking-wide"
                style={{ background: brand, color: onBrand }}
              >
                الآن في العيادة
              </span>
            </h2>
            <Panel quiet={serving === null}>
              {serving === null ? (
                <p className="text-[clamp(17px,3vh,26px)] font-semibold text-[var(--muted)]">لا أحد داخل العيادة الآن</p>
              ) : (
                <>
                  <p className="text-[clamp(30px,7vh,64px)] font-bold leading-none tabular-nums" style={{ color: brand }} dir="ltr">
                    {serving.ref}
                  </p>
                  <p className="mt-2 text-[clamp(16px,2.6vh,24px)] font-semibold text-[var(--ink-soft)]">{doctor(serving)}</p>
                  <p className="mt-1 text-[clamp(12px,1.7vh,16px)] text-[var(--muted)]">
                    {serving.serviceName === "" ? "" : `${serving.serviceName} — `}دخل {time(serving.startedAt ?? serving.checkedInAt)}
                  </p>
                </>
              )}
            </Panel>
          </section>

          <section aria-labelledby="next" className="flex min-h-0 flex-1 flex-col">
            <h2 id="next" className="text-[clamp(12px,1.6vh,15px)] font-semibold tracking-wide text-[var(--muted)]">التالي</h2>
            <Panel quiet={next === null}>
              {next === null ? (
                <p className="text-[clamp(16px,2.8vh,24px)] font-semibold text-[var(--muted)]">لا موعد تالٍ اليوم</p>
              ) : (
                <>
                  <p className="text-[clamp(24px,5vh,40px)] font-bold leading-none tabular-nums text-[var(--ink)]" dir="ltr">
                    {next.ref}
                  </p>
                  <p className="mt-2 text-[clamp(14px,2.2vh,20px)] font-semibold text-[var(--ink-soft)]">{doctor(next)}</p>
                  <p className="mt-1 text-[clamp(12px,1.6vh,15px)] text-[var(--muted)]">
                    {next.serviceName === "" ? roomDigits(next.time) : `${next.serviceName} — ${roomDigits(next.time)}`}
                  </p>
                </>
              )}
            </Panel>
          </section>
        </div>

        <section aria-labelledby="waiting" className="flex min-h-0 flex-1 flex-col">
          <div className="flex items-baseline justify-between">
            <h2 id="waiting" className="text-[clamp(12px,1.6vh,15px)] font-semibold tracking-wide text-[var(--muted)]">في الانتظار</h2>
            <span className="text-[clamp(12px,1.6vh,15px)] tabular-nums text-[var(--muted)]">{waiting.length === 0 ? "" : roomDigits(`${waiting.length}`)}</span>
          </div>

          {waiting.length === 0 ? (
            <div className="mt-3 flex min-h-0 flex-1 items-center justify-center rounded-[4px] border border-dashed border-[var(--line)] px-6 py-6">
              <p className="text-[clamp(16px,2.8vh,24px)] font-semibold text-[var(--muted)]">لا يوجد أحد في الانتظار</p>
            </div>
          ) : (
            <ol className="mt-3 flex min-h-0 flex-1 flex-col divide-y divide-[var(--line)] overflow-y-auto border-y border-[var(--line)]">
              {waiting.map((row) => (
                <li key={row.id} className="flex shrink-0 items-baseline justify-between gap-4 py-[clamp(6px,1.3vh,16px)]">
                  <span className="text-[clamp(20px,3.4vh,34px)] font-bold tabular-nums text-[var(--ink)]" dir="ltr">
                    {row.ref}
                  </span>
                  <span className="min-w-0 flex-1 truncate text-[clamp(13px,2vh,19px)] font-semibold text-[var(--ink-soft)]">{doctor(row)}</span>
                  <span className="text-[clamp(12px,1.7vh,16px)] tabular-nums text-[var(--muted)]">{roomDigits(row.time)}</span>
                </li>
              ))}
            </ol>
          )}
        </section>
      </div>

      <footer className="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-[var(--line)] pt-[clamp(6px,1.2vh,16px)] text-[clamp(11px,1.5vh,14px)] text-[var(--muted)]">
        <p>{statusLine(state, staleSince, now)}</p>
        <p className="tabular-nums">
          {rows.length === 0 ? "لا مواعيد اليوم" : `مواعيد اليوم ${roomDigits(`${rows.length}`)} — انتهى ${roomDigits(`${finished}`)}`}
        </p>
      </footer>
    </main>
  );
}

/** A panel that keeps its shape when it has nothing to say. */
function Panel({ quiet, children }: { quiet: boolean; children: React.ReactNode }) {
  return (
    <div
      className={
        quiet
          ? "mt-3 flex min-h-0 flex-1 flex-col justify-center overflow-hidden rounded-[4px] border border-dashed border-[var(--line)] px-6 py-4"
          : "mt-3 flex min-h-0 flex-1 flex-col justify-center overflow-hidden rounded-[4px] border border-[var(--line)] bg-[var(--surface)] px-6 py-4"
      }
    >
      {children}
    </div>
  );
}

/**
 * What the screen says about itself, in one line.
 *
 * A screen left on a wall all day has to be honest about the last time it managed to read:
 * "still loading" for an hour looks the same as "working" until somebody reads the line.
 */
function statusLine(state: LoadState, staleSince: string | null, now: Date | null): string {
  if (state === "ready") return `آخر تحديث ${clock(now)} — يتحدث تلقائيًا كل دقيقة`;
  if (state === "no-provider") return "لا يوجد مركز بعد — أنشئ المركز أولًا";

  // A failed first read is not "still loading": a screen that says it is updating when it
  // has nothing and cannot reach the server is the one lie a wall can tell for hours.
  if (state === "error" && staleSince === null) return "تعذر الوصول إلى الخادم — لا بيانات بعد";
  if (state === "stale" && staleSince !== null) return `تعذر التحديث — آخر قراءة ${staleSince}`;

  return "جارٍ التحديث…";
}

/** The doctor, as every patient-facing sentence says it: «د. فلان». */
function doctor(row: Visit): string {
  const name = row.doctorName.trim();
  if (name === "") return "طبيب";
  return name.startsWith("د.") || name.startsWith("د ") ? name : `د. ${name}`;
}

function pickServing(rows: Visit[]): Visit | null {
  const inside = rows.filter((row) => row.status === "in_progress");
  if (inside.length === 0) return null;
  return [...inside].sort((a, b) => (a.startedAt ?? "").localeCompare(b.startedAt ?? ""))[0];
}

/** Everyone who arrived and has not been taken in yet, in the order they arrived. */
function pickWaiting(rows: Visit[]): Visit[] {
  return rows
    .filter((row) => row.status === "checked_in")
    .sort((a, b) => (a.checkedInAt ?? a.time).localeCompare(b.checkedInAt ?? b.time));
}

/** The next visit today that has not started: an arrival waiting, or a booked time still to come. */
function pickNext(rows: Visit[]): Visit | null {
  const ahead = rows.filter((row) => row.status === "confirmed" || row.status === "pending_approval");
  if (ahead.length === 0) return null;
  return [...ahead].sort((a, b) => a.time.localeCompare(b.time))[0];
}

/**
 * Digits the room reads: Arabic-Indic, on this screen only.
 *
 * The console's lists keep the Latin digits its staff read all day; this screen is read
 * from across a waiting room by a patient, so a time here is «١٢:٣٠ م». The booking
 * reference stays as it is printed on the card the patient is holding.
 */
function roomDigits(value: string): string {
  return value.replace(/[0-9]/g, (digit) => "٠١٢٣٤٥٦٧٨٩"[Number(digit)]);
}

function clock(now: Date | null): string {
  if (now === null) return "";

  return now.toLocaleTimeString("ar-EG", { hour: "2-digit", minute: "2-digit", hour12: true });
}

function time(value: string | null): string {
  if (value === null || value === "") return "—";
  const at = new Date(value);
  if (Number.isNaN(at.getTime())) return "—";
  return at.toLocaleTimeString("ar-EG", { hour: "2-digit", minute: "2-digit", hour12: true });
}

/** The clock in the header ticks on its own, so a screen left open all day is never showing yesterday. */
export function useClock(): Date | null {
  // Null until the screen is in the browser: a clock read while the page is being built
  // is the build's own time, and a server-rendered time that disagrees with the browser's
  // is a hydration error rather than a clock.
  const [now, setNow] = useState<Date | null>(null);

  useEffect(() => {
    setNow(new Date());
    const timer = window.setInterval(() => setNow(new Date()), 15_000);

    return () => window.clearInterval(timer);
  }, []);

  return now;
}
