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
import Link from "next/link";
import { useMemo, useState } from "react";
import { Avatar, PageHeader, StatusBadge, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { branchName, useSession } from "@/components/session";
import { TODAY_LABEL } from "@/lib/data";
import { canCollect } from "@/lib/permissions";
import { money, time12 } from "@/lib/format";
import type { AppointmentStatus } from "@/lib/types";
import { transition, useTodayVisits, type Visit } from "@/lib/visits";

const FILTERS: { id: "all" | AppointmentStatus; label: string }[] = [
  { id: "all", label: "الكل" },
  { id: "confirmed", label: "مؤكد" },
  { id: "checked_in", label: "في الانتظار" },
  { id: "in_progress", label: "في العيادة" },
  { id: "completed", label: "مكتمل" },
  { id: "pending_approval", label: "بانتظار الموافقة" },
];

export default function DeskPage() {
  const { profile, branchId, providerId, providerName } = useSession();
  const { toast } = useToast();
  const [filter, setFilter] = useState<"all" | AppointmentStatus>("all");
  const [query, setQuery] = useState("");
  const [collecting, setCollecting] = useState<string | null>(null);
  const [method, setMethod] = useState<"cash" | "visa" | "wallet" | "instapay">("cash");

  const { visits, state: visitsState, reload: reloadVisits } = useTodayVisits(providerId);

  // The desk works one branch at a time: the API narrows a member's branch-scoped grant
  // to the branch they may act in, and this keeps the list to that branch's day.
  const scoped = useMemo(
    () =>
      (branchId === "" ? visits : visits.filter((item) => item.branchId === branchId)).sort((a, b) =>
        a.time.localeCompare(b.time),
      ),
    [visits, branchId],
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
    const haystack = `${item.patientName} ${item.ref} ${item.patientPhone}`;
    const needle = query.trim();

    return needle === "" || haystack.includes(needle);
  });

  const waitingNow = scoped.filter((item) => item.status === "checked_in" || item.status === "in_progress");
  const approvals = scoped.filter((item) => item.status === "pending_approval");

  const [busyVisit, setBusyVisit] = useState<string | null>(null);

  // The desk moves a visit only when the API says it moved. Arriving a patient is the
  // desk's own work; starting and finishing belong to the visit's doctor, so a refusal
  // here is the server's rule, not a broken screen.
  const move = async (item: Visit, action: "check-in" | "start" | "complete") => {
    if (providerId === null) return;

    setBusyVisit(item.id);
    const answer = await transition(providerId, item.id, action);
    setBusyVisit(null);

    if (!answer.ok) {
      toast(
        "لم تُسجَّل الخطوة",
        answer.message ??
          (answer.status === 403 ? "هذا الإجراء ليس من صلاحيتك على هذه الزيارة." : "رفض الخادم الانتقال."),
        "warning",
      );

      return;
    }

    toast(
      action === "check-in" ? "تم تسجيل الحضور" : action === "start" ? "بدأت الزيارة" : "اكتملت الزيارة",
      `${item.patientName} · ${item.ref} · ${time12(item.time)}`,
    );
    reloadVisits();
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="مكتب الاستقبال"
        title={`طابور ${scoped[0]?.branchName ?? (branchId === "" ? "الفرع" : branchName(branchId))}`}
        subtitle={`${TODAY_LABEL} · ${scoped.length} موعدًا في هذا الفرع · ${counts.waiting} في الانتظار`}
        actions={
          <>
            <button type="button" onClick={() => window.print()} className="btn btn-ghost">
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
              const due = item.dueMinor;
              return (
                <div
                  key={item.id}
                  className="flex flex-wrap items-center gap-3 rounded-xl border border-transparent px-2 py-2.5 transition hover:border-[#e6ebe6] hover:bg-[#fafcf9] xl:flex-nowrap"
                >
                  <div className="hidden w-[58px] shrink-0 border-e border-[#eef2ee] pe-2 text-center sm:block">
                    <p className="text-[12.5px] font-bold text-[#0b2321]">{time12(item.time)}</p>
                    <p className="text-[10px] text-[#9aa59f]">{item.duration} د</p>
                  </div>
                  <Avatar name={item.patientName} size={36} />
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5">
                      <p className="truncate text-[13px] font-bold text-[#1d2b27]">{item.patientName}</p>
                      <span className="text-[10px] text-[#9aa59f] sm:hidden">{time12(item.time)}</span>
                      <span className="sm:hidden"><StatusBadge status={item.status} /></span>
                    </div>
                    <p className="mt-0.5 truncate text-[11px] text-[#77837d]">
                      {item.serviceName} · {item.doctorName}
                    </p>
                    <p className={`mt-0.5 text-[10.5px] font-bold sm:hidden ${due > 0 ? "text-[#b8791a]" : "text-[#0e8a74]"}`}>
                      {due > 0 ? `مستحق ${money(due)}` : "لا مستحق"}
                    </p>
                  </div>
                  <span className="hidden sm:block"><StatusBadge status={item.status} /></span>
                  <div className="hidden w-[70px] text-end sm:block">
                    {due > 0 ? (
                      <span className="text-[11px] font-bold text-[#b8791a]">{money(due)}</span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-[10.5px] font-semibold text-[#0e8a74]">
                        <Check size={11} strokeWidth={3} /> لا مستحق
                      </span>
                    )}
                  </div>
                  <div className="flex w-full flex-wrap items-center gap-1.5 sm:w-auto">
                    {item.status === "confirmed" ? (
                      <button type="button" onClick={() => void move(item, "check-in")} disabled={busyVisit === item.id} className="btn btn-soft btn-sm">
                        <UserCheck size={14} /> حضور
                      </button>
                    ) : null}
                    {item.status === "checked_in" ? (
                      <>
                        <button type="button" onClick={() => void move(item, "start")} disabled={busyVisit === item.id} className="btn btn-primary btn-sm">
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
                      <button type="button" onClick={() => void move(item, "complete")} disabled={busyVisit === item.id} className="btn btn-soft btn-sm">
                        <Check size={14} /> إنهاء
                      </button>
                    ) : null}
                    {item.status === "pending_approval" ? (
                      <span className="text-[10.5px] leading-4 text-[#8b9690]">صف قديم — يحتاج مراجعة</span>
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
                return (
                  <div key={item.id} className="rounded-xl border border-[#eef2ee] p-3">
                    <div className="flex items-center gap-2.5">
                      <Avatar name={item.patientName} size={34} />
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-[12.5px] font-bold text-[#26332e]">{item.patientName}</p>
                        <p className="truncate text-[10.5px] text-[#8b9690]">
                          {item.doctorName} · {time12(item.time)}
                        </p>
                      </div>
                      <StatusBadge status={item.status} />
                    </div>
                    {item.status === "checked_in" ? (
                      <div className="mt-2.5 flex gap-1.5">
                        <button type="button" onClick={() => void move(item, "start")} disabled={busyVisit === item.id} className="btn btn-primary btn-sm flex-1">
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
                {approvals.map((item) => (
                  <div key={item.id} className="rounded-xl border border-[#fbf1dd] bg-[#fffdf8] p-3">
                    <div className="flex items-center gap-2.5">
                      <Avatar name={item.patientName} size={32} />
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-[12.5px] font-bold text-[#26332e]">{item.patientName}</p>
                        <p className="truncate text-[10.5px] text-[#8b9690]">{item.doctorName} · {time12(item.time)}</p>
                      </div>
                      <span className="text-[11px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                    </div>
                    <p className="mt-2 text-[10.5px] leading-4 text-[#8b9690]">
                      الموافقة اليدوية لم تعد في المنتج: هذه الصفوف قديمة وتحتاج مراجعة من الاستقبال.
                    </p>
                  </div>
                ))}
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
              <Stethoscope size={13} /> {providerName ?? "المركز"}
            </div>
          </section>
        </div>
      </div>

      {collecting ? (
        <CollectSheet appointment={scoped.find((item) => item.id === collecting)!} onClose={() => setCollecting(null)} />
      ) : null}
    </div>
  );
}

/**
 * What the visit still owes. Recording the payment is the finance screen's work - it
 * owns the ledger - so this sheet stops at the number and says where money is recorded.
 */
function CollectSheet({ appointment, onClose }: { appointment: Visit; onClose: () => void }) {
  const due = appointment.dueMinor;
  return (
    <div className="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-6">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/45 backdrop-blur-[2px]" onClick={onClose} />
      <div className="relative z-10 w-full max-w-[460px] rounded-t-[26px] bg-white p-6 sm:rounded-[26px] sm:p-7">
        <p className="section-label">تحصيل دفعة</p>
        <h2 className="mt-1 text-[19px] font-bold text-[#0b2321]">{appointment.patientName}</h2>
        <p className="mt-1 text-[12px] text-[#77837d]">
          {appointment.doctorName} · {time12(appointment.time)} · {appointment.ref}
        </p>
        <div className="mt-4 rounded-2xl bg-[#f5f8f5] p-4">
          <div className="flex items-center justify-between">
            <span className="text-[12px] text-[#66736d]">المستحق</span>
            <span className="text-[24px] font-bold text-[#0b2321]">{money(due)}</span>
          </div>
        </div>
        <div className="mt-4 rounded-xl border border-[#f2e3c8] bg-[#fdf8ee] p-3 text-[11.5px] leading-5 text-[#8a6a1f]">
          تسجيل الدفعة من شاشة المالية، وهي التي تملك دفتر الحسابات. هذه النافذة تعرض المستحق فقط ولا تُسجّل شيئًا.
        </div>
        <div className="mt-5 flex gap-2.5">
          <button type="button" onClick={onClose} className="btn btn-ghost flex-1">
            إغلاق
          </button>
          <Link href="/app/finance" className="btn btn-primary flex-1">
            الذهاب إلى المالية
          </Link>
        </div>
      </div>
    </div>
  );
}
