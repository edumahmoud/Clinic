"use client";

import { useMemo } from "react";
import { time12 } from "@/lib/format";
import type { Visit } from "@/lib/visits";

/**
 * The day as a resource timeline: doctors across the top, time down the side.
 *
 * A visit is drawn where it actually sits and as tall as it actually lasts, so a
 * 30-minute visit is half the height of an hour and a gap in a doctor's day is visible as
 * a gap. Colour identifies the doctor, because the same colour has to mean the same person
 * in every row; the status is a separate mark, never colour alone.
 *
 * The grid is built right-to-left from the start: the time axis is the first column, so in
 * an RTL page it sits on the right and the doctors run right to left. Nothing is mirrored
 * afterwards.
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

  return (
    <div className="max-h-[calc(100vh-260px)] overflow-auto border border-[var(--line)] bg-[var(--surface)]">
      {/* One scroll box for both axes: on a phone the columns move sideways under a
          pinned time axis, and the header moves with them. The dropped visits sit inside
          the same box, so they scroll with the day instead of pushing the page down. */}
      <div>
        <div className="w-full">
          <div className="sticky top-0 z-20 flex items-stretch border-b border-[var(--line)] bg-[var(--surface)]">
            <div className="sticky start-0 z-10 w-[64px] shrink-0 border-e border-[var(--line)] bg-[var(--surface)]" />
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
              <div key={minutes} className="relative border-b border-[var(--wash)]" style={{ height: ROW_HEIGHT }}>
                {minutes % 60 === 0 ? (
                  <span className="absolute top-0.5 end-1.5 text-[12px] text-[var(--muted-strong)] tabular-nums">{label(minutes / 60)}</span>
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
                  className={`block w-full border-b ${
                    minutes % 60 === 0 ? "border-[var(--line-soft)]" : "border-[var(--line-soft)]"
                  } hover:bg-[var(--wash)]`}
                  style={{ height: ROW_HEIGHT }}
                />
              ))}

              {week
                ? dropped
                    .filter((visit) => columnOf(visit) === column.id)
                    .map((visit) => {
                      const start = minutesOf(visit.time);
                      const top = offset(start);
                      const tall = Math.max(ROW_HEIGHT - 8, (visit.duration / 30) * ROW_HEIGHT - 8);

                      if (top < -ROW_HEIGHT || top > height) return null;

                      return (
                        <button
                          key={visit.id}
                          type="button"
                          onClick={() => onVisit(visit)}
                          className="absolute inset-x-2 overflow-hidden border-s-2 border-s-[#c3cac6] px-1.5 py-1 text-start"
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
                  const start = minutesOf(visit.time);
                  const top = offset(start);
                  const tall = Math.max(ROW_HEIGHT - 4, (visit.duration / 30) * ROW_HEIGHT - 4);

                  if (top < -ROW_HEIGHT || top > height) return null;

                  return (
                    <button
                      key={visit.id}
                      type="button"
                      onClick={() => onVisit(visit)}
                      className="absolute inset-x-1 overflow-hidden border-s-2 px-1.5 py-1 text-start hover:brightness-[0.98]"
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
                        <p className="truncate text-[12px]" style={{ color: toneOf(visit).ink, opacity: 0.75 }}>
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

          {now >= start && now <= end ? (
            <span
              aria-hidden
              className="pointer-events-none absolute inset-x-0 z-10 border-t-2 border-[var(--brand)]"
              style={{ top: 44 + offset(now) }}
            />
          ) : null}

        </div>
        </div>
      </div>

      {/* A cancelled or missed visit has no place in the day's timeline: drawing it in a
          column of its own put a 10:30 visit at the top of the morning and read like a
          doctor with a status for a surname. It is a list under the day, where it belongs. */}
      {week || dropped.length === 0 ? null : (
        <div className="mt-3 border-t border-[var(--line)] pt-2">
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
