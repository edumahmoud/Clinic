"use client";

import { useState } from "react";

/**
 * The week a place is open.
 *
 * The API's own shape: seven keys, each a day that is either shut (`closed: true`), open
 * with one or more windows, or not said at all. A day nobody wrote is *unset* and
 * restricts nothing - it is not a closed day - so it says «غير محدد» rather than «مغلق».
 *
 * Two windows are the midday break, and they are always both on screen: the phone prints
 * a branch's day as one string and loses the break, so this is the one place it can be
 * read. Nothing here is hidden behind a disclosure.
 */

export type HoursDay = { closed: boolean; windows: { from: string; to: string }[] };
export type HoursWeek = Partial<Record<string, HoursDay>>;

/** Keeps a clock box to digits and one colon, so a half-typed time never leaves as prose. */
const cleanClock = (value: string): string => {
  const digits = value.replace(/[^0-9:]/g, "");
  const [hour = "", ...rest] = digits.split(":");
  const minutes = rest.join("").slice(0, 2);

  return rest.length === 0 ? hour.slice(0, 2) : `${hour.slice(0, 2)}:${minutes}`;
};

/** A clock box as minutes from midnight, or null while it is still half-typed. */
const minutesOf = (clock: string): number | null => {
  const match = /^([0-9]{1,2}):([0-9]{2})$/.exec(clock);

  if (match === null) return null;

  const hour = Number(match[1]);
  const minute = Number(match[2]);

  if (hour > 23 || minute > 59) return null;

  return hour * 60 + minute;
};

/** Whether a window ends before it starts, or exactly when it starts. */
const backwards = (window: { from: string; to: string }): boolean => {
  const from = minutesOf(window.from);
  const to = minutesOf(window.to);

  return from !== null && to !== null && to <= from;
};

/**
 * The first day whose window cannot exist, as its label, or null when the week is sound.
 *
 * This is what the save checks. The editor itself never refuses a keystroke: a time is
 * typed in two boxes, so one of them is always briefly "wrong" while the other is being
 * changed, and a box that reverts what was typed makes the pair impossible to enter in
 * the order a person naturally uses.
 */
/**
 * A week with every day described and none of them open.
 *
 * The API answers `hours: null` for a centre that has never set any, which is a true
 * answer and a useless one to a form: an editor drawn from null has nothing to draw, so
 * the centre could never set its hours for the first time. This is the week the form
 * starts from - every day unset, not closed - and saving it unchanged writes nothing
 * the clinic did not choose.
 */
export function blankWeek(): HoursWeek {
  const week: HoursWeek = {};

  for (const entry of WEEK) {
    week[entry.key] = { closed: false, windows: [] };
  }

  return week;
}

/**
 * Only the days that say something: a closed day, or a day with a window.
 *
 * A day left blank in the editor is not a day the clinic decided anything about, and
 * the API reads a day with no windows as closed - so sending the blank days would shut
 * every day the admin never touched. A first week therefore writes only what was set.
 */
export function namedDays(week: HoursWeek): HoursWeek {
  const kept: HoursWeek = {};

  for (const entry of WEEK) {
    const day = week[entry.key];

    if (day === undefined) continue;
    if (day.closed === true || day.windows.length > 0) kept[entry.key] = day;
  }

  return kept;
}

export function weekIssue(week: HoursWeek): string | null {
  for (const entry of WEEK) {
    const day = week[entry.key];

    if (day === undefined || day.closed) continue;

    if (day.windows.some((window) => backwards(window))) return entry.label;
  }

  return null;
}

export const WEEK: { key: string; label: string }[] = [
  { key: "sat", label: "السبت" },
  { key: "sun", label: "الأحد" },
  { key: "mon", label: "الاثنين" },
  { key: "tue", label: "الثلاثاء" },
  { key: "wed", label: "الأربعاء" },
  { key: "thu", label: "الخميس" },
  { key: "fri", label: "الجمعة" },
];

const OPEN: HoursDay = { closed: false, windows: [{ from: "09:00", to: "17:00" }] };

/** One day, as a sentence: «09:00–13:00 · 17:00–21:00», «مغلق», «غير محدد». */
export function dayText(day: HoursDay | undefined): string {
  if (day === undefined) return "غير محدد";
  if (day.closed || day.windows.length === 0) return day.closed ? "مغلق" : "غير محدد";

  return day.windows.map((window) => `${window.from}–${window.to}`).join(" · ");
}

/**
 * One day, drawn.
 *
 * A time range is Latin digits with a dash, and inside an Arabic line the bidi algorithm
 * flips it: 09:00–17:00 comes out as 17:00–09:00. The range is isolated left-to-right and
 * the words («مغلق», «غير محدد») are left to the line.
 */
export function DayText({ day }: { day: HoursDay | undefined }) {
  const text = dayText(day);

  return /[0-9]/.test(text) ? (
    <span dir="ltr" className="inline-block tabular-nums">
      {text}
    </span>
  ) : (
    <span>{text}</span>
  );
}

/** The week as one line, for a list row: the days that differ from nothing, in order. */
export function weekText(week: HoursWeek | null): string {
  if (week === null || Object.keys(week).length === 0) return "غير محدد";
  const open = WEEK.filter((entry) => {
    const day = week[entry.key];

    return day !== undefined && !day.closed && day.windows.length > 0;
  });

  if (open.length === 0) return "مغلق";

  return `${open.length} أيام · ${dayText(week[open[0].key])}`;
}

/** The week, read-only: one row per day, day on one side, what it is on the other. */
export function HoursRows({ week }: { week: HoursWeek | null }) {
  return (
    <div className="border-t border-[var(--line-soft)]">
      {WEEK.map((entry) => {
        const day = week?.[entry.key] ?? undefined;

        return (
          <div key={entry.key} className="flex min-h-9 items-baseline justify-between border-b border-[var(--line-soft)] py-1.5">
            <span className="text-[12px] text-[var(--muted)]">{entry.label}</span>
            <span className={`text-[14px] ${day === undefined ? "text-[var(--muted)]" : "text-[var(--ink)]"}`}>
              <DayText day={day} />
            </span>
          </div>
        );
      })}
    </div>
  );
}

/** The week, editable: shut a day, open it, and give it a second window for the break. */
export function HoursEditor({
  week,
  onChange,
}: {
  week: HoursWeek;
  onChange: (week: HoursWeek) => void;
}) {
  // Which day was handed a window that cannot exist. A clinic closes on the same day it
  // opens: an overnight window is not a thing this product books, so the editor refuses
  // it and says so rather than sending it to the API.
  const [refused, setRefused] = useState<Record<string, boolean>>({});

  const set = (key: string, day: HoursDay | undefined): void => {
    const next: HoursWeek = { ...week };

    if (day === undefined) delete next[key];
    else next[key] = day;

    onChange(next);
  };

  return (
    <div className="border-t border-[var(--line-soft)]">
      {WEEK.map((entry) => {
        const day = week[entry.key];

        return (
          <div key={entry.key} className="flex min-h-11 flex-wrap items-center gap-2 border-b border-[var(--line-soft)] py-1.5">
            <span className="w-[52px] shrink-0 text-[12px] text-[var(--muted)]">{entry.label}</span>

            {day === undefined ? (
              <>
                <span className="text-[12px] text-[var(--muted)]">غير محدد · الحجز يتبع جدول الطبيب</span>
                <button
                  type="button"
                  onClick={() => set(entry.key, OPEN)}
                  className="ms-auto text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                >
                  حدّد ساعات
                </button>
              </>
            ) : day.closed ? (
              <>
                <span className="text-[12px] text-[var(--muted-strong)]">مغلق</span>
                <button
                  type="button"
                  onClick={() => set(entry.key, OPEN)}
                  className="ms-auto text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                >
                  افتح
                </button>
              </>
            ) : (
              <>
                <span className="flex flex-wrap items-center gap-2" dir="ltr">
                {day.windows.map((window, index) => (
                  <span key={index} className="flex items-center gap-1" dir="ltr">
                    <input
                      type="text"
                      dir="ltr"
                      inputMode="numeric"
                      maxLength={5}
                      value={window.from}
                      placeholder="09:00"
                      onBlur={() => setRefused({ ...refused, [entry.key]: false })}
                      onChange={(event) => {
                        const windows = day.windows.map((row, at) =>
                          at === index ? { ...row, from: cleanClock(event.target.value) } : row,
                        );

                        setRefused({ ...refused, [entry.key]: windows.some(backwards) });
                        set(entry.key, { closed: false, windows });
                      }}
                      className="h-8 w-[58px] rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-1.5 text-center text-[12px] tabular-nums text-[var(--ink)]"
                    />
                    <span className="text-[12px] text-[var(--muted)]">–</span>
                    <input
                      type="text"
                      dir="ltr"
                      inputMode="numeric"
                      maxLength={5}
                      value={window.to}
                      placeholder="17:00"
                      onBlur={() => setRefused({ ...refused, [entry.key]: false })}
                      onChange={(event) => {
                        const windows = day.windows.map((row, at) =>
                          at === index ? { ...row, to: cleanClock(event.target.value) } : row,
                        );

                        setRefused({ ...refused, [entry.key]: windows.some(backwards) });
                        set(entry.key, { closed: false, windows });
                      }}
                      className="h-8 w-[58px] rounded-[4px] border border-[var(--line-strong)] bg-[var(--surface)] px-1.5 text-center text-[12px] tabular-nums text-[var(--ink)]"
                    />
                    {day.windows.length > 1 ? (
                      <button
                        type="button"
                        aria-label="احذف هذه الفترة"
                        onClick={() =>
                          set(entry.key, {
                            closed: false,
                            windows: day.windows.filter((_, at) => at !== index),
                          })
                        }
                        className="text-[12px] text-[var(--muted)] hover:text-[var(--ink)]"
                      >
                        ×
                      </button>
                    ) : null}
                  </span>
                ))}
                </span>

                {refused[entry.key] === true ? (
                  <span className="text-[12px] font-semibold text-[var(--alert)]">وقت النهاية يجب أن يكون بعد وقت البداية</span>
                ) : null}

                <span className="ms-auto flex items-center gap-3">
                  {day.windows.length < 2 ? (
                    <button
                      type="button"
                      onClick={() =>
                        set(entry.key, {
                          closed: false,
                          windows: [...day.windows, { from: "17:00", to: "21:00" }],
                        })
                      }
                      className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                    >
                      أضف فترة
                    </button>
                  ) : null}
                  <button
                    type="button"
                    onClick={() => set(entry.key, { closed: true, windows: [] })}
                    className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                  >
                    أغلق
                  </button>
                </span>
              </>
            )}
          </div>
        );
      })}
    </div>
  );
}

/** The API's `hours` (or `opening_hours`) as a week, or null when there is nothing usable. */
export function parseHours(value: unknown): HoursWeek | null {
  if (value === null || typeof value !== "object" || Array.isArray(value)) return null;

  const source = value as Record<string, unknown>;
  const week: HoursWeek = {};
  let seen = 0;

  for (const entry of WEEK) {
    const raw = source[entry.key];

    if (raw === null || typeof raw !== "object" || Array.isArray(raw)) continue;

    const day = raw as { closed?: unknown; windows?: unknown };
    const windows: { from: string; to: string }[] = [];

    if (Array.isArray(day.windows)) {
      for (const item of day.windows) {
        if (item === null || typeof item !== "object") continue;

        const window = item as { from?: unknown; to?: unknown };

        if (typeof window.from === "string" && typeof window.to === "string") {
          windows.push({ from: window.from.slice(0, 5), to: window.to.slice(0, 5) });
        }
      }
    }

    week[entry.key] = { closed: day.closed === true, windows };
    seen += 1;
  }

  return seen === 0 ? null : week;
}
