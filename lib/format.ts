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
  completed: "مكتمل",
  cancelled: "ملغي",
  no_show: "لم يحضر",
  needs_reschedule: "إعادة جدولة",
};

export const STATUS_TONE: Record<AppointmentStatus, string> = {
  pending_approval: "amber",
  awaiting_payment: "amber",
  confirmed: "sky",
  checked_in: "violet",
  in_progress: "coral",
  completed: "green",
  cancelled: "gray",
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
  if (status === "completed") return { label: "تمت", tone: "green" };
  if (status === "no_show") return { label: "لم يحضر", tone: "coral" };
  if (status === "cancelled") return { label: "ملغي", tone: "gray" };
  if (status === "checked_in") return { label: "في الانتظار", tone: "violet" };
  if (status === "in_progress") return { label: "في العيادة", tone: "coral" };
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
 * A count with its noun, in the agreement Arabic actually uses.
 *
 * One takes the singular, two the dual without a digit, three to ten the plural, and
 * eleven and over the singular again. «5 خدمة» is not a count, it is a typo a reader
 * notices before the number.
 */
export function counted(
  value: number,
  forms: { one: string; two: string; few: string; many: string; plain: string },
): string {
  if (value === 0) return `0 ${forms.few}`;
  if (value === 1) return forms.one;
  if (value === 2) return forms.two;
  if (value >= 3 && value <= 10) return `${value} ${forms.few}`;
  // Eleven to ninety-nine take the singular in the accusative: «11 موعدًا», not «11 مواعيد».
  if (value <= 99) return `${value} ${forms.many}`;
  // A hundred and over take the bare singular again: «100 موعد».
  return `${value} ${forms.plain}`;
}

/** The six nouns the console counts, with every form Arabic asks for. */
export const DOCTOR_COUNT = { one: "طبيب واحد", two: "طبيبان", few: "أطباء", many: "طبيبًا", plain: "طبيب" };
export const APPOINTMENT_COUNT = { one: "موعد واحد", two: "موعدان", few: "مواعيد", many: "موعدًا", plain: "موعد" };
export const PATIENT_COUNT = { one: "مريض واحد", two: "مريضان", few: "مرضى", many: "مريضًا", plain: "مريض" };
export const VISIT_COUNT = { one: "زيارة واحدة", two: "زيارتان", few: "زيارات", many: "زيارة", plain: "زيارة" };
export const SERVICE_COUNT = { one: "خدمة واحدة", two: "خدمتان", few: "خدمات", many: "خدمة", plain: "خدمة" };
export const SPECIALTY_COUNT = { one: "تخصص واحد", two: "تخصصان", few: "تخصصات", many: "تخصصًا", plain: "تخصص" };
export const BRANCH_COUNT = { one: "فرع واحد", two: "فرعان", few: "فروع", many: "فرعًا", plain: "فرع" };
