"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { CalendarDays, Check, Clock3, MapPin, Phone, Stethoscope, User2, UserCheck, X } from "lucide-react";
import { StatusBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { dayLabel, dueLabel, end12, money, time12 } from "@/lib/format";
import { transition, type Visit } from "@/lib/visits";
import { cancelBooking, claimCall, confirmBooking } from "@/lib/centre";

const CONFIRMATION: Record<Visit["confirmation"], { label: string; note: string; tone: string }> = {
  booked: { label: "محجوز", note: "لم تُجرَ مكالمة التأكيد بعد.", tone: "#b8791a" },
  confirmed: { label: "مؤكد هاتفيًا", note: "المريض أكد حضوره في المكالمة.", tone: "var(--brand)" },
  not_confirmed: { label: "لم يتم التأكيد", note: "تمت المكالمة ولم يؤكد المريض حضوره.", tone: "#a3432c" },
  cancelled: { label: "أُلغي هاتفيًا", note: "المريض ألغى الموعد في المكالمة.", tone: "#a3432c" },
};

/**
 * One visit, as a side sheet.
 *
 * It wears the same three bands as every dialog in the app: the reference stays at the
 * top, the actions stay at the bottom, and only the details scroll between them, so a
 * person never scrolls back up to see which visit this is or down to find the button that
 * moves it. Everything here is a field the row already carries - the branch's own date and
 * clock, the end time its duration makes, the confirmation the call centre recorded and
 * who owns that call, and the account the ledger says is open on the visit.
 */
export function AppointmentDrawer({
  appointment,
  onClose,
  onMove,
  providerId,
  readOnly,
}: {
  appointment: Visit;
  onClose: () => void;
  onMove: () => void;
  providerId: string | null;
  readOnly: boolean;
}) {
  const [mounted, setMounted] = useState(false);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const [reasonOpen, setReasonOpen] = useState(false);
  const [reason, setReason] = useState("");
  const [calling, setCalling] = useState(false);
  // The drawer itself needs the role: the medical-file link is the doctor's alone, and
  // the parent page's role does not reach inside this component.
  const { profile } = useSession();

  // The sheet belongs to the window: inside a wrapper it would anchor to the wrapper, so
  // it is rendered into the document body. While it is open the page behind it stays put
  // and Escape closes it, exactly like the dialogs it sits beside.
  useEffect(() => setMounted(true), []);

  useEffect(() => {
    const handler = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };

    window.addEventListener("keydown", handler);
    document.body.style.overflow = "hidden";

    return () => {
      window.removeEventListener("keydown", handler);
      document.body.style.overflow = "";
    };
  }, [onClose]);

  const act = async (action: "check-in" | "start" | "complete" | "no-show"): Promise<void> => {
    if (providerId === null) return;

    setBusy(true);
    setFailure(null);
    const answer = await transition(providerId, appointment.id, action, action === "no-show" ? reason : undefined);
    setBusy(false);

    if (!answer.ok) {
      setFailure(answer.message ?? "رفض الخادم هذا الانتقال.");

      return;
    }

    onMove();
    onClose();
  };

  if (!mounted) return null;

  const confirmation = CONFIRMATION[appointment.confirmation];
  // The call centre's work is not an extra on this sheet: a visit sits محجوز until a
  // person rings and records what happened, and this is where that happens.
  const canCall =
    profile !== null &&
    (profile.roles.includes("provider_supervisor") || profile.capabilities.includes("booking"));

  const decide = async (what: "claim" | "confirmed" | "not_confirmed" | "cancel"): Promise<void> => {
    if (providerId === null) return;

    setCalling(true);
    setFailure(null);

    try {
      if (what === "claim") await claimCall(providerId, appointment.id);
      else if (what === "cancel") await cancelBooking(appointment.id, "أُلغي في مكالمة التأكيد");
      else await confirmBooking(providerId, appointment.id, what);

      onMove();
    } catch {
      setFailure("رفض الخادم تسجيل المكالمة. حدّث الصفحة وحاول مرة أخرى.");
    } finally {
      setCalling(false);
    }
  };

  const owner = appointment.claimedByMe ? "أنت" : appointment.hasOwner ? "موظف آخر" : "لم يُسند إلى أحد";
  // One coral action on the sheet. While the visit is still محجوز and this person can
  // call, that action is the call decision; the visit's own lifecycle waits its turn.
  const callFirst = canCall && appointment.confirmation === "booked";

  return createPortal(
    <div className="fixed inset-0 z-[70]" role="dialog" aria-modal="true" aria-labelledby="appointment-sheet-title">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/45 backdrop-blur-[2px]" onClick={onClose} />

      <aside className="absolute inset-y-0 left-0 flex w-full max-w-[520px] flex-col overflow-hidden bg-white shadow-[0_0_70px_-25px_rgba(11,35,33,.45)]">
        {canCall && appointment.confirmation === "booked" ? (
          <section className="shrink-0 border-b border-[#eef2ee] px-5 py-3">
            <p className="mb-2 text-[13px] font-semibold text-[var(--ink)]">المكالمة</p>
            <div className="flex flex-wrap items-center gap-1.5">
              {appointment.hasOwner ? null : (
                <button
                  type="button"
                  disabled={calling}
                  onClick={() => void decide("claim")}
                  className="rounded-[4px] bg-[#c9452f] px-3 py-1.5 text-[12px] font-semibold text-white hover:bg-[#a93a27] disabled:opacity-40"
                >
                  استلم المكالمة
                </button>
              )}
              <button
                type="button"
                disabled={calling}
                onClick={() => void decide("confirmed")}
                className={
                  appointment.hasOwner
                    ? "rounded-[4px] bg-[#c9452f] px-3 py-1.5 text-[12px] font-semibold text-white hover:bg-[#a93a27] disabled:opacity-40"
                    : "rounded-[4px] border border-[#dfe4e1] px-3 py-1.5 text-[12px] font-semibold text-[#3a4642] hover:bg-[#f7f8f7] disabled:opacity-40"
                }
              >
                مؤكد
              </button>
              <button
                type="button"
                disabled={calling}
                onClick={() => void decide("not_confirmed")}
                className="rounded-[4px] border border-[#dfe4e1] px-3 py-1.5 text-[12px] font-semibold text-[#3a4642] hover:bg-[#f7f8f7] disabled:opacity-40"
              >
                لم يرد
              </button>
              <button
                type="button"
                disabled={calling}
                onClick={() => void decide("cancel")}
                className="rounded-[4px] border border-[#dfe4e1] px-3 py-1.5 text-[12px] font-semibold text-[#3a4642] hover:bg-[#f7f8f7] disabled:opacity-40"
              >
                إلغاء
              </button>
            </div>
            <p className="mt-1.5 text-[10.5px] text-[#9aa49f]">
              {appointment.claimedByMe ? "المكالمة في قائمتك" : appointment.hasOwner ? "المكالمة عند موظف آخر" : "لم تُسند إلى أحد"}
            </p>
          </section>
        ) : null}

        <div className="flex shrink-0 items-start justify-between gap-3 border-b border-[#eef2ee] px-5 py-4">
          <div className="min-w-0">
            <p className="section-label">تفاصيل الموعد</p>
            <div className="mt-1.5 flex flex-wrap items-center gap-2">
              <p id="appointment-sheet-title" className="font-mono text-[15px] font-bold text-[var(--brand)]">
                {appointment.ref === "" ? "بلا مرجع" : appointment.ref}
              </p>
              <StatusBadge status={appointment.status} confirmation={appointment.confirmation} />
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="إغلاق النافذة"
            className="grid size-9 shrink-0 place-items-center rounded-full border border-[#e6ebe6] text-[#66736d] transition hover:bg-[#f0f4f0]"
          >
            <X size={17} />
          </button>
        </div>

        <div className="hide-scrollbar min-h-0 flex-1 divide-y divide-[#eef2ee] overflow-y-auto px-5">
          <div className="py-4">
            <div>
              <div className="min-w-0">
                <p className="truncate text-[15px] font-semibold text-[var(--ink)]">
                  {appointment.patientName === "" ? "مريض بلا اسم" : appointment.patientName}
                </p>
                {appointment.patientPhone === "" ? (
                  <p className="mt-0.5 text-[11.5px] text-[#8b9690]">لا موبايل مسجل</p>
                ) : (
                  <a
                    href={`tel:${appointment.patientPhone}`}
                    dir="ltr"
                    className="mt-0.5 inline-flex items-center gap-1 text-[11.5px] text-[#66736d] transition hover:text-[var(--brand)]"
                  >
                    <Phone size={11} /> {appointment.patientPhone}
                  </a>
                )}
              </div>
            </div>

            <div className="mt-3 grid grid-cols-2 gap-x-6 gap-y-2">
              <div className="col-span-2 py-1">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <CalendarDays size={10} /> اليوم
                </p>
                <p className="mt-0.5 text-[13px] font-semibold text-[var(--ink)]">{dayLabel(appointment.date, appointment.timezone)}</p>
              </div>
              <div className="col-span-2 py-1">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <Clock3 size={10} /> الوقت
                </p>
                <p className="mt-0.5 text-[13px] font-semibold text-[var(--ink)]">
                  {time12(appointment.time)} إلى {end12(appointment.time, appointment.duration)}
                </p>
                <p className="mt-0.5 text-[10.5px] text-[#8b9690]">{appointment.duration} دقيقة · بتوقيت الفرع</p>
              </div>
              <div className="py-1">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <Stethoscope size={10} /> الخدمة
                </p>
                <p className="mt-0.5 text-[13px] text-[var(--ink)]">
                  {appointment.serviceName === "" ? "غير محددة" : appointment.serviceName}
                </p>
              </div>
              <div className="py-1">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <User2 size={10} /> الطبيب
                </p>
                <p className="mt-0.5 text-[13px] text-[var(--ink)]">
                  {appointment.doctorName === "" ? "غير محدد" : appointment.doctorName}
                </p>
              </div>
              <div className="col-span-2 py-1">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <MapPin size={10} /> الفرع
                </p>
                <p className="mt-0.5 text-[13px] text-[var(--ink)]">
                  {appointment.branchName === "" ? "غير محدد" : appointment.branchName}
                </p>
              </div>
            </div>
          </div>

          <div className="py-4">
            <p className="text-[13px] font-semibold text-[var(--ink)]">تأكيد المكالمة</p>
            <div className="mt-2.5 flex items-center justify-between gap-2">
              <span className="text-[12px] text-[#66736d]">حالة التأكيد</span>
              <span className="text-[12.5px] font-semibold" style={{ color: confirmation.tone }}>
                {confirmation.label}
              </span>
            </div>
            <p className="mt-1.5 text-[10.5px] leading-4 text-[#8b9690]">{confirmation.note}</p>
            <div className="mt-2 flex items-center justify-between gap-2 border-t border-[#eef2ee] pt-2">
              <span className="text-[12px] text-[#66736d]">المسؤول عن المكالمة</span>
              <span className="text-[11.5px] font-semibold text-[#26332e]">{owner}</span>
            </div>
          </div>

          <div className="py-4">
            <p className="text-[13px] font-semibold text-[var(--ink)]">المدفوعات</p>
            <div className="mt-3 flex items-center justify-between">
              <span className="text-[12px] text-[#66736d]">سعر الخدمة</span>
              <span className="text-[15px] font-bold text-[#0b2321]">{money(appointment.amountMinor, appointment.currency)}</span>
            </div>
            <div className="mt-2 flex items-center justify-between">
              <span className="text-[12px] text-[#66736d]">المتبقي على الزيارة</span>
              <span className="text-[13px] font-semibold text-[var(--brand)]">{dueLabel(appointment.dueMinor, appointment.currency)}</span>
            </div>
            <div className="mt-2 flex items-center justify-between border-t border-[#eef2ee] pt-2">
              <span className="text-[12px] text-[#66736d]">حساب على الزيارة</span>
              <span className="text-[11.5px] font-semibold text-[#26332e]">{appointment.hasObligation ? "مسجل" : "لا حساب مسجل"}</span>
            </div>
            <p className="mt-2 text-[10.5px] leading-4 text-[#8b9690]">
              {appointment.priceUndetermined
                ? "السعر لم يُحدد بعد، فالمتبقي مجهول لا صفر."
                : "المحصّل فعليًا يُقرأ من دفتر الحسابات في شاشة المالية، لا من هذه الزيارة."}
            </p>
          </div>

          <div>
            <p className="mb-1 text-[13px] font-semibold text-[var(--ink)]">سجل الحالة</p>
            <p className="text-[12px] leading-5 text-[var(--muted)]">
              سجل تغيّر الحالة يُكتب في الخادم، ولا يعرضه الـAPI بعد. هذه الشاشة لا تخترع له سطورًا.
            </p>
          </div>

          <div className="py-4 text-[12px] leading-5 text-[#77837d]">
            <p className="mb-1 font-bold text-[#26332e]">ملاحظة</p>
            الحالة والملف الطبي منفصلان: موظف الاستقبال يرى بيانات الحضور والدفع فقط، ولا يصل إلى التشخيص أو
            الملاحظات السريرية.
          </div>

          {/* The patient's operational page is open to whoever works visits; the
              clinical file is its own door, and only the doctor's role is offered it. */}
          <Link href={`/app/patients/${appointment.patientId}`} className="btn btn-ghost w-full">
            ملف المريض والزيارات
          </Link>
          {profile?.id === "doctor" ? (
            <Link
              href={`/app/patients/${appointment.patientId}/medical-file`}
              className="btn btn-primary w-full"
            >
              فتح الملف الطبي الممتد للمريض
            </Link>
          ) : null}
        </div>

        <div className="shrink-0 space-y-2 border-t border-[#eef2ee] px-4 py-4">
          {failure !== null ? (
            <p className="rounded-xl border border-[#f2d0c8] bg-[#fdf2ee] px-3 py-2 text-[11.5px] text-[#a3432c]" role="alert">
              {failure}
            </p>
          ) : null}

          {readOnly ? (
            <p className="rounded-xl bg-[var(--brand-soft)] px-3 py-2 text-center text-[11.5px] font-semibold text-[#66736d]">
              هذا الدور يقرأ الموعد فقط — لا صلاحية لتعديل الحالة.
            </p>
          ) : (
            <>
              {appointment.status === "confirmed" ? (
                <button type="button" disabled={busy} onClick={() => void act("check-in")} className={callFirst ? "btn btn-ghost w-full" : "btn btn-primary w-full"}>
                  <UserCheck size={15} /> تسجيل الحضور
                </button>
              ) : null}
              {appointment.status === "checked_in" ? (
                <button type="button" disabled={busy} onClick={() => void act("start")} className={callFirst ? "btn btn-ghost w-full" : "btn btn-primary w-full"}>
                  <Stethoscope size={15} /> بدء الزيارة
                </button>
              ) : null}
              {appointment.status === "in_progress" ? (
                <button type="button" disabled={busy} onClick={() => void act("complete")} className={callFirst ? "btn btn-ghost w-full" : "btn btn-primary w-full"}>
                  <Check size={15} /> إنهاء الزيارة
                </button>
              ) : null}

              {appointment.status === "confirmed" && !reasonOpen ? (
                <button type="button" disabled={busy} onClick={() => setReasonOpen(true)} className="btn btn-ghost w-full">
                  <X size={15} /> لم يحضر
                </button>
              ) : null}

              {reasonOpen ? (
                <div className="rounded-xl border border-[#e6ebe6] p-3">
                  <label className="label" htmlFor="no-show-reason">
                    سبب عدم الحضور
                  </label>
                  <input
                    id="no-show-reason"
                    className="input"
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    placeholder="ثلاثة أحرف على الأقل"
                  />
                  <div className="mt-2 flex gap-2">
                    <button
                      type="button"
                      disabled={busy || reason.trim().length < 3}
                      onClick={() => void act("no-show")}
                      className="btn btn-danger flex-1"
                    >
                      تسجيل عدم الحضور
                    </button>
                    <button type="button" onClick={() => setReasonOpen(false)} className="btn btn-ghost">
                      إلغاء
                    </button>
                  </div>
                </div>
              ) : null}

              {!["confirmed", "checked_in", "in_progress"].includes(appointment.status) ? (
                <p className="rounded-xl bg-[var(--brand-soft)] px-3 py-2 text-center text-[11.5px] font-semibold text-[#66736d]">
                  لا انتقال متاح لهذه الزيارة من حالتها الحالية.
                </p>
              ) : null}
            </>
          )}
        </div>
      </aside>
    </div>,
    document.body,
  );
}
