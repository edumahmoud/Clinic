"use client";

import { useState } from "react";

import type { DeskAppointment } from "@/lib/actions/appointments";
import { translator, type Locale } from "@/lib/i18n";

import { buttonClass } from "./ui";

function internationalPhone(phone: string | null, country?: string): string | null {
  const clean = (phone ?? "").trim().replace(/[\s()-]/g, "").replace(/^00/, "+");
  if (country === "EG" && /^01[0125]\d{8}$/.test(clean)) return `20${clean.slice(1)}`;
  if (country === "EG" && /^201[0125]\d{8}$/.test(clean)) return clean;
  return /^\+[1-9]\d{7,14}$/.test(clean) ? clean.slice(1) : null;
}

function confirmationText(visit: DeskAppointment): string | null {
  const { booking_reference, patient_name, doctor_name, branch_name, branch_timezone } = visit;
  if (visit.status !== "confirmed" || !booking_reference || !patient_name || !doctor_name || !branch_name || !branch_timezone) return null;
  const timestamp = visit.starts_at.replace(" ", "T");
  const instant = new Date(/(?:Z|[+-]\d{2}:\d{2})$/.test(timestamp) ? timestamp : `${timestamp}Z`);
  if (!Number.isFinite(instant.getTime())) return null;
  try {
    // The patient reads Arabic, and the digits are Latin: the same rule the screens
    // follow, so the message and the desk never disagree about how a number is written.
    const day = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { weekday: "long", year: "numeric", month: "long", day: "numeric", timeZone: branch_timezone }).format(instant);
    const time = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { hour: "numeric", minute: "2-digit", hour12: false, timeZone: branch_timezone }).format(instant);
    const price = new Intl.NumberFormat("ar-EG-u-nu-latn", { style: "currency", currency: visit.currency }).format(visit.price_minor / 100);
    const field = (value: string) => value.replace(/[\r\n]+/g, " ");
    return ["تم تأكيد حجزك.", `الاسم: ${field(patient_name)}`, `الطبيب: ${field(doctor_name)}`, `اليوم: ${day}`, `الوقت: ${time}`, `السعر: ${price}`, `رقم الحجز: ${field(booking_reference)}`, `الفرع: ${field(branch_name)}`].join("\n");
  } catch {
    return null;
  }
}

export function BookingMessage({ appointment, locale }: { appointment: DeskAppointment; locale: Locale }) {
  const t = translator(locale);
  const [status, setStatus] = useState<"copied" | "failed" | null>(null);
  const message = confirmationText(appointment);
  if (!message) return null;
  const phone = internationalPhone(appointment.patient_phone, appointment.country_code);
  const url = phone === null ? null : `https://wa.me/${phone}?text=${encodeURIComponent(message)}`;
  return (
    <div className="flex flex-wrap items-center gap-2">
      {url === null ? null : <a className={buttonClass("secondary", "sm")} href={url} target="_blank" rel="noopener noreferrer">{t("desk.whatsapp")}</a>}
      <button className={buttonClass("secondary", "sm")} type="button" onClick={async () => {
        try {
          await navigator.clipboard.writeText(message);
          setStatus("copied");
        } catch {
          setStatus("failed");
        }
      }}>{t("desk.copyConfirmation")}</button>
      {status === null ? null : <span role="status" className="text-xs text-ink-muted">{t(status === "copied" ? "desk.confirmationCopied" : "desk.copyFailed")}</span>}
    </div>
  );
}
