"use client";

import {
  Activity,
  ArrowUpLeft,
  CalendarCheck,
  CalendarDays,
  CalendarPlus,
  Check,
  ChevronLeft,
  CircleDollarSign,
  ClipboardPlus,
  Clock3,
  FileHeart,
  Hospital,
  IndianRupee,
  Landmark,
  LayoutList,
  Receipt,
  Stethoscope,
  TrendingUp,
  UserCheck,
  Users,
  Wallet,
} from "lucide-react";
import { useMemo, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Avatar, PageHeader, Progress, StatusBadge, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { MiniSpark, RevenueAreaChart, StatusDonut, WeekBars } from "@/components/charts";
import { useSession, branchName } from "@/components/session";
import {
  appointments,
  audit,
  branches,
  doctors,
  medicalRecords,
  notifications,
  patients,
  payments,
  provider,
  services,
  team,
  TODAY_LABEL,
} from "@/lib/data";
import { canCapability, canCollect, canManageStaff } from "@/lib/permissions";
import { end12, money, number, percent, time12 } from "@/lib/format";
import type { Appointment, AppointmentStatus } from "@/lib/types";

export default function DashboardPage() {
  const { profile, branchId } = useSession();
  const { toast } = useToast();
  const router = useRouter();
  const [collecting, setCollecting] = useState<Appointment | null>(null);
  const [method, setMethod] = useState<"cash" | "visa" | "wallet" | "instapay">("cash");

  const isDoctor = profile?.roles.includes("doctor") ?? false;
  const isAccountant = profile?.roles.includes("accountant") ?? false;
  const isBooking = profile?.roles.includes("booking_employee") ?? false;
  const supervisor = profile?.roles.includes("provider_supervisor") ?? false;

  const scoped = useMemo(() => {
    if (isDoctor) return appointments.filter((item) => item.doctorId === "dr-sara");
    if (isBooking) return appointments.filter((item) => item.branchId === branchId);
    return appointments;
  }, [isDoctor, isBooking, branchId]);

  if (!profile) return null;

  const waiting = scoped.filter((item) => item.status === "checked_in").length;
  const inProgress = scoped.filter((item) => item.status === "in_progress").length;
  const completed = scoped.filter((item) => item.status === "completed").length;
  const revenue = scoped.reduce((sum, item) => sum + item.paidMinor, 0);
  const pendingAmount = scoped.reduce((sum, item) => sum + (item.amountMinor - item.paidMinor), 0);
  const attendance = scoped.length ? ((scoped.length - scoped.filter((item) => item.status === "no_show").length) / scoped.length) * 100 : 0;
  const approvals = scoped.filter((item) => item.status === "pending_approval");
  const paidCount = scoped.filter((item) => item.paidMinor >= item.amountMinor && item.amountMinor > 0).length;

  const showOps = canCapability(profile, "operations") || supervisor;
  const showClinical = canCapability(profile, "clinical") || supervisor;
  const showMoney = canCapability(profile, "finance") || canCapability(profile, "reports") || supervisor;
  const showVisitStats = showOps || showClinical;
  const extraClinical = showClinical && !showMoney;
  const extraCollect = canCollect(profile) && !showMoney;
  const accountantExtras = isAccountant ? 2 : 0;
  const kpiCount =
    (showVisitStats ? 2 : 0) +
    (showMoney ? 2 : 0) +
    (showOps && !showMoney ? 1 : 0) +
    (extraClinical ? 1 : 0) +
    (extraCollect ? 1 : 0) +
    accountantExtras;
  const kpiCols = kpiCount <= 2 ? "xl:grid-cols-2" : kpiCount === 3 ? "xl:grid-cols-3" : "xl:grid-cols-4";

  const statusData = (["confirmed", "checked_in", "in_progress", "completed", "pending_approval", "no_show"] as AppointmentStatus[])
    .map((status) => ({ status, count: scoped.filter((item) => item.status === status).length }))
    .filter((entry) => entry.count > 0);

  const timeline = [...scoped].sort((a, b) => a.time.localeCompare(b.time)).slice(0, 10);

  const quickActions = [
    showOps && !profile.readOnly
      ? { key: "book", label: "موعد جديد", hint: "حجز لل مريض", icon: CalendarPlus, tone: "#0e5e57" }
      : null,
    showClinical && !profile.readOnly
      ? { key: "record", label: "سجل طبي", hint: "زيارة جديدة", icon: FileHeart, tone: "#dd6a56" }
      : null,
    isDoctor
      ? { key: "patients", label: "مرضاي", hint: "الملفات", icon: Users, tone: "#0e8a74" }
      : null,
    isDoctor
      ? { key: "schedule", label: "جدولي", hint: "الأسبوع", icon: CalendarDays, tone: "#3a7fc1" }
      : null,
    isDoctor
      ? { key: "appointments", label: "مواعيدي", hint: "اليوم", icon: CalendarCheck, tone: "#c98a24" }
      : null,
    canCollect(profile)
      ? { key: "collect", label: "تحصيل", hint: "دفعة نقدي", icon: CircleDollarSign, tone: "#0e8a74" }
      : null,
    showMoney
      ? { key: "report", label: "تقرير", hint: "تصدير PDF", icon: Receipt, tone: "#3a7fc1" }
      : null,
    isAccountant
      ? { key: "receivables", label: "المستحقات", hint: "غير محصّلة", icon: Landmark, tone: "#c98a24" }
      : null,
    isAccountant
      ? { key: "receipts", label: "الإيصالات", hint: "اليوم", icon: Receipt, tone: "#0e8a74" }
      : null,
    canManageStaff(profile)
      ? { key: "team", label: "عضو جديد", hint: "دعوة", icon: Users, tone: "#6656c9" }
      : null,
  ].filter(Boolean) as { key: string; label: string; hint: string; icon: typeof CalendarPlus; tone: string }[];

  const runQuick = (key: string) => {
    if (key === "record") {
      router.push("/app/records");
      return;
    }
    if (key === "patients") {
      router.push("/app/patients");
      return;
    }
    if (key === "schedule") {
      router.push("/app/schedule");
      return;
    }
    if (key === "appointments") {
      router.push("/app/appointments");
      return;
    }
    if (key === "report") {
      router.push("/app/reports");
      return;
    }
    if (key === "receivables" || key === "receipts") {
      router.push("/app/finance");
      return;
    }
    if (key === "collect") {
      const due = scoped.find((item) => item.amountMinor - item.paidMinor > 0);
      if (due) setCollecting(due);
      else toast("لا توجد مستحقات", "كل مدفوعات اليوم محصّلة.", "info");
      return;
    }
    const labels: Record<string, string> = {
      book: "نموذج حجز جديد",
      record: "فتح السجل الطبي",
      report: "تقرير الإيرادات",
      team: "دعوة عضو جديد",
    };
    toast(labels[key] ?? "إجراء سريع", "سيُفتح النموذج في الإصدار المتصل بالخادم.", "info");
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow={`${provider.name} · ${isDoctor ? "عيادتك" : isBooking ? branchName(branchId) : "نظرة عامة"}`}
        title={
          isAccountant
            ? "الأرقام تحكي يوم المركز"
            : isDoctor
              ? "يومك في العيادة"
              : `صباح الخير، ${profile.name.split(" ")[0]}`
        }
        subtitle={
          isAccountant
            ? "دفتر اليوم، التحصيلات، والمستحقات — بلا أي إجراء على الأموال."
            : isDoctor
              ? "مرضاك، سجلاتك، ومواعيدك لليوم."
              : `${TODAY_LABEL} · ${scoped.length} موعدًا اليوم، ${waiting} في الانتظار.`
        }
        actions={
          <>
            {showMoney ? (
              <Link href="/app/reports" className="btn btn-ghost">
                <Receipt size={16} /> التقارير
              </Link>
            ) : null}
            {showOps && !profile.readOnly ? (
              <button type="button" onClick={() => runQuick("book")} className="btn btn-primary">
                <CalendarPlus size={17} /> موعد جديد
              </button>
            ) : null}
          </>
        }
      />

      {profile.readOnly ? (
        <div className="mb-5 rounded-2xl border border-[#dce6f7] bg-[#f2f6fd] px-4 py-3 text-[13px] font-semibold text-[#2b5c8a]">
          وصول قراءة فقط: يمكنك مراجعة الأرقام والتقارير، لكن أزرار التنفيذ معطّلة لهذا الدور.
        </div>
      ) : null}

      {/* KPI row */}
      <div className={`grid grid-cols-2 gap-3 ${kpiCols}`}>
        {showVisitStats ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">{isDoctor ? "مرضاك اليوم" : "مواعيد اليوم"}</p>
                <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] sm:text-[32px] text-[#0b2321]">{number(scoped.length)}</p>
                <p className="mt-2 flex items-center gap-1.5 text-[11.5px] text-[#77837d]">
                  <span className="rounded-md bg-[#eef6f2] px-1.5 py-0.5 font-bold text-[#0e8a74]">+3</span>
                  عن أمس
                </p>
              </div>
              <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
                <CalendarPlus size={20} />
              </span>
            </div>
            <div className="mt-4 flex gap-2">
              <MiniSpark values={[4, 7, 5, 9, 6, 8, 7, 9]} color="#0e5e57" width={120} />
              <span className="hidden self-end text-[10.5px] text-[#9aa59f] sm:inline">آخر 7 أيام</span>
            </div>
          </div>
        ) : null}

        {showVisitStats ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">في الانتظار الآن</p>
                <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] sm:text-[32px] text-[#0b2321]">{number(waiting)}</p>
                <p className="mt-2 text-[11.5px] text-[#77837d]">{inProgress} في العيادة · {completed} مكتمل</p>
              </div>
              <span className="grid size-11 place-items-center rounded-2xl bg-[#f2effb] text-[#6656c9]">
                <Clock3 size={20} />
              </span>
            </div>
            <div className="mt-4 flex items-center gap-2">
              <Progress value={(waiting / Math.max(1, scoped.length)) * 100} tone="violet" height={6} />
              <span className="text-[10.5px] font-semibold text-[#6656c9]">{percent((waiting / Math.max(1, scoped.length)) * 100)}</span>
            </div>
          </div>
        ) : null}

        {showMoney ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">إيراد اليوم</p>
                <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none tracking-[-0.02em] sm:text-[32px] text-[#0b2321]">{money(revenue)}</p>
                <p className="mt-2 flex items-center gap-1.5 text-[11.5px] text-[#77837d]">
                  <TrendingUp size={13} className="text-[#0e8a74]" />
                  {paidCount} مدفوعات اليوم
                </p>
              </div>
              <span className="grid size-11 place-items-center rounded-2xl bg-[#eaf6f3] text-[#0e8a74]">
                <IndianRupee size={20} />
              </span>
            </div>
            <div className="mt-4 flex gap-2">
              <MiniSpark values={[18, 25, 20, 28, 22, 26, 24, 20]} color="#0e8a74" width={120} />
              <span className="hidden self-end text-[10.5px] text-[#9aa59f] sm:inline">آخر 7 أيام</span>
            </div>
          </div>
        ) : null}

        {extraClinical ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">سجلات اليوم</p>
                <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">
                  {number(medicalRecords.filter((record) => record.doctorId === "dr-sara").length)}
                </p>
                <p className="mt-2 text-[11.5px] text-[#77837d]">زيارات موثّقة</p>
              </div>
              <span className="grid size-11 place-items-center rounded-2xl bg-[#fcece8] text-[#dd6a56]">
                <FileHeart size={20} />
              </span>
            </div>
          </div>
        ) : null}

        {extraCollect ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">محصّل اليوم</p>
                <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{money(revenue)}</p>
                <p className="mt-2 text-[11.5px] text-[#77837d]">{paidCount} دفعات محصّلة</p>
              </div>
              <span className="grid size-11 place-items-center rounded-2xl bg-[#eaf6f3] text-[#0e8a74]">
                <CircleDollarSign size={20} />
              </span>
            </div>
          </div>
        ) : null}

        {isAccountant ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">إيصالات اليوم</p>
                <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{number(paidCount)}</p>
                <p className="mt-2 text-[11.5px] text-[#77837d]">نقدي وبطاقة ومحفظة</p>
              </div>
              <span className="grid size-11 place-items-center rounded-2xl bg-[#fcece8] text-[#dd6a56]">
                <Receipt size={20} />
              </span>
            </div>
          </div>
        ) : null}

        {isAccountant ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">نسبة التحصيل</p>
                <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">
                  {percent((revenue / Math.max(1, revenue + pendingAmount)) * 100)}
                </p>
                <p className="mt-2 text-[11.5px] text-[#77837d]">من إجمالي المستحق</p>
              </div>
              <span className="grid size-11 place-items-center rounded-2xl bg-[#fbf1dd] text-[#c98a24]">
                <TrendingUp size={20} />
              </span>
            </div>
          </div>
        ) : null}

        {showOps || showMoney ? (
          <div className="panel panel-hover p-4 sm:p-5">
            <div className="flex items-start justify-between">
              <div>
                <p className="text-[12.5px] font-semibold text-[#66736d]">{isAccountant ? "مستحقات معلّقة" : "نسبة الالتزام"}</p>
                <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none tracking-[-0.02em] sm:text-[32px] text-[#0b2321]">
                  {isAccountant ? money(pendingAmount) : percent(attendance)}
                </p>
                <p className="mt-2 text-[11.5px] text-[#77837d]">
                  {isAccountant ? `${scoped.filter((item) => item.amountMinor - item.paidMinor > 0).length} موعدًا غير محصّل` : "حضور المواعيد المسجلة"}
                </p>
              </div>
              <span className={`grid size-11 place-items-center rounded-2xl ${isAccountant ? "bg-[#fbf1dd] text-[#c98a24]" : "bg-[#fcece8] text-[#dd6a56]"}`}>
                {isAccountant ? <Landmark size={20} /> : <UserCheck size={20} />}
              </span>
            </div>
            <div className="mt-4">
              <Progress value={isAccountant ? 62 : attendance} tone={isAccountant ? "amber" : "green"} height={6} />
            </div>
          </div>
        ) : null}
      </div>

      {/* main grid */}
      <div className="mt-4 grid gap-4 xl:grid-cols-12 xl:items-start">
        <section className="panel p-5 xl:col-span-8">
          <div className="mb-4 flex items-center justify-between gap-3">
            <div>
              <h2 className="text-[16.5px] font-bold text-[#0b2321]">
                {isDoctor ? "مرضاك اليوم" : isAccountant ? "مواعيد بانتظار التحصيل" : "خط اليوم"}
              </h2>
              <p className="mt-0.5 text-[11.5px] text-[#8b9690]">
                {isDoctor ? "مرتبة حسب موعد الزيارة" : isBooking ? `فرع ${branchName(branchId)}` : "كل الفروع"}
              </p>
            </div>
            <Link href="/app/appointments" className="flex items-center gap-1 text-[12px] font-bold text-[#0e5e57] hover:underline">
              عرض الكل <ChevronLeft size={14} />
            </Link>
          </div>

          <div className="space-y-2">
            {timeline.map((item) => {
              const patient = patients.find((entry) => entry.id === item.patientId);
              const doctor = doctors.find((entry) => entry.id === item.doctorId);
              const service = services.find((entry) => entry.id === item.serviceId);
              const due = item.amountMinor - item.paidMinor;
              return (
                <div
                  key={item.id}
                  className="group flex flex-wrap items-center gap-3 rounded-xl border border-transparent px-2 py-2 transition hover:border-[#e6ebe6] hover:bg-[#fafcf9] sm:flex-nowrap"
                >
                  <div className="w-[58px] shrink-0 border-e border-[#eef2ee] pe-2 text-center sm:w-[64px]">
                    <p className="text-[12.5px] font-bold text-[#0b2321] sm:text-[13px]">{time12(item.time)}</p>
                    <p className="text-[10px] text-[#9aa59f]">{item.duration} د</p>
                  </div>
                  <Avatar name={patient?.name ?? ""} color={doctor?.color} size={38} />
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5">
                      <p className="truncate text-[13px] font-bold text-[#1d2b27] sm:text-[13.5px]">{patient?.name}</p>
                      <span className="hidden text-[10.5px] text-[#9aa59f] sm:inline">{item.ref}</span>
                      <span className="sm:hidden">
                        <StatusBadge status={item.status} />
                      </span>
                    </div>
                    <p className="mt-0.5 truncate text-[11.5px] text-[#77837d]">
                      {service?.name} · {doctor?.name}
                    </p>
                  </div>
                  <span className="hidden sm:block">
                    <StatusBadge status={item.status} />
                  </span>
                  <div className="hidden w-[74px] text-end sm:block">
                    {due > 0 ? (
                      <span className="text-[11.5px] font-bold text-[#b8791a]">{money(due)}</span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-[11px] font-semibold text-[#0e8a74]">
                        <Check size={12} strokeWidth={3} /> مدفوع
                      </span>
                    )}
                  </div>
                  <div className="flex w-full items-center justify-end gap-1.5 sm:w-auto sm:justify-start">
                    {isDoctor && showClinical ? (
                      <Link href="/app/records" className="btn btn-ghost btn-sm">
                        <FileHeart size={14} /> السجل
                      </Link>
                    ) : null}
                    {!profile.readOnly && showOps && item.status === "confirmed" ? (
                      <button
                        type="button"
                        onClick={() => toast("تم تسجيل الحضور", `${patient?.name} — ${item.ref} · ${time12(item.time)}`)}
                        className="btn btn-soft btn-sm"
                      >
                        <UserCheck size={14} /> حضور
                      </button>
                    ) : null}
                    {!profile.readOnly && showOps && item.status === "checked_in" ? (
                      <button
                        type="button"
                        onClick={() => toast("بدأت الزيارة", `${patient?.name} مع ${doctor?.name}.`)}
                        className="btn btn-soft btn-sm"
                      >
                        <Stethoscope size={14} /> بدء
                      </button>
                    ) : null}
                    {canCollect(profile) && due > 0 && item.status !== "pending_approval" ? (
                      <button type="button" onClick={() => setCollecting(item)} className="btn btn-primary btn-sm">
                        تحصيل
                      </button>
                    ) : null}
                  </div>
                </div>
              );
            })}
          </div>

          {timeline.length === 0 ? (
            <div className="py-10 text-center text-[13px] text-[#8b9690]">لا مواعيد في هذا النطاق.</div>
          ) : null}
          {scoped.length > timeline.length ? (
            <Link
              href="/app/appointments"
              className="mt-3 flex w-full items-center justify-center gap-1 rounded-xl border border-dashed border-[#d5ddd7] py-2 text-[11.5px] font-bold text-[#0e5e57] transition hover:bg-[#f0f5f1]"
            >
              عرض كل {number(scoped.length)} موعدًا <ChevronLeft size={13} />
            </Link>
          ) : null}
        </section>

        <div className="flex flex-col gap-4 xl:col-span-4">
          <section className="panel p-5">
            <div className="mb-4 flex items-center justify-between">
              <h2 className="text-[16.5px] font-bold text-[#0b2321]">
                {isAccountant ? "توزيع التحصيل" : "حالة المواعيد"}
              </h2>
              <span className="text-[11px] font-semibold text-[#8b9690]">{scoped.length} موعدًا</span>
            </div>
            {isAccountant ? (
              <div className="space-y-3.5">
                {[
                  { label: "محصّل", value: revenue, color: "#14b8a6" },
                  { label: "مستحق", value: pendingAmount, color: "#c98a24" },
                  { label: "مسترجع", value: 0, color: "#6656c9" },
                ].map((row) => (
                  <div key={row.label}>
                    <div className="mb-1.5 flex items-center justify-between text-[12px]">
                      <span className="font-semibold text-[#4c5b55]">{row.label}</span>
                      <span className="font-bold text-[#0b2321]">{money(row.value)}</span>
                    </div>
                    <Progress value={(row.value / Math.max(1, revenue + pendingAmount)) * 100} tone={row.label === "محصّل" ? "green" : "amber"} />
                  </div>
                ))}
              </div>
            ) : (
              <StatusDonut data={statusData} total={scoped.length} label="موعد اليوم" />
            )}
          </section>

          {quickActions.length > 0 ? (
            <section className="panel p-5">
              <h2 className="mb-4 text-[16.5px] font-bold text-[#0b2321]">إجراءات سريعة</h2>
              <div className="grid grid-cols-2 gap-2">
                {quickActions.map((action) => {
                  const Icon = action.icon;
                  return (
                    <button
                      key={action.key}
                      type="button"
                      onClick={() => runQuick(action.key)}
                      className="group rounded-xl border border-[#e6ebe6] p-3 text-start transition hover:border-[#c9d8d0] hover:bg-[#fafcf9]"
                    >
                      <span className="grid size-9 place-items-center rounded-xl" style={{ background: `${action.tone}12`, color: action.tone }}>
                        <Icon size={17} />
                      </span>
                      <p className="mt-2 text-[12.5px] font-bold text-[#26332e]">{action.label}</p>
                      <p className="text-[10.5px] text-[#8b9690]">{action.hint}</p>
                    </button>
                  );
                })}
              </div>
            </section>
          ) : null}

          {showOps && approvals.length > 0 ? (
            <section className="panel p-5">
              <div className="mb-3 flex items-center justify-between">
                <h2 className="text-[16.5px] font-bold text-[#0b2321]">بانتظار موافقتك</h2>
                <ToneBadge tone="amber">{approvals.length}</ToneBadge>
              </div>
              <div className="space-y-2.5">
                {approvals.slice(0, 2).map((item) => {
                  const patient = patients.find((entry) => entry.id === item.patientId);
                  const doctor = doctors.find((entry) => entry.id === item.doctorId);
                  return (
                    <div key={item.id} className="rounded-xl border border-[#eef2ee] p-3">
                      <div className="flex items-center gap-2.5">
                        <Avatar name={patient?.name ?? ""} color={doctor?.color} size={32} />
                        <div className="min-w-0 flex-1">
                          <p className="truncate text-[12.5px] font-bold text-[#26332e]">{patient?.name}</p>
                          <p className="truncate text-[10.5px] text-[#8b9690]">
                            {doctor?.name} · {time12(item.time)}
                          </p>
                        </div>
                        <span className="text-[11px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                      </div>
                      {!profile.readOnly ? (
                        <div className="mt-2.5 flex gap-1.5">
                          <button
                            type="button"
                            onClick={() => toast("تمت الموافقة على الموعد", `${item.ref} أصبح مؤكدًا.`)}
                            className="btn btn-primary btn-sm flex-1"
                          >
                            موافقة
                          </button>
                          <button
                            type="button"
                            onClick={() => toast("تم رفض الموعد", `${item.ref} — سيُبلّغ المريض.`)}
                            className="btn btn-ghost btn-sm flex-1"
                          >
                            رفض
                          </button>
                        </div>
                      ) : (
                        <p className="mt-2 text-[10.5px] text-[#8b9690]">الموافقة تحتاج صلاحية العمليات.</p>
                      )}
                    </div>
                  );
                })}
              </div>
            </section>
          ) : null}
        </div>
      </div>

      {/* lower row */}
      <div className="mt-4 grid gap-4 xl:grid-cols-12">
        {showMoney ? (
          <section className="panel p-5 xl:col-span-8">
            <div className="mb-4 flex items-start justify-between gap-3">
              <div>
                <h2 className="text-[16.5px] font-bold text-[#0b2321]">الإيراد الأسبوعي</h2>
                <p className="mt-0.5 text-[11.5px] text-[#8b9690]">من دفتر الحسابات — بالجنيه المصري</p>
              </div>
              <div className="flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-[#fafbf9] px-2.5 py-1.5 text-[11px] font-semibold text-[#4c5b55]">
                آخر 7 أيام
              </div>
            </div>
            <RevenueAreaChart
              data={[
                { day: "15 ديس", amount: 3850 },
                { day: "16 ديس", amount: 2480 },
                { day: "17 ديس", amount: 3120 },
                { day: "18 ديس", amount: 2050 },
                { day: "19 ديس", amount: 4200 },
                { day: "20 ديس", amount: 3860 },
                { day: "اليوم", amount: Math.round(revenue / 100) },
              ]}
            />
          </section>
        ) : null}

        {showOps && !showMoney ? (
          <section className="panel p-5 xl:col-span-8">
            <div className="mb-4 flex items-start justify-between gap-3">
              <div>
                <h2 className="text-[16.5px] font-bold text-[#0b2321]">إيقاع الأسبوع</h2>
                <p className="mt-0.5 text-[11.5px] text-[#8b9690]">عدد المواعيد المسجلة يوميًا</p>
              </div>
            </div>
            <WeekBars
              data={[
                { day: "15", appointments: 16 },
                { day: "16", appointments: 12 },
                { day: "17", appointments: 15 },
                { day: "18", appointments: 10 },
                { day: "19", appointments: 19 },
                { day: "20", appointments: 17 },
                { day: "اليوم", appointments: scoped.length },
              ]}
            />
          </section>
        ) : null}

        <section className="panel p-5 xl:col-span-4">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-[16.5px] font-bold text-[#0b2321]">{supervisor || isAccountant ? "آخر النشاطات" : "تنبيهات اليوم"}</h2>
            <Activity size={17} className="text-[#9aa59f]" />
          </div>
          <div className="space-y-3">
            {(supervisor || isAccountant ? audit.slice(0, 5) : notifications.slice(0, 4)).map((item, index) => {
              if ("action" in item) {
                return (
                  <div key={index} className="flex items-start gap-2.5">
                    <span className="mt-1.5 size-2 shrink-0 rounded-full bg-[#c9d8d0]" />
                    <div className="min-w-0 flex-1">
                      <p className="text-[12px] font-semibold text-[#26332e]">
                        <span className="font-bold">{item.actor}</span> {item.action}
                      </p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                        {item.target} · {item.time}
                      </p>
                    </div>
                  </div>
                );
              }
              return (
                <div key={index} className="flex items-start gap-2.5">
                  <span className={`mt-1.5 size-2 shrink-0 rounded-full ${item.read ? "bg-[#dfe6e0]" : "bg-[#0e8a74]"}`} />
                  <div className="min-w-0 flex-1">
                    <p className="text-[12px] font-semibold text-[#26332e]">{item.title}</p>
                    <p className="mt-0.5 line-clamp-2 text-[10.5px] leading-4 text-[#8b9690]">{item.body}</p>
                  </div>
                </div>
              );
            })}
          </div>
          <Link href="/app/notifications" className="mt-4 flex items-center justify-center gap-1 rounded-xl border border-[#e6ebe6] py-2 text-[11.5px] font-bold text-[#0e5e57] transition hover:bg-[#f0f5f1]">
            كل النشاطات <ChevronLeft size={13} />
          </Link>
        </section>
      </div>

      {supervisor ? (
        <section className="panel mt-4 p-5">
          <div className="mb-4 flex items-center justify-between">
            <div>
              <h2 className="text-[16.5px] font-bold text-[#0b2321]">حضور الفريق</h2>
              <p className="mt-0.5 text-[11.5px] text-[#8b9690]">من يعمل الآن في المركز</p>
            </div>
            <Link href="/app/team" className="text-[12px] font-bold text-[#0e5e57] hover:underline">
              إدارة الفريق
            </Link>
          </div>
          <div className="hide-scrollbar flex gap-2 overflow-x-auto pb-1">
            {team.map((member) => (
              <div key={member.id} className="flex min-w-[180px] items-center gap-2.5 rounded-xl border border-[#eef2ee] p-2.5">
                <Avatar name={member.name} color={member.role === "doctor" ? "#dd6a56" : member.role === "accountant" ? "#6656c9" : "#0e5e57"} size={34} />
                <div className="min-w-0">
                  <p className="truncate text-[12px] font-bold text-[#26332e]">{member.name}</p>
                  <p className="mt-0.5 text-[10px] text-[#8b9690]">{member.lastSeen}</p>
                </div>
                <span className="ms-auto size-1.5 rounded-full bg-[#14b8a6]" />
              </div>
            ))}
          </div>
        </section>
      ) : null}

      {/* collect modal */}
      {collecting ? (
        <CollectModal
          appointment={collecting}
          method={method}
          setMethod={setMethod}
          onClose={() => setCollecting(null)}
          onConfirm={() => {
            toast("تم تسجيل الدفعة", `${money(collecting.amountMinor - collecting.paidMinor)} · إيصال RCP-1048`);
            setCollecting(null);
          }}
        />
      ) : null}
    </div>
  );
}

function CollectModal({
  appointment,
  method,
  setMethod,
  onClose,
  onConfirm,
}: {
  appointment: Appointment;
  method: "cash" | "visa" | "wallet" | "instapay";
  setMethod: (method: "cash" | "visa" | "wallet" | "instapay") => void;
  onClose: () => void;
  onConfirm: () => void;
}) {
  const patient = patients.find((entry) => entry.id === appointment.patientId);
  const doctor = doctors.find((entry) => entry.id === appointment.doctorId);
  const service = services.find((entry) => entry.id === appointment.serviceId);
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
      <div className="relative z-10 w-full max-w-[480px] rounded-t-[26px] bg-white p-6 sm:rounded-[26px] sm:p-7">
        <div className="mb-5 flex items-start justify-between">
          <div>
            <p className="section-label">تحصيل دفعة</p>
            <h2 className="mt-1 text-[19px] font-bold text-[#0b2321]">{patient?.name}</h2>
            <p className="mt-1 text-[12px] text-[#77837d]">
              {service?.name} · {doctor?.name} · {time12(appointment.time)}
            </p>
          </div>
          <button type="button" onClick={onClose} className="text-[12px] font-semibold text-[#8b9690] hover:text-[#0b2321]">
            إغلاق
          </button>
        </div>

        <div className="rounded-2xl bg-[#f5f8f5] p-4">
          <div className="flex items-center justify-between">
            <span className="text-[12px] text-[#66736d]">المستحق</span>
            <span className="text-[24px] font-bold text-[#0b2321]">{money(due)}</span>
          </div>
          <div className="mt-1 flex items-center justify-between text-[11px] text-[#8b9690]">
            <span>الإجمالي {money(appointment.amountMinor)}</span>
            <span>المدفوع {money(appointment.paidMinor)}</span>
          </div>
        </div>

        <div className="mt-4 grid grid-cols-4 gap-2">
          {methods.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => setMethod(item.id)}
              className={`rounded-xl border py-2.5 text-[11.5px] font-semibold transition ${
                method === item.id ? "border-[#0e5e57] bg-[#eef7f3] text-[#0b5b52]" : "border-[#e6ebe6] text-[#66736d] hover:bg-[#fafcf9]"
              }`}
            >
              {item.label}
            </button>
          ))}
        </div>

        <div className="mt-4 rounded-xl border border-[#eef2ee] p-3 text-[11px] leading-5 text-[#77837d]">
          سيُسجّل القيد في دفتر الحسابات مع مفتاح Idempotency، ولن يتكرر القيد عند إعادة المحاولة.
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
