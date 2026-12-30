"use client";

import { useLayoutEffect, useMemo, useRef, useState } from "react";
import { time12 } from "@/lib/format";
import type { Visit } from "@/lib/visits";

/**
 * The day as a clinic day: doctors across the top, hours down the side.
 *
 * A visit is drawn where it actually sits and as tall as it actually lasts, so a
 * 30-minute visit is half the height of an hour and a gap in a doctor's day is visible as
 * a gap. Colour identifies the doctor, because the same colour has to mean the same person
 * in every row; the status is a separate mark, never colour alone.
 *
 * The grid is built right-to-left from the start: the time axis is the first column, so in
 * an RTL page it sits on the right and the doctors run right to left. Nothing is mirrored
 * afterwards.
 *
 * The grid fills what is left of the window instead of a guessed height. The old box was
 * a fixed `100vh - 260px`, which is only right when the filters above it happen to be that
 * tall: on a wide screen the day started too low and its last hours sat under the fold. It
 * now measures its own distance from the top of the page and takes the rest.
 */

/**
 * A visit block is neutral. Who the doctor is comes from the column, and coral is reserved
 * for the one live state, so a coloured block could never be mistaken for "in the clinic".
 */

const ROW_HEIGHT = 48;

/** The day never draws less than this, so an empty morning still looks like a morning. */
/**
 * A doctor's colour, and the letters that say the same thing.
 *
 * A day with two doctors on it cannot be read if every block is the same block: the axis
 * is the doctor, because that is what the desk scans for - whose patient is this. Colour
 * alone would fail anyone who cannot tell two of these tints apart, so every block also
 * carries the doctor's initials, and the tint is always paired with that mark.
 */
const DOCTOR_TONES = [
  { bg: "#eaeef4", edge: "#41617e", ink: "#1d2a38" },
  { bg: "#f5efe2", edge: "#8a6a3c", ink: "#3a2f1f" },
  { bg: "#e9f0e8", edge: "#4a7357", ink: "#1e3326" },
  { bg: "#f5ecef", edge: "#87496a", ink: "#3a1f2a" },
  { bg: "#efedf5", edge: "#5b5687", ink: "#262338" },
  { bg: "#f7eee7", edge: "#96543a", ink: "#3a2419" },
];

/** The same doctor keeps the same tone on every screen, whatever order the day arrives in. */
export function doctorTone(doctorId: string): { bg: string; edge: string; ink: string } {
  let sum = 0;

  for (let at = 0; at < doctorId.length; at += 1) sum = (sum + doctorId.charCodeAt(at)) % 997;

  return DOCTOR_TONES[sum % DOCTOR_TONES.length];
}

/** The doctor's initials, the mark that carries the same information as the colour. */
export function doctorInitials(name: string): string {
  const words = name.replace(/^د\.?\s*/, "").split(/\s+/).filter((one) => one !== "");

  if (words.length === 0) return "";

  return words.slice(0, 2).map((one) => one[0]).join("");
}

const MIN_SPAN = 8 * 60;
const EARLIEST = 6 * 60;
const LATEST = 23 * 60;

/** The width of the hour column, and the line the current-time mark starts from. */
const AXIS = 64;

/** The visit's own clock, which the API already answered in the branch's timezone. */
const minutesOf = (time: string): number => {
  const [hour, minute] = time.split(":").map(Number);

  return hour * 60 + minute;
};

const label = (hour: number): string => time12(`${String(hour).padStart(2, "0")}:00`);

export function DayGrid({
  doctors,
  visits,
  days,
  timezone,
  now,
  onEmpty,
  onVisit,
}: {
  doctors: { id: string; name: string }[];
  visits: Visit[];
  /** Week mode: the seven days the columns stand for. Absent means the day view. */
  days?: { key: string; label: string }[];
  timezone: string;
  now: number;
  onEmpty?: (doctorId: string, minutes: number) => void;
  onVisit: (visit: Visit) => void;
}) {
  const week = days !== undefined && days.length > 0;
  // The axis is the day, not the bookings. It comes from the branch's opening hours when
  // they are known and, until they are, from the earliest and latest time in the week plus
  // an hour either side - so an empty afternoon is drawn as an empty afternoon.
  const { start, end } = useMemo(() => {
    const starts = visits.map((visit) => minutesOf(visit.time));
    const ends = visits.map((visit) => minutesOf(visit.time) + (visit.duration || 30));

    if (starts.length === 0) return { start: 8 * 60, end: 8 * 60 + MIN_SPAN };

    const first = Math.max(EARLIEST, Math.min(...starts) - 60);
    const last = Math.min(LATEST, Math.max(...ends) + 60);
    const open = Math.floor(first / 60) * 60;
    const shut = Math.max(Math.ceil(last / 60) * 60, open + MIN_SPAN);

    return { start: open, end: shut };
  }, [visits]);

  const rows = useMemo(
    () => Array.from({ length: (end - start) / 30 }, (_, index) => start + index * 30),
    [start, end],
  );

  const columns = useMemo(() => {
    if (week) return (days ?? []).map((day) => ({ id: day.key, name: day.label }));

    const seen = new Map<string, { id: string; name: string }>();

    for (const doctor of doctors) seen.set(doctor.id, doctor);
    for (const visit of visits) {
      if (visit.doctorId !== "" && !seen.has(visit.doctorId)) {
        seen.set(visit.doctorId, { id: visit.doctorId, name: visit.doctorName });
      }
    }

    return Array.from(seen.values());
  }, [doctors, visits, days, week]);

  /** Which column a visit belongs to: its day in week mode, its doctor in the day view. */
  const columnOf = (visit: Visit): string => (week ? visit.date : visit.doctorId);

  const live = visits.filter((visit) => visit.status !== "cancelled" && visit.status !== "no_show");
  // The block's colour and its edge, from the visit's own doctor.
  const toneOf = (visit: Visit): { backgroundColor: string; borderInlineStartColor: string; ink: string; edge: string } => {
    const tone = doctorTone(visit.doctorId);

    return { backgroundColor: tone.bg, borderInlineStartColor: tone.edge, ink: tone.ink, edge: tone.edge };
  };
  const dropped = visits.filter((visit) => visit.status === "cancelled" || visit.status === "no_show");

  const height = rows.length * ROW_HEIGHT;
  const offset = (minutes: number): number => ((minutes - start) / 30) * ROW_HEIGHT;

  // What is left of the window after everything above the grid. Measured, not guessed:
  // the filters above it fold open and shut, and the number changes with the screen.
  const box = useRef<HTMLDivElement | null>(null);
  const [room, setRoom] = useState<number | undefined>(undefined);

  useLayoutEffect(() => {
    const measure = (): void => {
      const element = box.current;

      if (element === null) return;

      const top = element.getBoundingClientRect().top + window.scrollY;
      const left = Math.round(window.innerHeight - top - 16);

      setRoom((current) => (current === Math.max(280, left) ? current : Math.max(280, left)));
    };

    measure();
    window.addEventListener("resize", measure);

    return () => window.removeEventListener("resize", measure);
  });

  return (
    <div
      ref={box}
      className="overflow-auto rounded-[10px] border border-[var(--line)] bg-[var(--surface)]"
      style={room === undefined ? { maxHeight: "calc(100dvh - 200px)" } : { maxHeight: room }}
    >
      {/* One scroll box for both axes: on a phone the columns move sideways under a
          pinned time axis, and the header moves with them. The dropped visits sit inside
          the same box, so they scroll with the day instead of pushing the page down. */}
      <div>
        <div className="w-full">
          <div className="sticky top-0 z-20 flex items-stretch border-b border-[var(--line)] bg-[var(--surface)] shadow-[0_1px_0_var(--line)]">
            <div className="sticky start-0 z-10 flex w-[64px] shrink-0 items-end justify-center border-e border-[var(--line)] bg-[var(--surface)] pb-1.5">
              <span className="text-[11px] text-[var(--muted-light)]">الوقت</span>
            </div>
            {columns.map((column) => (
              <div key={column.id} className="min-w-[112px] flex-1 basis-0 border-e border-[var(--line)] px-2.5 py-2">
                {/* A name that does not fit wraps to a second line before it is cut: a
                    clipped word («يل» for جميل) is worse than no word. */}
                <p className="flex items-center gap-1.5 text-[12px] font-semibold leading-4 text-[var(--ink)] [display:-webkit-box] [-webkit-box-orient:vertical] [-webkit-line-clamp:2] overflow-hidden">
                  {column.name}
                </p>
                <p className="mt-0.5 text-[12px] text-[var(--muted)] tabular-nums">
                  {live.filter((visit) => columnOf(visit) === column.id).length} موعد
                </p>
              </div>
            ))}
          </div>

          <div className="relative flex items-stretch">
            <div className="sticky start-0 z-10 w-[64px] shrink-0 border-e border-[var(--line)] bg-[var(--surface)]">
              {rows.map((minutes) => (
                <div key={minutes} className="relative" style={{ height: ROW_HEIGHT }}>
                  {minutes % 60 === 0 ? (
                    /* The label sits on the hour line, not under it: the line is what the
                       eye follows across the day, and a label floating inside the hour
                       reads as if it belonged to the half hour above. */
                    <span
                      className={`absolute end-2 bg-[var(--surface)] px-0.5 text-[11px] leading-4 text-[var(--muted-strong)] tabular-nums ${
                        minutes === start ? "top-0" : "-top-2"
                      }`}
                    >
                      {label(minutes / 60)}
                    </span>
                  ) : null}
                </div>
              ))}
            </div>

            {columns.map((column) => (
              <div
                key={column.id}
                className="relative min-w-[112px] flex-1 basis-0 border-e border-[var(--line)] last:border-e-0"
                style={{ height }}
              >
                {rows.map((minutes) => (
                  <button
                    key={minutes}
                    type="button"
                    onClick={() => onEmpty?.(column.id, minutes)}
                    aria-label={`${column.name} ${label(minutes / 60)}`}
                    className={`group block w-full hover:bg-[var(--wash)] ${
                      minutes % 60 === 0
                        ? "border-b border-[var(--line-soft)]"
                        : "border-b border-dashed border-[var(--wash)]"
                    }`}
                    style={{ height: ROW_HEIGHT }}
                  >
                    {/* An empty half hour is quiet until the pointer is on it: the day's
                        shape is the visits, and a grid of identical boxes buried it. */}
                    <span className="hidden text-[13px] text-[var(--muted-light)] group-hover:inline">+</span>
                  </button>
                ))}

                {week
                  ? dropped
                      .filter((visit) => columnOf(visit) === column.id)
                      .map((visit) => {
                        const started = minutesOf(visit.time);
                        const top = offset(started);
                        const tall = Math.max(ROW_HEIGHT - 8, (visit.duration / 30) * ROW_HEIGHT - 8);

                        if (top < -ROW_HEIGHT || top > height) return null;

                        return (
                          <button
                            key={visit.id}
                            type="button"
                            onClick={() => onVisit(visit)}
                            className="absolute inset-x-2 overflow-hidden rounded-[6px] border-s-[3px] border-s-[#c3cac6] bg-[var(--wash)] px-2 py-1 text-start"
                            style={{ top, height: tall }}
                          >
                            <p className="truncate text-[12px] text-[var(--muted)] line-through">{visit.patientName}</p>
                            {tall < 40 ? null : (
                              <p className="truncate text-[12px] text-[var(--muted-light)]">
                                {visit.status === "no_show" ? "زيارة فائتة" : "ملغي"}
                              </p>
                            )}
                          </button>
                        );
                      })
                  : null}

                {live
                  .filter((visit) => columnOf(visit) === column.id)
                  .map((visit) => {
                    const started = minutesOf(visit.time);
                    const top = offset(started);
                    const tall = Math.max(ROW_HEIGHT - 4, (visit.duration / 30) * ROW_HEIGHT - 4);

                    if (top < -ROW_HEIGHT || top > height) return null;

                    return (
                      <button
                        key={visit.id}
                        type="button"
                        onClick={() => onVisit(visit)}
                        className="absolute inset-x-1 overflow-hidden rounded-[6px] border-s-[3px] px-2 py-1.5 text-start shadow-[0_1px_2px_rgba(15,23,42,0.08)] transition-shadow hover:shadow-[0_2px_8px_rgba(15,23,42,0.14)]"
                        style={{ top, height: tall, ...toneOf(visit) }}
                      >
                        {/* No dot: every block carried one, so it marked nothing. The
                            status is written on the block itself, in words. */}
                        <p className="flex items-baseline gap-1.5 truncate text-[12px] font-semibold" style={{ color: toneOf(visit).ink }}>
                          {/* No initials chip. It read as a cut word - «مش» for
                              محمود شريف - and the doctor is already the column the block
                              sits in. The name gets the width it needs instead. */}
                          <span className="min-w-0 flex-1 line-clamp-2">{visit.patientName}</span>
                        </p>
                        {tall < 40 ? null : (
                          <p className="truncate text-[12px] tabular-nums" style={{ color: toneOf(visit).ink, opacity: 0.75 }}>
                            {time12(visit.time)} · {week ? visit.doctorName : visit.serviceName}
                          </p>
                        )}
                        {tall < 76 ? null : (
                          <p className="mt-0.5 text-[12px] text-[var(--muted)]">
                            {visit.confirmation === "confirmed"
                              ? "مؤكد"
                              : visit.confirmation === "confirmed_in_person"
                                ? "في المركز"
                                : visit.confirmation === "not_confirmed"
                                  ? "لم يرد"
                                  : "محجوز"}
                          </p>
                        )}
                      </button>
                    );
                  })}
              </div>
            ))}

            {/* The clock, drawn where it actually is. It used to sit 44px below its own
                line - the height of the header, added to a mark that is already inside the
                body - so «now» pointed at a quarter past the hour it was. It also ran
                across the whole week, where a single moment has no one column. */}
            {!week && now >= start && now <= end ? (
              <>
                <span
                  aria-hidden
                  className="pointer-events-none absolute end-0 z-10 border-t-2 border-[var(--brand)]"
                  style={{ top: offset(now), insetInlineStart: `${AXIS}px` }}
                />
                {/* The word goes in the gutter, not on the line: a chip riding the line
                    sat on top of whichever visit happened to be at that hour in the last
                    column, and the day's own data lost to a label about the clock. */}
                <span
                  aria-hidden
                  className="pointer-events-none absolute z-10 rounded-[3px] bg-[var(--brand)] px-1 text-[10px] font-semibold leading-4 text-white"
                  style={{ top: offset(now) - 8, insetInlineStart: "5px" }}
                >
                  الآن
                </span>
              </>
            ) : null}
          </div>
        </div>
      </div>

      {/* A cancelled or missed visit has no place in the day's timeline: drawing it in a
          column of its own put a 10:30 visit at the top of the morning and read like a
          doctor with a status for a surname. It is a list under the day, where it belongs. */}
      {week || dropped.length === 0 ? null : (
        <div className="border-t border-[var(--line)] px-2 pt-2 pb-1">
          <p className="mb-1 text-[12px] font-semibold text-[var(--muted-strong)]">
            ملغاة وفائتة <span className="text-[var(--muted)] tabular-nums">· {dropped.length}</span>
          </p>
          <div className="flex flex-wrap gap-x-4 gap-y-1">
            {dropped.map((visit) => (
              <button
                key={visit.id}
                type="button"
                onClick={() => onVisit(visit)}
                className="text-start text-[12px] text-[var(--muted-strong)] hover:underline"
              >
                {visit.patientName}{" "}
                <span className="text-[var(--muted)] tabular-nums">
                  {time12(visit.time)} · {visit.status === "no_show" ? "زيارة فائتة" : "ملغي"}
                </span>
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
