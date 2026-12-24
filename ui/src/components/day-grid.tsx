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

/** Six hues that stay apart on a white plane and survive a projector. */
const DOCTOR_COLOURS = ["#c9452f", "#1f6f5c", "#2c5d8f", "#7a4d8f", "#8a6b1f", "#2f6f7a"];

const ROW_HEIGHT = 48;

/** The day never draws less than this, so an empty morning still looks like a morning. */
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

  const colour = (doctorId: string): string =>
    DOCTOR_COLOURS[Math.max(0, columns.findIndex((column) => column.id === doctorId)) % DOCTOR_COLOURS.length];

  const live = visits.filter((visit) => visit.status !== "cancelled" && visit.status !== "no_show");
  const dropped = visits.filter((visit) => visit.status === "cancelled" || visit.status === "no_show");

  const height = rows.length * ROW_HEIGHT;
  const offset = (minutes: number): number => ((minutes - start) / 30) * ROW_HEIGHT;

  return (
    <div className="overflow-hidden rounded-[4px] border border-[#e3e7e4] bg-white">
      {/* One scroll box for both axes: on a phone the columns move sideways under a
          pinned time axis, and the header moves with them. */}
      <div className="max-h-[70vh] overflow-auto">
        <div className="min-w-max lg:min-w-0">
          <div className="sticky top-0 z-20 flex items-stretch border-b border-[#e3e7e4] bg-white">
            <div className="sticky start-0 z-10 w-[64px] shrink-0 border-e border-[#e3e7e4] bg-white" />
        {columns.map((column) => (
          <div key={column.id} className="w-[148px] shrink-0 border-e border-[#e3e7e4] px-2.5 py-2 lg:w-auto lg:min-w-0 lg:flex-1">
            <p className="flex items-center gap-1.5 truncate text-[12px] font-semibold text-[#101815]">
              {week ? null : (
                <span className="size-2 shrink-0 rounded-[2px]" style={{ backgroundColor: colour(column.id) }} />
              )}
              {column.name}
            </p>
            <p className="mt-0.5 text-[11px] text-[#6b7772] tabular-nums">
              {live.filter((visit) => columnOf(visit) === column.id).length} موعد
            </p>
          </div>
        ))}
        <div className={`w-[150px] shrink-0 border-s border-[#e3e7e4] bg-[#fafbfa] px-2.5 py-2 ${week ? "hidden" : ""}`}>
          <p className="text-[12px] font-semibold text-[#101815]">ملغي ولم يحضر</p>
          <p className="mt-0.5 text-[11px] text-[#6b7772] tabular-nums">{dropped.length} موعد</p>
        </div>
      </div>

        <div className="relative flex items-stretch">
          <div className="sticky start-0 z-10 w-[64px] shrink-0 border-e border-[#e3e7e4] bg-white">
            {rows.map((minutes) => (
              <div key={minutes} className="relative border-b border-[#f2f5f2]" style={{ height: ROW_HEIGHT }}>
                {minutes % 60 === 0 ? (
                  <span className="absolute top-0.5 end-1.5 text-[11px] text-[#3a4642] tabular-nums">{label(minutes / 60)}</span>
                ) : null}
              </div>
            ))}
          </div>

          {columns.map((column) => (
            <div
              key={column.id}
              className="relative w-[148px] shrink-0 border-e border-[#e3e7e4] last:border-e-0 lg:w-auto lg:min-w-0 lg:flex-1"
              style={{ height }}
            >
              {rows.map((minutes) => (
                <button
                  key={minutes}
                  type="button"
                  onClick={() => onEmpty?.(column.id, minutes)}
                  aria-label={`${column.name} ${label(minutes / 60)}`}
                  className={`block w-full border-b ${
                    minutes % 60 === 0 ? "border-[#eef1ef]" : "border-[#f7f9f8]"
                  } hover:bg-[#fafbfa]`}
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
                          className="absolute inset-x-2 overflow-hidden rounded-[3px] border border-dashed border-[#dfe4e1] bg-[#f7f8f7] px-1.5 py-1 text-start"
                          style={{ top, height: tall }}
                        >
                          <p className="truncate text-[11px] text-[#6b7772] line-through">{visit.patientName}</p>
                          {tall < 40 ? null : (
                            <p className="truncate text-[10px] text-[#9aa49f]">
                              {visit.status === "no_show" ? "لم يحضر" : "ملغي"}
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
                      className="absolute inset-x-1 overflow-hidden rounded-[3px] px-1.5 py-1 text-start"
                      style={{
                        top,
                        height: tall,
                        borderInlineStart: `3px solid ${colour(visit.doctorId)}`,
                        backgroundColor: `color-mix(in srgb, ${colour(visit.doctorId)} 7%, white)`,
                      }}
                    >
                      <p className="flex items-center gap-1 text-[11.5px] font-semibold text-[#101815]">
                        <span
                          aria-hidden
                          className="size-1.5 shrink-0 rounded-full"
                          style={{
                            backgroundColor:
                              visit.confirmation === "confirmed"
                                ? "#1f6f5c"
                                : visit.confirmation === "not_confirmed"
                                  ? "#b8791a"
                                  : "#9aa49f",
                          }}
                        />
                        <span className="truncate">{visit.patientName}</span>
                      </p>
                      {tall < 40 ? null : (
                        <p className="truncate text-[10.5px] text-[#6b7772]">
                          {time12(visit.time)} · {visit.serviceName}
                        </p>
                      )}
                      {tall < 76 ? null : (
                        <p className="mt-0.5 text-[10px] text-[#6b7772]">
                          {visit.confirmation === "confirmed" ? "مؤكد" : visit.confirmation === "not_confirmed" ? "لم يرد" : "محجوز"}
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
              className="pointer-events-none absolute inset-x-0 z-10 border-t-2 border-[#c9452f]"
              style={{ top: 44 + offset(now) }}
            />
          ) : null}

          <div
            className={`w-[150px] shrink-0 border-s border-[#e3e7e4] bg-[#fafbfa] p-1.5 ${week ? "hidden" : ""}`}
            style={{ minHeight: height }}
          >
            {dropped.map((visit) => (
              <button
                key={visit.id}
                type="button"
                onClick={() => onVisit(visit)}
                className="mb-1.5 block w-full rounded-[3px] border border-[#e3e7e4] bg-white px-1.5 py-1 text-start"
              >
                <p className="truncate text-[11px] font-semibold text-[#101815]">{visit.patientName}</p>
                <p className="truncate text-[10px] text-[#6b7772]">
                  {time12(visit.time)} · {visit.status === "no_show" ? "لم يحضر" : "ملغي"}
                </p>
              </button>
            ))}
          </div>
        </div>
        </div>
      </div>
    </div>
  );
}
