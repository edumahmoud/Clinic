/**
 * The hours the appointments grid draws down its side.
 *
 * The axis is the clinic's day, not the bookings: a branch that opens at nine and shuts at
 * eleven draws nine to eleven even when nobody is booked, so an empty afternoon reads as
 * an empty afternoon and a 17:30 visit is never off the bottom of the page. The hours come
 * from the branch's own week where it is set and from the centre's week otherwise - the
 * same pair the API reads before it lets a booking through.
 *
 * A visit that somehow sits outside those hours still has to be drawn, because hiding it
 * would lose a patient from the screen: the window widens to hold it. That is a repair of
 * the picture, not permission - the booking path refuses a visit outside the hours.
 *
 * A centre that has not written its week down keeps the shape it had before there were
 * hours: the earliest and latest visit with an hour either side, and eight hours for a day
 * with nothing in it.
 */

/** The day keys the hours week is written in, in the order the centre's week runs. */
export const DAY_KEYS = ["sat", "sun", "mon", "tue", "wed", "thu", "fri"];

/**
 * The bounds of a clock, not of a clinic: midnight to midnight. A branch that opens at
 * seven is drawn from seven, and one that opens at five from five - the hours are the
 * branch's own, and the grid does not overrule them.
 */
export const AXIS_EARLIEST = 0;
export const AXIS_LATEST = 24 * 60;

/** Where a centre with no hours at all keeps its old shape: six to eleven, plus a margin. */
export const FALLBACK_EARLIEST = 6 * 60;
export const FALLBACK_LATEST = 23 * 60;

/** A day with nothing to draw still looks like a day. */
export const AXIS_MIN_SPAN = 8 * 60;

/** `09:00` as minutes from midnight, or null when the value is not a clock. */
const clock = (value) => {
  if (typeof value !== "string") return null;

  const [hour, minute] = value.split(":").map(Number);

  if (!Number.isFinite(hour) || !Number.isFinite(minute)) return null;
  if (hour < 0 || hour > 24 || minute < 0 || minute > 59) return null;

  return hour * 60 + minute;
};

/** The hours-week key a calendar day belongs to: `2027-01-02` is a Saturday, `sat`. */
const dayKeyOf = (day) => {
  const at = new Date(`${day}T12:00:00Z`);

  if (Number.isNaN(at.getTime())) return null;

  return DAY_KEYS[(at.getUTCDay() + 1) % 7] ?? null;
};

/** The open windows of the days being drawn, as minute pairs. */
const openWindows = (days, hours) => {
  const windows = [];

  if (hours === null || hours === undefined) return windows;

  for (const day of days ?? []) {
    const key = dayKeyOf(day);

    if (key === null) continue;

    const entry = hours[key];

    if (entry === null || entry === undefined || entry.closed === true) continue;

    for (const window of entry.windows ?? []) {
      const from = clock(window?.from);
      const to = clock(window?.to);

      if (from === null || to === null || to <= from) continue;

      windows.push([from, to]);
    }
  }

  return windows;
};

/**
 * The span the grid draws, in minutes from midnight.
 *
 * @param {{ days?: string[], hours?: object|null, visits?: {time?: string, duration?: number}[] }} input
 * @returns {{ start: number, end: number }}
 */
export function axisWindow({ days, hours, visits }) {
  const windows = openWindows(days, hours);
  const list = visits ?? [];

  const starts = list.map((visit) => clock(visit.time)).filter((minutes) => minutes !== null);
  const ends = list
    .map((visit) => {
      const start = clock(visit.time);

      if (start === null) return null;

      const length = Number(visit.duration);

      return start + (Number.isFinite(length) && length > 0 ? length : 30);
    })
    .filter((minutes) => minutes !== null);

  let open = windows.length === 0 ? null : Math.min(...windows.map(([from]) => from));
  let shut = windows.length === 0 ? null : Math.max(...windows.map(([, to]) => to));

  // A visit outside the hours is still somebody's visit: widen rather than lose it.
  if (starts.length > 0) {
    open = open === null ? Math.min(...starts) : Math.min(open, Math.min(...starts));
    shut = shut === null ? Math.max(...ends) : Math.max(shut, Math.max(...ends));
  }

  // A centre that never wrote its week down keeps the shape it had before there were
  // hours: the visits with an hour either side, so the day does not begin on a block.
  if (windows.length === 0 && starts.length > 0) {
    open -= 60;
    shut += 60;
  }

  if (open === null || shut === null) {
    return { start: 8 * 60, end: 8 * 60 + AXIS_MIN_SPAN };
  }

  // The centre's own window is the answer, however early or late it opens: a branch that
  // starts at seven is drawn from seven, and nothing here lifts it to nine.
  const start = Math.max(AXIS_EARLIEST, Math.floor(open / 60) * 60);
  let end = Math.min(AXIS_LATEST, Math.ceil(shut / 60) * 60);

  // Only a centre that wrote no hours down keeps the old shape: a bounded day with a
  // day's height even when the visits in it are few.
  if (windows.length === 0) {
    end = Math.min(FALLBACK_LATEST, Math.max(end, Math.max(start, FALLBACK_EARLIEST) + AXIS_MIN_SPAN));
  }

  if (end <= start) end = Math.min(AXIS_LATEST, start + 60);

  return { start, end };
}
