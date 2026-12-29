/**
 * The week's appointments, counted from the list the desk is allowed to read.
 *
 * `GET /reports/appointments` answers this in one request, but it sits behind the
 * centre's `provider_reports` gate: the supervisor, the accountant, or a member holding
 * the `reports` capability. The desk holds none of those, so a screen that asked it for
 * the week could only ever draw a failed card - which is what the reception home did.
 * The appointments list is the same data, the desk reads it all day, and counting it
 * costs one number per row.
 *
 * @param {Array<{date?: string}>} visits the week's rows, as the list returns them
 * @returns {Record<string, number>} how many appointments on each day, keyed `YYYY-MM-DD`
 */
export function countByDay(visits) {
  /** @type {Record<string, number>} */
  const counts = {};

  for (const visit of visits) {
    const date = typeof visit.date === "string" ? visit.date : "";
    const day = date.slice(0, 10);

    if (day.length !== 10) continue;

    counts[day] = (counts[day] ?? 0) + 1;
  }

  return counts;
}
