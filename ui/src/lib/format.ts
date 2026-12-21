import type { AppointmentStatus, PaymentMethod } from "./types";

const latinDigits = new Intl.NumberFormat("ar-EG-u-nu-latn");

/** The currency as the screens say it: the API sends codes, a person reads a symbol. */
const CURRENCY_LABEL: Record<string, string> = {
  EGP: "ج.م",
  SAR: "ر.س",
  AED: "د.إ",
  USD: "$",
};

export const currencyLabel = (code: string): string => CURRENCY_LABEL[code] ?? code;

export function money(minor: number, currency = "ج.م"): string {
  const value = minor / 100;
  const formatted = new Intl.NumberFormat("ar-EG-u-nu-latn", {
    style: "decimal",
    maximumFractionDigits: value % 1 === 0 ? 0 : 2,
    minimumFractionDigits: 0,
  }).format(value);
  return `${formatted} ${currencyLabel(currency)}`;
}

export function number(value: number): string {
  return latinDigits.format(value);
}

export function percent(value: number): string {
  return `${Math.round(value)}%`;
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
  const day = iso.slice(8, 10);
  return `${Number(day)} ديسمبر`;
}
