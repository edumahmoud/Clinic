"use client";

import {
  CalendarDays,
  Check,
  ChevronLeft,
  Clock3,
  Download,
  Eye,
  MapPin,
  Pencil,
  Phone,
  Search,
  Stethoscope,
  User2,
  X,
} from "lucide-react";
import { useMemo, useState } from "react";
import { Avatar, PageHeader, StatusBadge, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { branchName, useSession } from "@/components/session";
import { appointments, branches, doctors, patients, services } from "@/lib/data";
import { canTransition } from "@/lib/permissions";
import { end12, money, time12 } from "@/lib/format";
import type { Appointment } from "@/lib/types";

const FILTERS = [
  { id: "all", label: "الكل" },
  { id: "upcoming", label: "قادمة" },
  { id: "checked_in", label: "حاضر" },
  { id: "in_progress", label: "في العيادة" },
  { id: "completed", label: "مكتملة" },
  { id: "pending_approval", label: "بانتظار الموافقة" },
];

export default function AppointmentsPage() {
  const { profile, branchId } = useSession();
  const { toast } = useToast();
  const [filter, setFilter] = useState("all");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState<Appointment | null>(null);

  const scoped = useMemo(() => {
    if (!profile) return [];
    if (profile.roles.includes("doctor")) return appointments.filter((item) => item.doctorId === "dr-sara");
    if (profile.roles.includes("booking_employee")) return appointments.filter((item) => item.branchId === branchId);
    return appointments;
  }, [profile, branchId]);

  if (!profile) return null;

  const filtered = scoped.filter((item) => {
    if (filter === "upcoming") {
      if (!["confirmed", "pending_approval"].includes(item.status)) return false;
    } else if (filter !== "all" && item.status !== filter) return false;
    const patient = patients.find((entry) => entry.id === item.patientId);
    return `${patient?.name ?? ""} ${item.ref} ${item.phone}`.includes(query.trim());
  });

  const stats = [
    { label: "إجمالي اليوم", value: scoped.length, tone: "#0e5e57" },
    { label: "قادمة", value: scoped.filter((item) => ["confirmed", "pending_approval"].includes(item.status)).length, tone: "#3a7fc1" },
    { label: "في العيادة", value: scoped.filter((item) => item.status === "in_progress").length, tone: "#dd6a56" },
    { label: "مكتملة", value: scoped.filter((item) => item.status === "completed").length, tone: "#0e8a74" },
  ];

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المواعيد"
        title="إدارة المواعيد"
        subtitle="كل زيارات المركز في مكان واحد — ابحث، صفِّ، وعدّل الحالة حسب الصلاحية."
        actions={
          <>
            <button
              type="button"
              onClick={() => toast("تم تجهيز التصدير", "CSV — كل صفوف اليوم مع حالة الدفع.", "info")}
              className="btn btn-ghost"
            >
              <Download size={16} /> تصدير
            </button>
            <button
              type="button"
              onClick={() => toast("فتح نموذج الحجز", "موعد جديد من الاستقبال.", "info")}
              className="btn btn-primary"
            >
              <CalendarDays size={16} /> موعد جديد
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
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <Tabs
            tabs={FILTERS.map((item) => ({
              id: item.id,
              label: item.label,
              count: item.id === "all" ? scoped.length : scoped.filter((entry) => (item.id === "upcoming" ? ["confirmed", "pending_approval"].includes(entry.status) : entry.status === item.id)).length,
            }))}
            value={filter}
            onChange={setFilter}
          />
          <div className="relative">
            <Search size={16} className="absolute right-3 top-1/2 -translate-y-1/2 text-[#9aa59f]" />
            <input
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="ابحث…"
              className="input search-input h-9 w-[200px] text-[12px]"
            />
          </div>
        </div>

        <div className="mt-3 grid gap-2 lg:hidden">
          {filtered.map((item) => {
            const patient = patients.find((entry) => entry.id === item.patientId);
            const doctor = doctors.find((entry) => entry.id === item.doctorId);
            const service = services.find((entry) => entry.id === item.serviceId);
            const due = item.amountMinor - item.paidMinor;
            return (
              <button
                key={item.id}
                type="button"
                onClick={() => setSelected(item)}
                className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5 text-start transition hover:border-[#c9d8d0]"
              >
                <div className="flex items-center justify-between gap-2">
                  <div className="flex min-w-0 items-center gap-2.5">
                    <Avatar name={patient?.name ?? ""} color={doctor?.color} size={36} />
                    <div className="min-w-0">
                      <p className="truncate text-[13px] font-bold text-[#0b2321]">{patient?.name}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                        {time12(item.time)} · {end12(item.time, item.duration)} · {item.ref}
                      </p>
                    </div>
                  </div>
                  <StatusBadge status={item.status} />
                </div>
                <p className="mt-2 truncate text-[11.5px] text-[#66736d]">
                  {service?.name} · {doctor?.name}
                </p>
                <div className="mt-2 flex items-center justify-between border-t border-[#eef2ee] pt-2">
                  <span className="text-[12.5px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                  {due > 0 ? (
                    <span className="text-[10.5px] font-bold text-[#b8791a]">مستحق {money(due)}</span>
                  ) : (
                    <span className="text-[10.5px] font-semibold text-[#0e8a74]">مدفوع بالكامل</span>
                  )}
                  <span className="text-[11px] font-bold text-[#0e5e57]">عرض ←</span>
                </div>
              </button>
            );
          })}
          {filtered.length === 0 ? (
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
                const patient = patients.find((entry) => entry.id === item.patientId);
                const doctor = doctors.find((entry) => entry.id === item.doctorId);
                const service = services.find((entry) => entry.id === item.serviceId);
                return (
                  <tr key={item.id} className="cursor-pointer" onClick={() => setSelected(item)}>
                    <td>
                      <span className="font-mono text-[11.5px] font-semibold text-[#0e5e57]">{item.ref}</span>
                      <p className="mt-0.5 text-[10.5px] text-[#9aa59f]">{item.channel}</p>
                    </td>
                    <td>
                      <div className="flex items-center gap-2.5">
                        <Avatar name={patient?.name ?? ""} color={doctor?.color} size={32} />
                        <div>
                          <p className="text-[12.5px] font-bold text-[#26332e]">{patient?.name}</p>
                          <p className="mt-0.5 flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                            <Phone size={10} /> <span dir="ltr">{item.phone}</span>
                          </p>
                        </div>
                      </div>
                    </td>
                    <td>
                      <p className="text-[12.5px] font-semibold text-[#26332e]">{service?.name}</p>
                      <p className="mt-0.5 flex items-center gap-1 text-[10.5px] text-[#8b9690]">
                        <Stethoscope size={10} /> {doctor?.name}
                      </p>
                    </td>
                    <td>
                      <p className="text-[12.5px] font-semibold text-[#26332e]">{time12(item.time)}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                        {end12(item.time, item.duration)} · {item.duration} د
                      </p>
                    </td>
                    <td>
                      <StatusBadge status={item.status} />
                    </td>
                    <td>
                      <p className="text-[12.5px] font-bold text-[#0b2321]">{money(item.amountMinor)}</p>
                      {item.paidMinor < item.amountMinor ? (
                        <p className="mt-0.5 text-[10.5px] text-[#b8791a]">مستحق {money(item.amountMinor - item.paidMinor)}</p>
                      ) : (
                        <p className="mt-0.5 text-[10.5px] text-[#0e8a74]">مدفوع بالكامل</p>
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
          {filtered.length === 0 ? (
            <p className="py-10 text-center text-[13px] text-[#8b9690]">لا مواعيد مطابقة.</p>
          ) : null}
        </div>
      </div>

      {selected ? (
        <AppointmentDrawer
          appointment={selected}
          onClose={() => setSelected(null)}
          onAction={(action) => {
            toast(action, `${selected.ref} — تم تحديث حالة الموعد.`);
          }}
          readOnly={!canTransition(profile)}
        />
      ) : null}
    </div>
  );
}

function AppointmentDrawer({
  appointment,
  onClose,
  onAction,
  readOnly,
}: {
  appointment: Appointment;
  onClose: () => void;
  onAction: (label: string) => void;
  readOnly: boolean;
}) {
  const patient = patients.find((entry) => entry.id === appointment.patientId);
  const doctor = doctors.find((entry) => entry.id === appointment.doctorId);
  const service = services.find((entry) => entry.id === appointment.serviceId);
  const branch = branches.find((entry) => entry.id === appointment.branchId);
  const history = [
    { status: "تم الحجز", time: "أمس 18:20", icon: CalendarDays },
    { status: "تم التأكيد", time: "أمس 18:21", icon: Check },
    { status: appointment.status === "pending_approval" ? "بانتظار الموافقة" : "قيد الانتظار", time: "اليوم 08:00", icon: Clock3 },
  ];
  return (
    <div className="fixed inset-0 z-[60]">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/40 backdrop-blur-[2px]" onClick={onClose} />
      <aside className="absolute inset-y-0 left-0 flex w-full max-w-[430px] flex-col overflow-y-auto bg-white shadow-[0_0_60px_-20px_rgba(11,35,33,.4)] sm:left-auto sm:right-auto sm:ml-auto">
        <div className="flex items-center justify-between border-b border-[#eef2ee] p-5">
          <div>
            <p className="section-label">تفاصيل الموعد</p>
            <p className="mt-1 font-mono text-[14px] font-bold text-[#0e5e57]">{appointment.ref}</p>
          </div>
          <button type="button" onClick={onClose} className="grid size-9 place-items-center rounded-full border border-[#e6ebe6] text-[#66736d]">
            <X size={17} />
          </button>
        </div>

        <div className="flex-1 space-y-5 p-5">
          <div className="rounded-2xl border border-[#eef2ee] p-4">
            <div className="flex items-center gap-3">
              <Avatar name={patient?.name ?? ""} color={doctor?.color} size={46} />
              <div className="min-w-0 flex-1">
                <p className="text-[16px] font-bold text-[#0b2321]">{patient?.name}</p>
                <p className="mt-0.5 flex items-center gap-1 text-[11.5px] text-[#77837d]">
                  <Phone size={11} /> <span dir="ltr">{appointment.phone}</span>
                </p>
              </div>
              <StatusBadge status={appointment.status} />
            </div>
            <div className="mt-4 grid grid-cols-2 gap-2">
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="text-[10.5px] text-[#8b9690]">الخدمة</p>
                <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">{service?.name}</p>
              </div>
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="text-[10.5px] text-[#8b9690]">الطبيب</p>
                <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">{doctor?.name}</p>
              </div>
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="text-[10.5px] text-[#8b9690]">الوقت</p>
                <p className="mt-0.5 text-[12px] font-bold text-[#26332e]">{time12(appointment.time)}</p>
              </div>
              <div className="rounded-xl bg-[#f7f9f6] p-2.5">
                <p className="text-[10.5px] text-[#8b9690]">الفرع</p>
                <p className="mt-0.5 flex items-center gap-1 text-[12px] font-bold text-[#26332e]">
                  <MapPin size={11} className="text-[#8b9690]" /> {branch?.short ?? branchName(appointment.branchId)}
                </p>
              </div>
            </div>
          </div>

          <div className="rounded-2xl border border-[#eef2ee] p-4">
            <p className="text-[13px] font-bold text-[#0b2321]">المدفوعات</p>
            <div className="mt-3 flex items-center justify-between">
              <span className="text-[12px] text-[#66736d]">الإجمالي</span>
              <span className="text-[15px] font-bold text-[#0b2321]">{money(appointment.amountMinor)}</span>
            </div>
            <div className="mt-2 flex items-center justify-between">
              <span className="text-[12px] text-[#66736d]">المدفوع</span>
              <span className="text-[13px] font-semibold text-[#0e8a74]">{money(appointment.paidMinor)}</span>
            </div>
            {appointment.amountMinor - appointment.paidMinor > 0 ? (
              <div className="mt-2 flex items-center justify-between rounded-lg bg-[#fbf1dd] px-2.5 py-1.5">
                <span className="text-[11.5px] font-semibold text-[#8d6414]">المستحق</span>
                <span className="text-[13px] font-bold text-[#8d6414]">{money(appointment.amountMinor - appointment.paidMinor)}</span>
              </div>
            ) : null}
          </div>

          <div>
            <p className="mb-3 text-[13px] font-bold text-[#0b2321]">سجل الحالة</p>
            <div className="space-y-3">
              {history.map((entry, index) => {
                const Icon = entry.icon;
                return (
                  <div key={entry.status} className="flex items-start gap-3">
                    <div className="flex flex-col items-center">
                      <span className="grid size-7 place-items-center rounded-full bg-[#eef6f2] text-[#0e5e57]">
                        <Icon size={13} />
                      </span>
                      {index < history.length - 1 ? <span className="mt-1 h-5 w-px bg-[#e6ebe6]" /> : null}
                    </div>
                    <div className="pb-1">
                      <p className="text-[12px] font-bold text-[#26332e]">{entry.status}</p>
                      <p className="text-[10.5px] text-[#8b9690]">{entry.time}</p>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>

          <div className="rounded-2xl border border-[#eef2ee] p-4 text-[11.5px] leading-5 text-[#77837d]">
            <p className="mb-1 font-bold text-[#26332e]">ملاحظة</p>
            الحالة والملف الطبي منفصلان: موظف الاستقبال يرى بيانات الحضور والدفع فقط، ولا يصل إلى
            التشخيص أو الملاحظات السريرية.
          </div>
        </div>

        <div className="border-t border-[#eef2ee] p-4">
          {readOnly ? (
            <p className="rounded-xl bg-[#f0f5f1] px-3 py-2 text-center text-[11.5px] font-semibold text-[#66736d]">
              هذا الدور يقرأ الموعد فقط — لا صلاحية لتعديل الحالة.
            </p>
          ) : (
            <div className="grid grid-cols-2 gap-2">
              <button type="button" onClick={() => onAction("إعادة الجدولة")} className="btn btn-ghost">
                <Pencil size={15} /> إعادة جدولة
              </button>
              <button type="button" onClick={() => onAction("إلغاء الموعد")} className="btn btn-danger">
                <X size={15} /> إلغاء
              </button>
            </div>
          )}
        </div>
      </aside>
    </div>
  );
}
