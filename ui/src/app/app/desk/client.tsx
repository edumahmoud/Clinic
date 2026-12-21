"use client";

import {
  CalendarClock,
  CalendarPlus,
  Check,
  CircleDollarSign,
  Clock3,
  DoorOpen,
  FileText,
  Printer,
  Search,
  Stethoscope,
  UserCheck,
  X,
} from "lucide-react";
import { useMemo, useState } from "react";
import { Avatar, PageHeader, StatusBadge, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { branchName, useSession } from "@/components/session";
import { appointments, branches, doctors, patients, services, TODAY_LABEL } from "@/lib/data";
import { canCollect } from "@/lib/permissions";
import { money, time12 } from "@/lib/format";
import type { AppointmentStatus } from "@/lib/types";

const FILTERS: { id: "all" | AppointmentStatus; label: string }[] = [
  { id: "all", label: "الكل" },
  { id: "confirmed", label: "مؤكد" },
  { id: "checked_in", label: "في الانتظار" },
  { id: "in_progress", label: "في العيادة" },
  { id: "completed", label: "مكتمل" },
  { id: "pending_approval", label: "بانتظار الموافقة" },
];

export default function DeskPage() {
  const { profile, branchId } = useSession();
  const { toast } = useToast();
  const [filter, setFilter] = useState<"all" | AppointmentStatus>("all");
  const [query, setQuery] = useState("");
  const [collecting, setCollecting] = useState<string | null>(null);
  const [method, setMethod] = useState<"cash" | "visa" | "wallet" | "instapay">("cash");

  const scoped = useMemo(
    () =>
      appointments
        .filter((item) => item.branchId === branchId)
        .sort((a, b) => a.time.localeCompare(b.time)),
    [branchId]
  );

  if (!profile) return null;

  const counts = {
    waiting: scoped.filter((item) => item.status === "checked_in").length,
    active: scoped.filter((item) => item.status === "in_progress").length,
    done: scoped.filter((item) => item.status === "completed").length,
    approvals: scoped.filter((item) => item.status === "pending_approval").length,
  };

  const filtered = scoped.filter((item) => {
    if (filter !== "all" && item.status !== filter) return false;
    const patient = patients.find((entry) => entry.id === item.patientId);
    const haystack = `${patient?.name ?? ""} ${item.ref} ${item.phone}`;
    return haystack.includes(query.trim());
  });

  const waitingNow = scoped.filter((item) => item.status === "checked_in" || item.status === "in_progress");
  const approvals = scoped.filter((item) => item.status === "pending_approval");

  const act = (item: (typeof appointments)[number], action: string) => {
    const patient = patients.find((entry) => entry.id === item.patientId);
    const messages: Record<string, string> = {
      arrive: "تم تسجيل الحضور",
      start: "بدأت الزيارة",
      finish: "اكتملت الزيارة",
      approve: "تمت الموافقة على الموعد",
      reject: "تم رفض الموعد",
      reschedule: "أُرسل طلب إعادة الجدولة",
    };
    toast(messages[action] ?? "تم تنفيذ الإجراء", `${patient?.name} · ${item.ref} · ${time12(item.time)}`);
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="مكتب الاستقبال"
        title={`طابور ${branchName(branchId)}`}
        subtitle={`${TODAY_LABEL} · ${scoped.length} موعدًا في هذا الفرع · ${counts.waiting} في الانتظار`}
        actions={
          <>
            <button type="button" onClick={() => toast("قائمة اليوم جاهزة للطباعة", "تنسيق A4 — أسماء وأوقات اليوم.")} className="btn btn-ghost">
              <Printer size={16} /> طباعة
            </button>
            <button type="button" onClick={() => toast("فتح نموذج الحجز", "حجز موعد لل مريض من الاستقبال.", "info")} className="btn btn-primary">
              <CalendarPlus size={16} /> موعد جديد
            </button>
          </>
        }
      />

      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        {[
          { label: "في الانتظار", value: counts.waiting, icon: Clock3, tone: "#6656c9", bg: "#f2effb" },
          { label: "في العيادة", value: counts.active, icon: Stethoscope, tone: "#dd6a56", bg: "#fcece8" },
          { label: "مكتمل", value: counts.done, icon: Check, tone: "#0e8a74", bg: "#eaf6f3" },
          { label: "بانتظار الموافقة", value: counts.approvals, icon: CalendarClock, tone: "#c98a24", bg: "#fbf1dd" },
        ].map((item) => {
          const Icon = item.icon;
          return (
            <div key={item.label} className="panel flex items-center gap-3 p-4">
              <span className="grid size-11 place-items-center rounded-2xl" style={{ background: item.bg, color: item.tone }}>
                <Icon size={19} />
              </span>
              <div>
                <p className="text-[22px] font-bold leading-none text-[#0b2321]">{item.value}</p>
                <p className="mt-1 text-[11.5px] font-semibold text-[#77837d]">{item.label}</p>
              </div>
            </div>
          );
        })}
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-12">
        <section className="panel p-5 xl:col-span-8">
          <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2">
              <h2 className="text-[16.5px] font-bold text-[#0b2321]">قائمة اليوم</h2>
              <span className="chip chip-gray">{filtered.length}</span>
            </div>
            <div className="relative">
              <Search size={16} className="absolute right-3 top-1/2 -translate-y-1/2 text-[#9aa59f]" />
              <input
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder="ابحث عن مريض…"
                className="input search-input h-9 w-[220px] text-[12px]"
              />
            </div>
          </div>

          <Tabs
            tabs={FILTERS.map((item) => ({
              id: item.id,
              label: item.label,
              count: item.id === "all" ? scoped.length : scoped.filter((entry) => entry.status === item.id).length,
            }))}
            value={filter}
            onChange={(id) => setFilter(id as "all" | AppointmentStatus)}
          />

          <div className="mt-3 space-y-1.5">
            {filtered.map((item) => {
              const patient = patients.find((entry) => entry.id === item.patientId);
              const doctor = doctors.find((entry) => entry.id === item.doctorId);
              const service = services.find((entry) => entry.id === item.serviceId);
              const due = item.amountMinor - item.paidMinor;
              return (
                <div
                  key={item.id}
                  className="flex flex-wrap items-center gap-3 rounded-xl border border-transparent px-2 py-2.5 transition hover:border-[#e6ebe6] hover:bg-[#fafcf9] xl:flex-nowrap"
                >
                  <div className="hidden w-[58px] shrink-0 border-e border-[#eef2ee] pe-2 text-center sm:block">
                    <p className="text-[12.5px] font-bold text-[#0b2321]">{time12(item.time)}</p>
                    <p className="text-[10px] text-[#9aa59f]">{item.duration} د</p>
                  </div>
                  <Avatar name={patient?.name ?? ""} color={doctor?.color} size={36} />
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5">
                      <p className="truncate text-[13px] font-bold text-[#1d2b27]">{patient?.name}</p>
                      {item.mode === "approval" ? <span className="chip chip-violet">موافقة</span> : null}
                      <span className="text-[10px] text-[#9aa59f] sm:hidden">{time12(item.time)}</span>
                      <span className="sm:hidden"><StatusBadge status={item.status} /></span>
                    </div>
                    <p className="mt-0.5 truncate text-[11px] text-[#77837d]">
                      {service?.name} · {doctor?.name}
                    </p>
                    <p className={`mt-0.5 text-[10.5px] font-bold sm:hidden ${due > 0 ? "text-[#b8791a]" : "text-[#0e8a74]"}`}>
                      {due > 0 ? `مستحق ${money(due)}` : "مدفوع بالكامل"}
                    </p>
                  </div>
                  <span className="hidden sm:block"><StatusBadge status={item.status} /></span>
                  <div className="hidden w-[70px] text-end sm:block">
                    {due > 0 ? (
                      <span className="text-[11px] font-bold text-[#b8791a]">{money(due)}</span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-[10.5px] font-semibold text-[#0e8a74]">
                        <Check size={11} strokeWidth={3} /> مدفوع
                      </span>
                    )}
                  </div>
                  <div className="flex w-full items-center justify-end gap-1.5 sm:w-auto sm:justify-start">
                    {item.status === "confirmed" ? (
                      <button type="button" onClick={() => act(item, "arrive")} className="btn btn-soft btn-sm">
                        <UserCheck size={14} /> حضور
                      </button>
                    ) : null}
                    {item.status === "checked_in" ? (
                      <>
                        <button type="button" onClick={() => act(item, "start")} className="btn btn-primary btn-sm">
                          <Stethoscope size={14} /> بدء
                        </button>
                        {canCollect(profile) && due > 0 ? (
                          <button type="button" onClick={() => setCollecting(item.id)} className="btn btn-ghost btn-sm">
                            <CircleDollarSign size={14} /> تحصيل
                          </button>
                        ) : null}
                      </>
                    ) : null}
                    {item.status === "in_progress" ? (
                      <button type="button" onClick={() => act(item, "finish")} className="btn btn-soft btn-sm">
                        <Check size={14} /> إنهاء
                      </button>
                    ) : null}
                    {item.status === "pending_approval" ? (
                      <div className="flex gap-1">
                        <button type="button" onClick={() => act(item, "approve")} className="btn btn-primary btn-sm">
                          موافقة
                        </button>
                        <button type="button" onClick={() => act(item, "reject")} className="btn btn-ghost btn-sm px-2">
                          <X size={14} />
                        </button>
                      </div>
                    ) : null}
                    {item.status === "completed" ? (
                      <button type="button" onClick={() => toast("إيصال جاهز", `${item.ref} · ${money(item.amountMinor)}`, "info")} className="btn btn-ghost btn-sm">
                        <FileText size={14} /> إيصال
                      </button>
                    ) : null}
                    {item.status === "no_show" ? (
                      <button type="button" onClick={() => act(item, "reschedule")} className="btn btn-ghost btn-sm">
                        إعادة جدولة
                      </button>
                    ) : null}
                  </div>
                </div>
              );
            })}
            {filtered.length === 0 ? (
              <p className="py-10 text-center text-[13px] text-[#8b9690]">لا مواعيد مطابقة لهذا العرض.</p>
            ) : null}
          </div>
        </section>

        <div className="flex flex-col gap-4 xl:col-span-4">
          <section className="panel p-5">
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-[16.5px] font-bold text-[#0b2321]">الانتظار الآن</h2>
              <ToneBadge tone="violet">{waitingNow.length}</ToneBadge>
            </div>
            <div className="space-y-2">
              {waitingNow.map((item) => {
                const patient = patients.find((entry) => entry.id === item.patientId);
                const doctor = doctors.find((entry) => entry.id === item.doctorId);
                return (
                  <div key={item.id} className="rounded-xl border border-[#eef2ee] p-3">
                    <div className="flex items-center gap-2.5">
                      <Avatar name={patient?.name ?? ""} color={doctor?.color} size={34} />
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-[12.5px] font-bold text-[#26332e]">{patient?.name}</p>
                        <p className="truncate text-[10.5px] text-[#8b9690]">
                          {doctor?.name} · {time12(item.time)}
                        </p>
                      </div>
                      <StatusBadge status={item.status} />
                    </div>
                    {item.status === "checked_in" ? (
                      <div className="mt-2.5 flex gap-1.5">
                        <button type="button" onClick={() => act(item, "start")} className="btn btn-primary btn-sm flex-1">
                          <Stethoscope size={14} /> بدء الزيارة
                        </button>
                        {canCollect(profile) ? (
                          <button type="button" onClick={() => setCollecting(item.id)} className="btn btn-ghost btn-sm px-2">
                            <CircleDollarSign size={14} />
                          </button>
                        ) : null}
                      </div>
                    ) : (
                      <div className="mt-2.5 flex items-center gap-1.5 text-[10.5px] text-[#b8791a]">
                        <Clock3 size={12} /> الزيارة جارية الآن
                      </div>
                    )}
                  </div>
                );
              })}
              {waitingNow.length === 0 ? (
                <div className="flex flex-col items-center py-6 text-center">
                  <DoorOpen size={26} className="text-[#c9d8d0]" />
                  <p className="mt-2 text-[12px] font-semibold text-[#66736d]">لا أحد في الانتظار</p>
                </div>
              ) : null}
            </div>
          </section>

          {approvals.length > 0 ? (
            <section className="panel p-5">
              <div className="mb-3 flex items-center justify-between">
                <h2 className="text-[16.5px] font-bold text-[#0b2321]">طلبات الموافقة</h2>
                <ToneBadge tone="amber">{approvals.length}</ToneBadge>
              </div>
              <div className="space-y-2">
                {approvals.map((item) => {
                  const patient = patients.find((entry) => entry.id === item.patientId);
                  const doctor = doctors.find((entry) => entry.id === item.doctorId);
                  return (
                    <div key={item.id} className="rounded-xl border border-[#fbf1dd] bg-[#fffdf8] p-3">
                      <div className="flex items-center gap-2.5">
                        <Avatar name={patient?.name ?? ""} color={doctor?.color} size={32} />
                        <div className="min-w-0 flex-1">
                          <p className="truncate text-[12.5px] font-bold text-[#26332e]">{patient?.name}</p>
                          <p className="truncate text-[10.5px] text-[#8b9690]">{doctor?.name} · {time12(item.time)}</p>
                        </div>
                        <span className="text-[11px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                      </div>
                      <div className="mt-2 flex gap-1.5">
                        <button type="button" onClick={() => act(item, "approve")} className="btn btn-primary btn-sm flex-1">
                          موافقة
                        </button>
                        <button type="button" onClick={() => act(item, "reject")} className="btn btn-ghost btn-sm flex-1">
                          رفض
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </section>
          ) : null}

          <section className="panel p-5">
            <h2 className="mb-2 text-[16.5px] font-bold text-[#0b2321]">ملاحظة اليوم</h2>
            <p className="text-[11.5px] leading-5 text-[#77837d]">
              الفحص قبل بدء الزيارة إلزامي (G-06): لا تبدأ زيارة قبل تحصيل قيمتها. الأزرار متاحة فقط لمن
              يملك صلاحية العمليات.
            </p>
            <div className="mt-3 flex items-center gap-2 rounded-xl bg-[#f0f6f2] px-3 py-2 text-[11px] font-semibold text-[#0e5e57]">
              <Stethoscope size={13} /> {branches.find((branch) => branch.id === branchId)?.name}
            </div>
          </section>
        </div>
      </div>

      {collecting ? (
        <CollectSheet
          appointment={appointments.find((item) => item.id === collecting)!}
          method={method}
          setMethod={setMethod}
          onClose={() => setCollecting(null)}
          onConfirm={() => {
            const item = appointments.find((entry) => entry.id === collecting);
            toast("تم تسجيل الدفعة", `${money((item?.amountMinor ?? 0) - (item?.paidMinor ?? 0))} · إيصال RCP-1048`);
            setCollecting(null);
          }}
        />
      ) : null}
    </div>
  );
}

function CollectSheet({
  appointment,
  method,
  setMethod,
  onClose,
  onConfirm,
}: {
  appointment: (typeof appointments)[number];
  method: "cash" | "visa" | "wallet" | "instapay";
  setMethod: (method: "cash" | "visa" | "wallet" | "instapay") => void;
  onClose: () => void;
  onConfirm: () => void;
}) {
  const patient = patients.find((entry) => entry.id === appointment.patientId);
  const doctor = doctors.find((entry) => entry.id === appointment.doctorId);
  const due = appointment.amountMinor - appointment.paidMinor;
  const methods = [
    { id: "cash" as const, label: "نقدي" },
    { id: "visa" as const, label: "بطاقة" },
    { id: "wallet" as const, label: "محفظة" },
    { id: "instapay" as const, label: "إنستا باي" },
  ];
  return (
    <div className="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-6">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/45 backdrop-blur-[2px]" onClick={onClose} />
      <div className="relative z-10 w-full max-w-[460px] rounded-t-[26px] bg-white p-6 sm:rounded-[26px] sm:p-7">
        <p className="section-label">تحصيل دفعة</p>
        <h2 className="mt-1 text-[19px] font-bold text-[#0b2321]">{patient?.name}</h2>
        <p className="mt-1 text-[12px] text-[#77837d]">
          {doctor?.name} · {time12(appointment.time)} · {appointment.ref}
        </p>
        <div className="mt-4 rounded-2xl bg-[#f5f8f5] p-4">
          <div className="flex items-center justify-between">
            <span className="text-[12px] text-[#66736d]">المستحق</span>
            <span className="text-[24px] font-bold text-[#0b2321]">{money(due)}</span>
          </div>
        </div>
        <div className="mt-4 grid grid-cols-4 gap-2">
          {methods.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => setMethod(item.id)}
              className={`rounded-xl border py-2.5 text-[11.5px] font-semibold transition ${
                method === item.id ? "border-[#0e5e57] bg-[#eef7f3] text-[#0b5b52]" : "border-[#e6ebe6] text-[#66736d]"
              }`}
            >
              {item.label}
            </button>
          ))}
        </div>
        <div className="mt-5 flex gap-2.5">
          <button type="button" onClick={onClose} className="btn btn-ghost flex-1">
            إلغاء
          </button>
          <button type="button" onClick={onConfirm} className="btn btn-primary flex-1">
            تأكيد التحصيل
          </button>
        </div>
      </div>
    </div>
  );
}
