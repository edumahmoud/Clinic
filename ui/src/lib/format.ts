import type { AppointmentStatus, PaymentMethod } from "./types";
import { formatMoney, priceLabel, symbolFor, setActiveCurrency } from "./currency";

export { setActiveCurrency };

const latinDigits = new Intl.NumberFormat("ar-EG-u-nu-latn");

/** The currency as the screens say it: the API sends codes, a person reads a symbol. */
export const currencyLabel = (code: string): string => symbolFor(code);

/**
 * Money, in the centre's own currency.
 *
 * The code is the one the API sent with the amount, or the centre's own setting once the
 * shell has read it. No code and no setting yet means the number alone - never another
 * country's symbol standing in for the centre's.
 */
export function money(minor: number, currency?: string): string {
  return formatMoney(minor, currency ?? "");
}

/** A due that may not be set yet: null reads «يُحدد لاحقاً», never a zero. */
export function dueLabel(minor: number | null, currency?: string): string {
  return minor === null ? "يُحدد لاحقاً" : formatMoney(minor, currency ?? "");
}

/** A price that may not be set yet: null reads «يُحدد لاحقاً», never a zero. */
export function price(minor: number | null, currency?: string): string {
  return priceLabel(minor, currency ?? "");
}

/** Today, said the way the centre's screens say it, in the centre's own timezone. */
export function todayLabel(timeZone = "Africa/Cairo"): string {
  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone,
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(new Date());
}

/** A calendar day as the API sends it (YYYY-MM-DD), named in Arabic. */
export function dayLabel(iso: string, timeZone = "Africa/Cairo"): string {
  const at = new Date(`${iso}T12:00:00Z`);

  if (Number.isNaN(at.getTime())) return iso;

  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", { timeZone, day: "numeric", month: "long" }).format(at);
}

/**
 * A day as a heading: the weekday, the date and the month, in the centre's own calendar.
 *
 * The weekday is what a person plans by («الأحد»), the date is what they write down, and a
 * heading that carried only one of them sends the reader back to the calendar.
 */
export function dayHeading(day: string, timeZone = "Africa/Cairo"): string {
  const at = new Date(`${day}T12:00:00Z`);

  if (Number.isNaN(at.getTime())) return day;

  // The parts are joined rather than trusting the locale's punctuation: the heading reads
  // «الأحد ٢٧ ديسمبر», and the formatter's own comma is a detail of the locale.
  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone,
    weekday: "long",
    day: "numeric",
    month: "long",
  })
    .formatToParts(at)
    .filter((part) => part.type !== "literal")
    .map((part) => part.value)
    .join(" ");
}

export function number(value: number): string {
  return latinDigits.format(value);
}

export function percent(value: number): string {
  return `${Math.round(value)}%`;
}

/**
 * The two letters a centre wears when it has no logo.
 *
 * One letter on its own is not a letter in Arabic: «إ» alone loses the shape it has inside
 * a word, and at 11 pixels it reads as punctuation. Two letters keep their joined form and
 * say which name this is, so the tile says «إت» for إتقان, «أل» for ألفا, «آف» for آفاق and
 * «It» for a centre named in English.
 */
export function centreMark(name: string | null | undefined): string {
  const clean = (name ?? "").trim();

  if (clean === "") return "";

  // A leading hamza or tatweel on its own is not a letter: skip to the letter it belongs to.
  const letters = Array.from(clean).filter((one) => !/[\u0654\u0655\u0640\s]/.test(one));

  if (letters.length === 0) return "";

  const arabic = /[\u0600-\u06FF]/.test(letters[0]);
  const two = letters.slice(0, 2).join("");

  return arabic ? two : two.toUpperCase();
}

export function initials(name: string): string {
  const clean = name.replace(/^د\.\s*/, "").replace(/^ال/, "");
  const parts = clean.split(/\s+/).filter(Boolean);
  if (parts.length === 1) return parts[0].slice(0, 2);
  return (parts[0][0] ?? "") + (parts[1][0] ?? "");
}

export function time12(time: string): string {
  const [h, m] = time.split(":").map(Number);
  const suffix = h >= 12 ? "م" : "ص";
  const hour = h % 12 === 0 ? 12 : h % 12;
  return `${hour}:${String(m).padStart(2, "0")} ${suffix}`;
}

export function end12(time: string, duration: number): string {
  const [h, m] = time.split(":").map(Number);
  const total = h * 60 + m + duration;
  const eh = Math.floor(total / 60) % 24;
  const em = total % 60;
  return time12(`${String(eh).padStart(2, "0")}:${String(em).padStart(2, "0")}`);
}

export const STATUS_LABEL: Record<AppointmentStatus, string> = {
  pending_approval: "بانتظار الموافقة",
  awaiting_payment: "بانتظار الدفع",
  confirmed: "مؤكد",
  checked_in: "تم الحضور",
  in_progress: "في العيادة",
  completed: "زيارة مكتملة",
  cancelled: "ملغي",
  cancelled_by_patient: "ألغى المريض",
  cancelled_by_provider: "ألغى المركز",
  cancelled_by_platform: "ألغاه النظام",
  no_show: "زيارة فائتة",
  needs_reschedule: "إعادة جدولة",
  rescheduled: "نُقل لموعد آخر",
  expired: "انتهى دون حضور",
  unknown: "حالة غير معروفة",
};

export const STATUS_TONE: Record<AppointmentStatus, string> = {
  pending_approval: "amber",
  awaiting_payment: "amber",
  confirmed: "sky",
  checked_in: "violet",
  in_progress: "coral",
  completed: "green",
  cancelled: "gray",
  cancelled_by_patient: "gray",
  cancelled_by_provider: "gray",
  cancelled_by_platform: "gray",
  rescheduled: "gray",
  expired: "gray",
  unknown: "gray",
  no_show: "coral",
  needs_reschedule: "amber",
};

export const METHOD_LABEL: Record<PaymentMethod, string> = {
  cash: "نقدي",
  visa: "بطاقة",
  wallet: "محفظة",
  instapay: "إنستا باي",
};

export const PAYMENT_STATE_LABEL: Record<string, string> = {
  paid: "مدفوع",
  partially_paid: "مدفوع جزئيًا",
  unpaid: "غير مدفوع",
  refunded: "مسترجع",
  void: "ملغي",
};

/**
 * What a visit's badge says.
 *
 * The status column means "the booking is live", not "someone confirmed it": the call
 * centre's decision is a separate field, and a visit nobody has rung is محجوز, not مؤكد.
 * Once the day has happened the outcome is what matters, so a completed or missed visit
 * says so whatever the confirmation says.
 */
export function visitState(
  status: AppointmentStatus,
  confirmation?: string,
): { label: string; tone: "green" | "amber" | "coral" | "gray" | "sky" | "violet" | "dark" } {
  if (status === "completed") return { label: "زيارة مكتملة", tone: "green" };
  if (status === "no_show") return { label: "زيارة فائتة", tone: "coral" };
  if (status === "cancelled") return { label: "ملغي", tone: "gray" };
  // Who ended the visit is part of what happened, so a visit the centre cancelled and one
  // the patient cancelled do not share a word: the status says which, and the badge reads
  // it from there rather than collapsing both into «ملغي». The same goes for the states
  // that are neither live nor finished: an expired booking and a moved one each say so.
  if (status === "cancelled_by_patient" || status === "cancelled_by_provider" || status === "cancelled_by_platform" || status === "expired" || status === "rescheduled" || status === "needs_reschedule") {
    return { label: STATUS_LABEL[status], tone: (STATUS_TONE[status] ?? "gray") as "green" | "amber" | "coral" | "gray" | "sky" | "violet" | "dark" };
  }
  if (status === "checked_in") return { label: "في الانتظار", tone: "violet" };
  if (status === "in_progress") return { label: "في العيادة", tone: "sky" };
  if (status === "awaiting_payment") return { label: "بانتظار الدفع", tone: "amber" };
  if (status === "pending_approval") return { label: "بانتظار الموافقة", tone: "amber" };

  switch (confirmation) {
    case "booked":
      return { label: "محجوز", tone: "gray" };
    case "confirmed":
      return { label: "مؤكد", tone: "green" };
    case "not_confirmed":
      return { label: "لم يرد", tone: "amber" };
    case "cancelled":
      return { label: "ملغي", tone: "coral" };
    default:
      return { label: STATUS_LABEL[status], tone: (STATUS_TONE[status] ?? "gray") as "green" | "amber" | "coral" | "gray" | "sky" | "violet" | "dark" };
  }
}

export function paymentTone(state: string): string {
  switch (state) {
    case "paid":
      return "green";
    case "partially_paid":
      return "amber";
    case "unpaid":
      return "coral";
    case "refunded":
      return "violet";
    default:
      return "gray";
  }
}

export function relativeDay(iso: string): string {
  return dayLabel(iso.slice(0, 10));
}

/**
 * The counted nouns live in count.js so the agreement can be tested without a build.
 * Re-exported here because every screen already imports its labels from this module.
 */
export {
  counted,
  DOCTOR_COUNT,
  APPOINTMENT_COUNT,
  PATIENT_COUNT,
  VISIT_COUNT,
  MEMBER_COUNT,
  SERVICE_COUNT,
  SPECIALTY_COUNT,
  BRANCH_COUNT,
} from "./count.js";
