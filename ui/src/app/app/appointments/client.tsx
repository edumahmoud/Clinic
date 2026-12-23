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
import { createPortal } from "react-dom";
import { Avatar, ListToolbar, PageHeader, SearchInput, StatusBadge, Tabs } from "@/components/ui";
import { useSession } from "@/components/session";

import { canTransition } from "@/lib/permissions";
import { dayLabel, dueLabel, end12, money, time12 } from "@/lib/format";
import { transition, useTodayVisits, type Visit } from "@/lib/visits";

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

  const stats = [
    { label: "إجمالي اليوم", value: scoped.length, tone: "var(--brand)" },
    { label: "قادمة", value: scoped.filter((item) => ["confirmed", "pending_approval"].includes(item.status)).length, tone: "#3a7fc1" },
    { label: "في العيادة", value: scoped.filter((item) => item.status === "in_progress").length, tone: "#dd6a56" },
    { label: "مكتملة", value: scoped.filter((item) => item.status === "completed").length, tone: "var(--brand)" },
  ];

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

      <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        {stats.map((item) => (
          <div key={item.label} className="panel flex items-center justify-between p-4">
            <div>
              <p className="text-[23px] font-bold leading-none text-[#0b2321]">{item.value}</p>
              <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">{item.label}</p>
            </div>
            <span className="size-2.5 rounded-full" style={{ background: item.tone }} />
          </div>
        ))}
      </div>

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="ابحث…" />}>
          <Tabs
            tabs={FILTERS.map((item) => ({
              id: item.id,
              label: item.label,
              count: item.id === "all" ? scoped.length : scoped.filter((entry) => (item.id === "upcoming" ? ["confirmed", "pending_approval"].includes(entry.status) : entry.status === item.id)).length,
            }))}
            value={filter}
            onChange={setFilter}
          />
        </ListToolbar>

        {/* An empty list and a server that did not answer are two different things: the
            desk must never read a failed read as "the day is free". */}
        {visitsState === "error" ? (
          <p className="mt-3 rounded-xl border border-[#f2d0c8] bg-[#fdf2ee] px-3 py-2 text-[11.5px] text-[#a3432c]" role="alert">
            تعذّر قراءة مواعيد اليوم من الخادم. القائمة أدناه لا تعني أن اليوم خالٍ من المواعيد.
          </p>
        ) : null}
        {visitsState === "loading" ? (
          <p className="mt-3 text-center text-[12px] text-[#8b9690]">جارٍ تحميل مواعيد اليوم…</p>
        ) : null}

        <div className="mt-3 grid gap-2 lg:hidden">
          {filtered.map((item) => {
            const due = item.dueMinor;
            return (
              <button
                key={item.id}
                type="button"
                onClick={() => setSelected(item)}
                className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5 text-start transition hover:border-[#c9d8d0]"
              >
                <div className="flex items-center justify-between gap-2">
                  <div className="flex min-w-0 items-center gap-2.5">
                    <Avatar name={item.patientName} size={36} />
                    <div className="min-w-0">
                      <p className="truncate text-[13px] font-bold text-[#0b2321]">{item.patientName}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                        {time12(item.time)} · {end12(item.time, item.duration)} · {item.ref}
                      </p>
                    </div>
                  </div>
                  <StatusBadge status={item.status} />
                </div>
                <p className="mt-2 truncate text-[11.5px] text-[#66736d]">
                  {item.serviceName} · {item.doctorName}
                </p>
                <div className="mt-2 flex items-center justify-between border-t border-[#eef2ee] pt-2">
                  <span className="text-[12.5px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                  {due === null ? (
                    <span className="text-[10.5px] font-semibold text-[#8b9690]">يُحدد لاحقاً</span>
                  ) : due > 0 ? (
                    <span className="text-[10.5px] font-bold text-[#b8791a]">مستحق {money(due)}</span>
                  ) : (
                    <span className="text-[10.5px] font-semibold text-[var(--brand)]">لا مستحق</span>
                  )}
                  <span className="text-[11px] font-bold text-[var(--brand)]">عرض ←</span>
                </div>
              </button>
            );
          })}
          {filtered.length === 0 && visitsState === "ready" ? (
            <p className="py-8 text-center text-[13px] text-[#8b9690]">لا مواعيد مطابقة.</p>
          ) : null}
        </div>

        <div className="table-wrap hidden lg:block">
          <table className="table">
            <thead>
              <tr>
                <th>الموعد</th>
                <th>المريض</th>
                <th>الطبيب والخدمة</th>
                <th>الوقت</th>
                <th>الحالة</th>
                <th>المبلغ</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {filtered.map((item) => {
                return (
                  <tr key={item.id} className="cursor-pointer" onClick={() => setSelected(item)}>
                    <td className="whitespace-nowrap">
                      <span className="font-mono text-[11px] font-semibold text-[var(--brand)]">{item.ref}</span>
                    </td>
                    <td>
                      <div className="flex items-center gap-2.5">
                        <Avatar name={item.patientName} size={32} />
                        <div className="min-w-0">
                          <p className="truncate text-[12.5px] font-bold text-[#26332e]">{item.patientName}</p>
                          <p className="mt-0.5 flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                            <Phone size={10} /> <span dir="ltr">{item.patientPhone}</span>
                          </p>
                        </div>
                      </div>
                    </td>
                    <td className="max-w-[190px]">
                      <p className="truncate text-[12.5px] font-semibold text-[#26332e]">{item.serviceName}</p>
                      <p className="mt-0.5 flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                        <Stethoscope size={10} /> <span className="truncate">{item.doctorName}</span>
                      </p>
                    </td>
                    <td className="whitespace-nowrap">
                      <p className="text-[12.5px] font-semibold text-[#26332e]">{time12(item.time)}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                        {end12(item.time, item.duration)} · {item.duration} د
                      </p>
                    </td>
                    <td className="whitespace-nowrap">
                      <StatusBadge status={item.status} />
                    </td>
                    <td className="whitespace-nowrap">
                      <p className="text-[12.5px] font-bold text-[#0b2321]">{money(item.amountMinor)}</p>
                      {item.dueMinor === null ? (
                        <p className="mt-0.5 text-[10.5px] text-[#8b9690]">يُحدد لاحقاً</p>
                      ) : item.dueMinor > 0 ? (
                        <p className="mt-0.5 text-[10.5px] text-[#b8791a]">مستحق {money(item.dueMinor)}</p>
                      ) : (
                        <p className="mt-0.5 text-[10.5px] text-[var(--brand)]">لا مستحق</p>
                      )}
                    </td>
                    <td>
                      <button
                        type="button"
                        onClick={(event) => {
                          event.stopPropagation();
                          setSelected(item);
                        }}
                        className="btn btn-ghost btn-sm"
                      >
                        <Eye size={14} /> عرض
                      </button>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
          {filtered.length === 0 && visitsState === "ready" ? (
            <p className="py-10 text-center text-[13px] text-[#8b9690]">لا مواعيد مطابقة.</p>
          ) : null}
        </div>
      </div>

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
              <StatusBadge status={appointment.status} />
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
