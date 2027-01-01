/**
 * The activity log, as a screen reads it.
 *
 * The API answers a page of `provider_audit_log` rows, newest first, with the actor's
 * name, the branch's name and a label for the thing the action was about. Everything a
 * screen has to decide before it asks - which window of days, which type, which page -
 * is worked out here in plain JavaScript, so a test can hold it to account.
 */

import { shiftDay } from "./days.js";

/** The windows the screen offers. A log is read as "what happened lately". */
export const AUDIT_RANGES = [
  { key: "day", label: "اليوم" },
  { key: "7", label: "آخر ٧ أيام" },
  { key: "30", label: "آخر ٣٠ يومًا" },
  { key: "all", label: "كل الفترة" },
];

/**
 * What each recorded entity type is called on the screen.
 *
 * The log stores the table's own name. A person reading «provider_membership» is reading
 * the database, so every type the API can record has a word here, and a type this build
 * has never heard of is left out of the filter rather than printed raw.
 */
/** @type {Record<string, string>} */
export const ENTITY_TYPE_LABEL = {
  appointment: "زيارة",
  payment_obligation: "استحقاق مالي",
  provider_membership: "عضو فريق",
  provider_service: "خدمة",
  offering: "سعر خدمة",
  specialty: "تخصص",
  branch: "فرع",
  doctor_profile: "طبيب",
  doctor: "طبيب",
  doctor_schedule: "جدول أسبوعي",
  appointment_slot: "موعد في الجدول",
  provider: "بيانات المركز",
  provider_display_token: "رابط شاشة الانتظار",
  service_category: "تصنيف خدمة",
  medical_record_attachment: "مرفق طبي",
  medical_record: "ملاحظة طبية",
};

/** The types the filter offers, in the order they appear in a working day. */
/** @type {string[]} */
export const ENTITY_TYPE_ORDER = [
  "appointment",
  "payment_obligation",
  "provider_membership",
  "provider_service",
  "service_category",
  "offering",
  "specialty",
  "branch",
  "doctor_profile",
  "doctor",
  "doctor_schedule",
  "appointment_slot",
  "medical_record",
  "medical_record_attachment",
  "provider_display_token",
  "provider",
];

/** @param {string} type */
export const entityTypeLabel = (type) => ENTITY_TYPE_LABEL[type] ?? "سجل";


/**
 * The UTC instant of a local midnight.
 *
 * The log writes UTC and the centre reads Cairo, so a day filter has to be turned around:
 * asking for `2026-12-31` at the database would cut the first two hours of the Cairo day
 * off the answer. The offset is asked of the zone for that date rather than assumed, so a
 * day the country moves its clocks still starts where the clinic does.
 */
/**
 * @param {string} day
 * @param {string} [timeZone]
 * @returns {Date}
 */
export function localMidnightUtc(day, timeZone = "Africa/Cairo") {
  const [year, month, date] = day.split("-").map(Number);
  const midnight = Date.UTC(year, month - 1, date, 0, 0, 0);

  const formatter = new Intl.DateTimeFormat("en-US", {
    timeZone,
    hour12: false,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
  });

  const parts = {};
  for (const part of formatter.formatToParts(new Date(midnight))) parts[part.type] = part.value;

  const asIfUtc = Date.UTC(
    Number(parts.year),
    Number(parts.month) - 1,
    Number(parts.day),
    Number(parts.hour === "24" ? "0" : parts.hour),
    Number(parts.minute),
    Number(parts.second),
  );

  // Two passes: the offset that applies at the guessed instant, then the offset that
  // applies once the guess has been corrected.
  const firstOffset = asIfUtc - midnight;
  const corrected = Date.UTC(year, month - 1, date, 0, 0, 0) - firstOffset;

  const partsAgain = {};
  for (const part of formatter.formatToParts(new Date(corrected))) partsAgain[part.type] = part.value;

  const asIfUtcAgain = Date.UTC(
    Number(partsAgain.year),
    Number(partsAgain.month) - 1,
    Number(partsAgain.day),
    Number(partsAgain.hour === "24" ? "0" : partsAgain.hour),
    Number(partsAgain.minute),
    Number(partsAgain.second),
  );

  return new Date(midnight - (asIfUtcAgain - corrected));
}

/** A moment, written the way the API compares it: `YYYY-MM-DD HH:mm:ss`, in UTC. */
export const utcStamp = (at) => at.toISOString().slice(0, 19).replace("T", " ");

/**
 * The window of days a range covers, as the two moments the API filters between.
 *
 * `day` is the day the screen is showing, which the picker moves; the range says how many
 * days back from it the log is read. `all` sends no bounds at all.
 */
/**
 * @param {string} rangeKey
 * @param {string} day
 * @param {string} [timeZone]
 * @returns {{from?: string, to?: string}}
 */
export function auditWindow(rangeKey, day, timeZone = "Africa/Cairo") {
  if (rangeKey === "all") return {};

  const days = rangeKey === "7" ? 7 : rangeKey === "30" ? 30 : 1;
  const first = shiftDay(day, -(days - 1));
  const afterLast = shiftDay(day, 1);

  return {
    from: utcStamp(localMidnightUtc(first, timeZone)),
    // Up to the last second of the shown day, so `to` is inclusive on both ends.
    to: utcStamp(new Date(localMidnightUtc(afterLast, timeZone).getTime() - 1000)),
  };
}

/**
 * The request the screen makes.
 *
 * Page and filters ride in the query string, so a page of the log is a URL and the
 * browser's own back button walks the log the way it walks any list.
 */
/**
 * @param {{providerId: string, page?: number, perPage?: number, entityType?: string|null,
 *   search?: string, rangeKey?: string, day: string, timeZone?: string}} params
 * @returns {string}
 */
export function auditPath({ providerId, page = 1, perPage = 25, entityType = null, branchId = null, search = "", rangeKey = "day", day, timeZone = "Africa/Cairo" }) {
  const query = new URLSearchParams();

  query.set("per_page", String(perPage));
  query.set("page", String(page));

  if (entityType !== null && entityType !== "") query.set("entity_type", entityType);
  if (branchId !== null && branchId !== "") query.set("branch_id", branchId);

  const typed = search.trim();
  if (typed !== "") query.set("q", typed);

  const window = auditWindow(rangeKey, day, timeZone);
  if (window.from !== undefined) query.set("from", window.from);
  if (window.to !== undefined) query.set("to", window.to);

  return `providers/${providerId}/audit-log?${query.toString()}`;
}

/**
 * One row, ready for the screen.
 *
 * The API sends the parts; the sentence is built here. An actor who has since left the
 * centre still has a name on the row - the log is a record of who acted, not of who is
 * still employed - and a row that names no entity reads as its action alone.
 */
/** @param {any} row */
export function auditRow(row) {
  return {
    id: row.id,
    action: row.action,
    entityType: row.entity_type,
    entityLabel: row.entity_label ?? null,
    branchName: row.branch_name ?? null,
    actorName: row.actor_name ?? null,
    actorRole: row.actor_role ?? null,
    occurredAt: row.occurred_at,
  };
}
