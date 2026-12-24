"use client";

import {
  CalendarDays,
  Check,
  Clock3,
  Download,
  Eye,
  MapPin,
  Phone,
  Stethoscope,
  User2,
  UserCheck,
  X,
} from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { createPortal } from "react-dom";
import { Avatar, ListToolbar, PageHeader, SearchInput, StatusBadge, Tabs } from "@/components/ui";
import { useSession } from "@/components/session";
import { useCatalogue } from "@/lib/centre";
import { DayGrid } from "@/components/day-grid";

import { canTransition } from "@/lib/permissions";
import { dayLabel, dueLabel, end12, money, time12 } from "@/lib/format";
import { transition, useTodayVisits, useWeekVisits, type Visit } from "@/lib/visits";
import { shiftDay, todayInBranch } from "@/lib/days";

const exportCsv = (rows: Visit[]): void => {
  const header = ["المرجع", "المريض", "الموبايل", "الطبيب", "الخدمة", "الوقت", "الحالة", "السعر", "المستحق"];
  const cell = (value: string): string => `"${value.replace(/"/g, '""')}"`;
  const lines = [
    header.map(cell).join(","),
    ...rows.map((row) =>
      [
        row.ref,
        row.patientName,
        row.patientPhone,
        row.doctorName,
        row.serviceName,
        row.time,
        row.status,
        String(row.amountMinor / 100),
        row.dueMinor === null ? "يُحدد لاحقاً" : String(row.dueMinor / 100),
      ]
        .map((value) => cell(value))
        .join(","),
    ),
  ];
  const blob = new Blob([`\uFEFF${lines.join("\n")}`], { type: "text/csv;charset=utf-8" });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = `appointments-${new Date().toISOString().slice(0, 10)}.csv`;
  link.click();
  URL.revokeObjectURL(url);
};

const nowMinutes = (): number => {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: "Africa/Cairo",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  }).format(new Date());
  const [hour, minute] = parts.split(":").map(Number);

  return hour * 60 + minute;
};

const FILTERS = [
  { id: "all", label: "الكل" },
  { id: "upcoming", label: "قادمة" },
  { id: "checked_in", label: "حاضر" },
  { id: "in_progress", label: "في العيادة" },
  { id: "completed", label: "مكتملة" },
  { id: "pending_approval", label: "بانتظار الموافقة" },
];

export default function AppointmentsPage() {
  const { profile, branchId, providerId } = useSession();
  const catalogue = useCatalogue(providerId);
  const router = useRouter();
  const [confirmation, setConfirmation] = useState("all");
  const [range, setRange] = useState<"day" | "week">("day");
  // The week is one read: the appointments endpoint already answers a from/to range.
  const weekStart = todayInBranch();
  const weekRead = useWeekVisits(providerId, weekStart, branchId ?? "");
  const [shownDoctors, setShownDoctors] = useState<string[]>([]);
  const [filter, setFilter] = useState("all");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState<Visit | null>(null);
  const { visits, state: visitsState, reload: reloadVisits } = useTodayVisits(providerId, branchId);

  // The API narrows a doctor to their own visits; the desk's branch is the filter this
  // screen still applies itself.
  const scoped = useMemo(
    () => (branchId === "" ? visits : visits.filter((item) => item.branchId === branchId)),
    [visits, branchId],
  );

  if (!profile) return null;

  const filtered = scoped.filter((item) => {
    if (filter === "upcoming") {
      if (!["confirmed", "pending_approval"].includes(item.status)) return false;
    } else if (filter !== "all" && item.status !== filter) return false;
    const needle = query.trim();

    return needle === "" || `${item.patientName} ${item.ref} ${item.patientPhone}`.includes(needle);
  });

  // The counts live on the tabs, where they are also the filter. The same four numbers in a
  // strip above them was the same sentence said twice on one screen.

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المواعيد"
        title="إدارة المواعيد"
        subtitle="كل زيارات المركز في مكان واحد — ابحث، صفِّ، وعدّل الحالة حسب الصلاحية."
        actions={
          <>
            <button type="button" onClick={() => exportCsv(filtered)} className="btn btn-ghost">
              <Download size={16} /> تصدير
            </button>
          </>
        }
      />

      {/* The day, and the question the day does not answer by itself: which of these
          visits is still waiting for a call. The filter is the call centre's queue read
          on the same screen, not a second list of its own. */}
      <div className="mb-3 flex flex-wrap items-center gap-2 border-b border-[#e3e7e4] pb-3">
        <div className="flex flex-wrap items-center gap-1">
          {[
            { id: "all", label: "الكل", count: visits.length },
            { id: "booked", label: "بانتظار مكالمة", count: visits.filter((visit) => visit.confirmation === "booked").length },
            { id: "confirmed", label: "مؤكد", count: visits.filter((visit) => visit.confirmation === "confirmed").length },
            { id: "not_confirmed", label: "لم يرد", count: visits.filter((visit) => visit.confirmation === "not_confirmed").length },
          ].map((entry) => (
            <button
              key={entry.id}
              type="button"
              onClick={() => setConfirmation(entry.id)}
              aria-pressed={confirmation === entry.id}
              className={`rounded-[4px] px-2.5 py-1 text-[12px] font-semibold tabular-nums ${
                confirmation === entry.id
                  ? "bg-[#c9452f] text-white"
                  : "text-[#3a4642] hover:bg-[#f2f4f3]"
              }`}
            >
              {entry.label} {entry.count}
            </button>
          ))}
        </div>

        <div className="ms-auto flex flex-wrap items-center gap-1.5">
          {catalogue.data.doctors.length > 4 ? (
            <details className="relative">
              <summary className="cursor-pointer list-none rounded-[4px] border border-[#dfe4e1] px-2.5 py-1 text-[12px] font-semibold text-[#3a4642]">
                الأطباء {shownDoctors.length}/{catalogue.data.doctors.length}
              </summary>
              <div className="absolute end-0 z-20 mt-1 max-h-[280px] w-[220px] overflow-y-auto rounded-[4px] border border-[#dfe4e1] bg-white p-1.5 shadow-[0_12px_28px_-12px_rgba(16,24,21,.25)]">
                {catalogue.data.doctors.map((doctor) => (
                  <label key={doctor.id} className="flex cursor-pointer items-center gap-2 px-1.5 py-1 text-[12px] text-[#1c2521]">
                    <input
                      type="checkbox"
                      checked={shownDoctors.includes(doctor.id)}
                      onChange={(event) =>
                        setShownDoctors((current) =>
                          event.target.checked
                            ? [...current, doctor.id]
                            : current.filter((one) => one !== doctor.id),
                        )
                      }
                    />
                    <span className="truncate">{doctor.name}</span>
                  </label>
                ))}
              </div>
            </details>
          ) : null}
        </div>
      </div>

      <div className="mb-3 flex items-center gap-1">
        {[
          { id: "day" as const, label: "يوم" },
          { id: "week" as const, label: "أسبوع" },
        ].map((entry) => (
          <button
            key={entry.id}
            type="button"
            onClick={() => setRange(entry.id)}
            aria-pressed={range === entry.id}
            className={`rounded-[4px] px-2.5 py-1 text-[12px] font-semibold ${
              range === entry.id ? "bg-[#101815] text-white" : "text-[#3a4642] hover:bg-[#f2f4f3]"
            }`}
          >
            {entry.label}
          </button>
        ))}
        <p className="ms-auto text-[12px] text-[#6b7772] tabular-nums">
          {range === "week" ? `${weekRead.visits.length} موعد هذا الأسبوع` : ""}
        </p>
      </div>

      <DayGrid
        days={
          range === "week"
            ? Array.from({ length: 7 }, (_, index) => {
                const key = shiftDay(weekStart, index);
                const label = new Intl.DateTimeFormat("ar-EG", { weekday: "short", day: "numeric" }).format(
                  new Date(`${key}T12:00:00Z`),
                );

                return { key, label };
              })
            : undefined
        }
        doctors={catalogue.data.doctors
          .filter((doctor) => shownDoctors.length === 0 || shownDoctors.includes(doctor.id))
          .map((doctor) => ({ id: doctor.id, name: doctor.name }))}
        visits={(range === "week" ? weekRead.visits : visits).filter(
          (visit) => confirmation === "all" || visit.confirmation === confirmation,
        )}
        timezone="Africa/Cairo"
        now={nowMinutes()}
        onEmpty={(doctorId, minutes) => {
          const hour = String(Math.floor(minutes / 60)).padStart(2, "0");
          const minute = String(minutes % 60).padStart(2, "0");
          router.push(`/app/book?doctor=${doctorId}&time=${hour}:${minute}`);
        }}
        onVisit={(visit) => setSelected(visit)}
      />

      {selected ? (
        <AppointmentDrawer
          appointment={selected}
          onClose={() => setSelected(null)}
          onMove={reloadVisits}
          providerId={providerId}
          readOnly={!canTransition(profile)}
        />
      ) : null}
    </div>
  );
}

/** What the call centre recorded, said in the desk's own words. */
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
function AppointmentDrawer({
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
  const owner = appointment.claimedByMe ? "أنت" : appointment.hasOwner ? "موظف آخر" : "لم يُسند إلى أحد";

  return createPortal(
    <div className="fixed inset-0 z-[70]" role="dialog" aria-modal="true" aria-labelledby="appointment-sheet-title">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/45 backdrop-blur-[2px]" onClick={onClose} />

      <aside className="absolute inset-y-0 left-0 flex w-full max-w-[520px] flex-col overflow-hidden bg-white shadow-[0_0_70px_-25px_rgba(11,35,33,.45)]">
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

        <div className="hide-scrollbar min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
          <div className="rounded-2xl border border-[#eef2ee] p-4">
            <div className="flex items-center gap-3">
              <Avatar name={appointment.patientName} size={46} />
              <div className="min-w-0 flex-1">
                <p className="truncate text-[16px] font-bold text-[#0b2321]">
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

            <div className="mt-4 grid grid-cols-2 gap-2">
              <div className="col-span-2 rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <CalendarDays size={10} /> اليوم
                </p>
                <p className="mt-0.5 text-[12.5px] font-bold text-[#26332e]">{dayLabel(appointment.date, appointment.timezone)}</p>
              </div>
              <div className="col-span-2 rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <Clock3 size={10} /> الوقت
                </p>
                <p className="mt-0.5 text-[12.5px] font-bold text-[#26332e]">
                  {time12(appointment.time)} إلى {end12(appointment.time, appointment.duration)}
                </p>
                <p className="mt-0.5 text-[10.5px] text-[#8b9690]">{appointment.duration} دقيقة · بتوقيت الفرع</p>
              </div>
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <Stethoscope size={10} /> الخدمة
                </p>
                <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">
                  {appointment.serviceName === "" ? "غير محددة" : appointment.serviceName}
                </p>
              </div>
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <User2 size={10} /> الطبيب
                </p>
                <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">
                  {appointment.doctorName === "" ? "غير محدد" : appointment.doctorName}
                </p>
              </div>
              <div className="col-span-2 rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                  <MapPin size={10} /> الفرع
                </p>
                <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">
                  {appointment.branchName === "" ? "غير محدد" : appointment.branchName}
                </p>
              </div>
            </div>
          </div>

          <div className="rounded-2xl border border-[#eef2ee] p-4">
            <p className="text-[13px] font-bold text-[#0b2321]">تأكيد المكالمة</p>
            <div className="mt-2.5 flex items-center justify-between gap-2">
              <span className="text-[12px] text-[#66736d]">حالة التأكيد</span>
              <span
                className="rounded-full px-2.5 py-1 text-[11px] font-bold"
                style={{ color: confirmation.tone, background: "var(--brand-soft)" }}
              >
                {confirmation.label}
              </span>
            </div>
            <p className="mt-1.5 text-[10.5px] leading-4 text-[#8b9690]">{confirmation.note}</p>
            <div className="mt-2 flex items-center justify-between gap-2 border-t border-[#eef2ee] pt-2">
              <span className="text-[12px] text-[#66736d]">المسؤول عن المكالمة</span>
              <span className="text-[11.5px] font-semibold text-[#26332e]">{owner}</span>
            </div>
          </div>

          <div className="rounded-2xl border border-[#eef2ee] p-4">
            <p className="text-[13px] font-bold text-[#0b2321]">المدفوعات</p>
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
            <p className="mb-2 text-[13px] font-bold text-[#0b2321]">سجل الحالة</p>
            <p className="rounded-xl bg-[#f7f9f6] px-3 py-2 text-[11px] leading-5 text-[#8b9690]">
              سجل تغيّر الحالة يُكتب في الخادم، ولا يعرضه الـAPI بعد. هذه الشاشة لا تخترع له سطورًا.
            </p>
          </div>

          <div className="rounded-2xl border border-[#eef2ee] p-4 text-[11.5px] leading-5 text-[#77837d]">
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
                <button type="button" disabled={busy} onClick={() => void act("check-in")} className="btn btn-primary w-full">
                  <UserCheck size={15} /> تسجيل الحضور
                </button>
              ) : null}
              {appointment.status === "checked_in" ? (
                <button type="button" disabled={busy} onClick={() => void act("start")} className="btn btn-primary w-full">
                  <Stethoscope size={15} /> بدء الزيارة
                </button>
              ) : null}
              {appointment.status === "in_progress" ? (
                <button type="button" disabled={busy} onClick={() => void act("complete")} className="btn btn-primary w-full">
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
