/**
 * The days a clinic works, as `YYYY-MM-DD`.
 *
 * A clinic's day is its own: the branch's timezone decides which calendar day a visit
 * belongs to, and the screens move between those days one at a time. The arithmetic is
 * here, in plain JavaScript, so it can be proved without a browser - a month boundary
 * and a leap year are exactly where a hand-rolled date shift goes wrong.
 */

/** A calendar day, moved by whole days. `2026-12-31` and `1` make `2027-01-01`. */
export const shiftDay = (day, days) => {
  const at = new Date(`${day}T12:00:00Z`);

  if (Number.isNaN(at.getTime())) return day;

  // Noon UTC is far enough from either midnight that a whole-day step can never land
  // on the day before or after the one meant, whatever the offset involved.
  at.setUTCDate(at.getUTCDate() + days);

  return at.toISOString().slice(0, 10);
};

/** The calendar day a moment falls on, in a named timezone. */
export const dayIn = (at, timezone) =>
  new Intl.DateTimeFormat("en-CA", { timeZone: timezone, year: "numeric", month: "2-digit", day: "2-digit" }).format(at);

/** The day the clinic is living in right now, as `YYYY-MM-DD`. */
export const todayInBranch = (timezone = "Africa/Cairo") => dayIn(new Date(), timezone);

/** A stored moment: the API writes UTC without a marker, and ISO with an offset. */
export const instantOf = (value) => {
  if (typeof value !== "string" || value === "") return null;

  const at = new Date(/[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`);

  return Number.isNaN(at.getTime()) ? null : at;
};

/**
 * The day a visit belongs to: the branch's, not the browser's and not UTC's.
 *
 * A visit at half past midnight in Cairo is stored as half past ten the evening before
 * in UTC. It belongs to the day the clinic opens for it - the day the patient will read
 * on their phone - so the calendar day is taken in the branch's own timezone.
 */
export const visitDay = (startsAt, timezone) => {
  const at = instantOf(startsAt);

  if (at === null) return "";

  return dayIn(at, timezone || "Africa/Cairo");
};
