/**
 * A moment the archive records - when the call was made, when a visit was closed - as the
 * day and the clock together, in the centre's own timezone.
 *
 * The API writes these in UTC without a zone marker, which is why a bare value is read as
 * UTC rather than as the browser's local time: a call at 2pm in Cairo is 12pm UTC, and
 * read as local it would drift with whoever happens to be looking.
 */
export function dateTimeLabel(value, timeZone = "Africa/Cairo") {
  if (value === null || value === undefined || value === "") return "—";

  const hasZone = /(Z|[+-]\d{2}:?\d{2})$/.test(value);
  const at = new Date(hasZone ? value : `${value.replace(" ", "T")}Z`);

  if (Number.isNaN(at.getTime())) return value;

  const day = new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone,
    day: "numeric",
    month: "long",
  }).format(at);
  const clock = new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone,
    hour: "numeric",
    minute: "2-digit",
  }).format(at);

  return `${day} · ${clock}`;
}
