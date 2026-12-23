"use client";

import {
  Activity,
  ArrowUpLeft,
  CalendarCheck,
  CalendarDays,
  CalendarPlus,
  Check,
  ChevronLeft,
  ClipboardPlus,
  Clock3,
  FileHeart,
  Hospital,
  Banknote,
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
import { Avatar, Progress, StatusBadge, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { MiniSpark, RevenueAreaChart, StatusDonut, WeekBars } from "@/components/charts";
import { useSession, branchName } from "@/components/session";
import { useAuditLog, useCatalogue, useCentre, useInbox } from "@/lib/centre";
import { canCapability, canCollect, canManageStaff } from "@/lib/permissions";
import { currencyLabel, dueLabel, end12, money, number, percent, time12 } from "@/lib/format";
import type { AppointmentStatus } from "@/lib/types";
import {
  lastSevenDays,
  shortDay,
  transition,
  useTodayRevenue,
  useTodayVisits,
  useWeekCounts,
  useWeekRevenue,
  type Visit,
} from "@/lib/visits";

const AUDIT_LABEL: Record<string, string> = {
  "appointment.checked_in": "تسجيل حضور",
  "appointment.started": "بدء زيارة",
  "appointment.completed": "إنهاء زيارة",
  "appointment.no_show": "تسجيل عدم حضور",
  "provider.updated": "تعديل بيانات المركز",
  "provider_service.created": "خدمة جديدة",
  "offering.created": "سعر جديد",
  "offering.updated": "تعديل سعر",
  "membership.created": "عضو جديد",
  "membership.updated": "تعديل عضو",
  "branch.created": "فرع جديد",
  "branch.updated": "تعديل فرع",
  "offer.created": "عرض جديد",
  "medical_record.created": "ملاحظة طبية",
  "payment.collected": "تحصيل",
  "refund.issued": "استرجاع",
};

const ENTITY_LABEL: Record<string, string> = {
  appointment: "زيارة",
  provider: "المركز",
  provider_service: "خدمة",
  offering: "سعر",
  membership: "عضو",
  branch: "فرع",
  offer: "عرض",
  medical_record: "ملاحظة",
  obligation: "مستحق",
};

const EVENT_LABEL: Record<string, string> = {
  new_booking: "حجز جديد",
  visit_checked_in: "وصول مريض",
  visit_completed: "انتهاء زيارة",
  payment_collected: "تحصيل",
  appointment_reminder: "تذكير بموعد",
};

/** A moment from the API, said as a clock time on the centre's own day. */
const clock = (iso: string): string =>
  new Intl.DateTimeFormat("ar-EG", {
    timeZone: "Africa/Cairo",
    day: "numeric",
    month: "short",
    hour: "numeric",
    minute: "2-digit",
  }).format(new Date(iso.replace(" ", "T")));

export default function DashboardPage() {
  const { profile, branchId, providerId, providerName } = useSession();
  const { toast } = useToast();
  const router = useRouter();
  const [collecting, setCollecting] = useState<Visit | null>(null);

  const isDoctor = profile?.roles.includes("doctor") ?? false;
  const isAccountant = profile?.roles.includes("accountant") ?? false;
  const isBooking = profile?.roles.includes("booking_employee") ?? false;
  const supervisor = profile?.roles.includes("provider_supervisor") ?? false;

  const { visits, state: visitsState, reload: reloadVisits } = useTodayVisits(providerId, branchId);
  const todayMoney = useTodayRevenue(providerId);
  const weekCounts = useWeekCounts(providerId);
  const weekRevenue = useWeekRevenue(providerId);
  const auditLog = useAuditLog(providerId);
  const inbox = useInbox();

  // The API already narrows a doctor to their own visits; the desk's branch is the one
  // filter this screen applies itself.
  const scoped = useMemo(
    () => (isBooking && branchId !== "" ? visits.filter((item) => item.branchId === branchId) : visits),
    [visits, isBooking, branchId],
  );

  if (!profile) return null;

  const waiting = scoped.filter((item) => item.status === "checked_in").length;
  const inProgress = scoped.filter((item) => item.status === "in_progress").length;
  const completed = scoped.filter((item) => item.status === "completed").length;
  // Collected money comes from the ledger, what is still owed from the visit's own
  // obligation. A visit's row cannot tell a paid visit from a voided or unbilled one.
  const revenue = todayMoney.net;
  // Only decided dues are summed: a visit whose price is not set yet owes nothing yet.
  const pendingAmount = scoped.reduce((sum, item) => sum + (item.dueMinor ?? 0), 0);
  const undetermined = scoped.filter((item) => item.dueMinor === null).length;
  const attendance = scoped.length ? ((scoped.length - scoped.filter((item) => item.status === "no_show").length) / scoped.length) * 100 : 0;
  const approvals = scoped.filter((item) => item.status === "pending_approval");
  const confirmedCount = scoped.filter((item) => item.status === "confirmed").length;
  const noShow = scoped.filter((item) => item.status === "no_show").length;
  const days = lastSevenDays();
  const weekSeries = days.map((day) => weekCounts.byDay[day] ?? 0);
  const revenueSeries = days.map((day) => weekRevenue.byDay[day] ?? 0);
  const paidCount = scoped.filter((item) => item.hasObligation && item.dueMinor === 0).length;
  const owedCount = scoped.filter((item) => item.dueMinor !== null && item.dueMinor > 0).length;

  // The audit trail is the supervisor's: the API's `provider_audit` gate asks for that
  // role and nothing else.
  const showAudit = supervisor;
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
    showClinical && !profile.readOnly
      ? { key: "record", label: "سجل طبي", hint: "زيارة جديدة", icon: FileHeart, tone: "#dd6a56" }
      : null,
    isDoctor
      ? { key: "patients", label: "مرضاي", hint: "الملفات", icon: Users, tone: "var(--brand)" }
      : null,
    isDoctor
      ? { key: "schedule", label: "جدولي", hint: "الأسبوع", icon: CalendarDays, tone: "#3a7fc1" }
      : null,
    isDoctor
      ? { key: "appointments", label: "مواعيدي", hint: "اليوم", icon: CalendarCheck, tone: "#c98a24" }
      : null,
    canCollect(profile)
      ? { key: "collect", label: "تحصيل", hint: "دفعة نقدي", icon: Wallet, tone: "var(--brand)" }
      : null,
    showMoney
      ? { key: "report", label: "تقرير", hint: "تصدير PDF", icon: Receipt, tone: "#3a7fc1" }
      : null,
    isAccountant
      ? { key: "receivables", label: "المستحقات", hint: "غير محصّلة", icon: Landmark, tone: "#c98a24" }
      : null,
    isAccountant
      ? { key: "receipts", label: "الإيصالات", hint: "اليوم", icon: Receipt, tone: "var(--brand)" }
      : null,
    canManageStaff(profile)
      ? { key: "team", label: "الفريق", hint: "الأعضاء", icon: Users, tone: "#6656c9" }
      : null,
  ].filter(Boolean) as { key: string; label: string; hint: string; icon: typeof CalendarPlus; tone: string }[];

  const [busyVisit, setBusyVisit] = useState<string | null>(null);

  // The visit moves only when the API says it moved: a toast that claims a check-in
  // the server refused would send a patient to a chair nobody booked.
  const move = async (visit: Visit, action: "check-in" | "start" | "complete") => {
    if (providerId === null) return;

    setBusyVisit(visit.id);
    const answer = await transition(providerId, visit.id, action);

    setBusyVisit(null);

    if (!answer.ok) {
      toast(
        "لم تُسجَّل الخطوة",
        answer.message ?? (answer.status === 403 ? "هذا الإجراء ليس من صلاحيتك على هذه الزيارة." : "رفض الخادم الانتقال."),
        "warning",
      );

      return;
    }

    toast(
      action === "check-in" ? "تم تسجيل الحضور" : action === "start" ? "بدأت الزيارة" : "اكتملت الزيارة",
      `${visit.patientName} — ${visit.ref} · ${time12(visit.time)}`,
      "success",
    );
    reloadVisits();
  };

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
    if (key === "team") {
      router.push("/app/team");
      return;
    }
    if (key === "collect") {
      const due = scoped.find((item) => item.dueMinor !== null && item.dueMinor > 0);
      if (due) setCollecting(due);
      else toast("لا توجد مستحقات", "كل مدفوعات اليوم محصّلة.", "info");
      return;
    }
  };

  // The order a centre is built in: a branch, the people, what they offer, the week they
  // offer it in. Read from the API - the branches the centre has and the catalogue it
  // published - so the list cannot claim a step is done that the server has not got.
  const centre = useCentre(providerId);
  const catalogue = useCatalogue(providerId);
  const firstRun = useMemo(() => {
    if (centre.centre === null || catalogue.state !== "ready") return null;
    if (profile.platform || profile.patient) return null;

    const steps = [
      {
        key: "branch",
        title: "أضف فرعًا",
        hint: "المكان الذي تُحجز فيه المواعيد ويُحصَّل فيه المال.",
        action: "أضف فرعًا",
        href: "/app/settings",
        done: centre.centre.branches.length > 0,
      },
      {
        key: "people",
        title: "أضف الأطباء والموظفين",
        hint: "كل طبيب يُضاف يظهر في تطبيق المرضى.",
        action: "أضف طبيبًا",
        href: "/app/doctors",
        done: catalogue.data.doctors.length > 0,
      },
      {
        key: "services",
        title: "أضف خدمة للطبيب",
        hint: "بلا خدمة لا يمكن للطبيب أن يُحجز ولا أن يُسند له أسبوع.",
        action: "أضف خدمة",
        href: "/app/services",
        done: catalogue.data.offerings.length > 0,
      },
      {
        key: "week",
        title: "حدّد أيام حضور الطبيب",
        hint: "الأسبوع هو ما تُولَّد منه المواعيد المتاحة للحجز.",
        action: "افتح الأسبوع",
        href: "/app/schedule",
        done: catalogue.data.hasWeek,
      },
    ];

    const done = steps.filter((step) => step.done).length;

    // Every step is done: the panel has said what it came to say and stops drawing. It
    // used to stay for ever, because the week step could never be answered.
    if (done === steps.length) return null;
    const current = steps.findIndex((step) => !step.done);

    return {
      done,
      steps: steps.map((step, index) => ({ ...step, current: index === current })),
    };
  }, [centre.centre, catalogue.state, catalogue.data, profile.platform, profile.patient]);

  return (
    <div className="page-enter">
      {/* The day opens on its numbers: no greeting, no date line, no strip about where the
          figures come from, and no button left hanging from the row that carried them. */}
      {visitsState === "error" ? (
        <div className="mb-3 flex flex-wrap items-center gap-2 rounded-xl border border-[#f0d9d2] bg-[#fcece8] px-3 py-2 text-[11.5px] font-semibold text-[#a3432c]">
          <span>تعذّر تحميل مواعيد اليوم.</span>
          <button type="button" onClick={reloadVisits} className="underline">
            إعادة المحاولة
          </button>
        </div>
      ) : null}

      {profile.readOnly ? (
        <div className="mb-5 rounded-2xl border border-[#dce6f7] bg-[#f2f6fd] px-4 py-3 text-[13px] font-semibold text-[#2b5c8a]">
          وصول قراءة فقط: يمكنك مراجعة الأرقام والتقارير، لكن أزرار التنفيذ معطّلة لهذا الدور.
        </div>
      ) : null}

      {firstRun !== null ? (
        <section className="mb-4 panel p-4 sm:p-5">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-[15.5px] font-bold text-[#0b2321]">جهّز مركزك</h2>
            <span className="text-[11.5px] font-semibold text-[#8b9690]">
              {firstRun.done} من {firstRun.steps.length}
            </span>
          </div>
          <ol className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
            {firstRun.steps.map((step, index) => (
              <li
                key={step.key}
                className={`rounded-xl border px-3 py-2.5 ${
                  step.done ? "border-[#dfe9e2] bg-[#f6faf7]" : step.current ? "border-[var(--brand)] bg-[var(--brand-soft)]" : "border-[#e6ebe6] bg-white"
                }`}
              >
                <p className="flex items-center gap-1.5 text-[12.5px] font-bold text-[#1d2b27]">
                  <span className={`grid size-5 shrink-0 place-items-center rounded-full text-[10.5px] font-bold ${step.done ? "bg-[var(--brand)] text-[var(--brand-on)]" : "bg-[#eef2ee] text-[#5c6a64]"}`}>
                    {step.done ? <Check size={11} strokeWidth={3} /> : index + 1}
                  </span>
                  {step.title}
                </p>
                <p className="mt-1 text-[11px] leading-4 text-[#77837d]">{step.hint}</p>
                {step.done ? null : (
                  <Link href={step.href} className="mt-2 inline-flex items-center gap-1 text-[11.5px] font-bold text-[var(--brand)] hover:underline">
                    {step.action} <ChevronLeft size={12} />
                  </Link>
                )}
              </li>
            ))}
          </ol>
        </section>
      ) : null}

      {/* KPI row: the title, the number, and the shape of the day. A second line of small
          print under the figure is read by nobody, so the cards carry none. */}
      <div className={`grid grid-cols-2 gap-3 ${kpiCols}`}>
        {showVisitStats ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">{isDoctor ? "مرضاك اليوم" : "مواعيد اليوم"}</p>
              <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
                <CalendarPlus size={20} />
              </span>
            </div>
            <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{number(scoped.length)}</p>
            <div className="mt-auto pt-4">
              <MiniSpark values={weekSeries} color="var(--secondary)" width={120} />
            </div>
          </div>
        ) : null}

        {showVisitStats ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">في الانتظار الآن</p>
              <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#f2effb] text-[#6656c9]">
                <Clock3 size={20} />
              </span>
            </div>
            <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{number(waiting)}</p>
            <div className="mt-auto pt-4">
              <Progress value={(waiting / Math.max(1, scoped.length)) * 100} tone="violet" height={6} />
            </div>
          </div>
        ) : null}

        {showMoney ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">إيراد اليوم</p>
              <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
                <Banknote size={20} />
              </span>
            </div>
            <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{money(revenue)}</p>
            <div className="mt-auto pt-4">
              <MiniSpark values={revenueSeries} color="var(--brand)" width={120} />
            </div>
          </div>
        ) : null}

        {extraClinical ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">سجلات اليوم</p>
              <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#fcece8] text-[#dd6a56]">
                <FileHeart size={20} />
              </span>
            </div>
            <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{number(completed)}</p>
          </div>
        ) : null}

        {extraCollect ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">محصّل اليوم</p>
              <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
                <Wallet size={20} />
              </span>
            </div>
            <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{money(revenue)}</p>
          </div>
        ) : null}

        {isAccountant ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">إيصالات اليوم</p>
              <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#fcece8] text-[#dd6a56]">
                <Receipt size={20} />
              </span>
            </div>
            <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">{number(paidCount)}</p>
          </div>
        ) : null}

        {isAccountant ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">نسبة التحصيل</p>
              <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#fbf1dd] text-[#c98a24]">
                <TrendingUp size={20} />
              </span>
            </div>
            <p className="mt-2 text-[28px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">
              {percent((revenue / Math.max(1, revenue + pendingAmount)) * 100)}
            </p>
          </div>
        ) : null}

        {showOps || showMoney ? (
          <div className="panel panel-hover flex flex-col p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="text-[12.5px] font-semibold text-[#66736d]">{isAccountant ? "مستحقات معلّقة" : "نسبة الالتزام"}</p>
              <span className={`grid size-11 shrink-0 place-items-center rounded-2xl ${isAccountant ? "bg-[#fbf1dd] text-[#c98a24]" : "bg-[#fcece8] text-[#dd6a56]"}`}>
                {isAccountant ? <Landmark size={20} /> : <UserCheck size={20} />}
              </span>
            </div>
            <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none tracking-[-0.02em] text-[#0b2321] sm:text-[32px]">
              {isAccountant ? money(pendingAmount) : percent(attendance)}
            </p>
            <div className="mt-auto pt-4">
              <Progress value={isAccountant ? 62 : attendance} tone={isAccountant ? "amber" : "green"} height={6} />
            </div>
          </div>
        ) : null}
      </div>

      {/* main grid */}
      <div className="mt-4 grid gap-4 [&>*]:min-w-0 xl:grid-cols-12 xl:items-start">
        <section className="panel p-5 xl:col-span-8">
          <div className="mb-4 flex items-center justify-between gap-2">
            <div className="min-w-0">
              <h2 className="truncate text-[16.5px] font-bold text-[#0b2321]">
                {isDoctor ? "مرضاك اليوم" : isAccountant ? "مواعيد بانتظار التحصيل" : "خط اليوم"}
              </h2>
              <p className="mt-0.5 text-[11.5px] text-[#8b9690]">
                {isDoctor ? "مرتبة حسب موعد الزيارة" : isBooking ? `فرع ${branchName(branchId)}` : "كل الفروع"}
              </p>
            </div>
            <Link href="/app/appointments" className="flex shrink-0 items-center gap-1 whitespace-nowrap text-[12px] font-bold text-[var(--brand)] hover:underline">
              عرض الكل <ChevronLeft size={14} />
            </Link>
          </div>

          <div className="space-y-2">
            {timeline.map((item) => {
              const patientName = item.patientName;
              const doctorName = item.doctorName;
              const serviceName = item.serviceName;
              const due = item.dueMinor;
              return (
                <div
                  key={item.id}
                  className="group flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-transparent px-2.5 py-2.5 transition hover:border-[#e6ebe6] hover:bg-[#fafcf9] sm:min-h-[58px] sm:flex-nowrap sm:gap-x-2 xl:gap-x-3"
                >
                  {/* The hour has a column of its own and never wraps into the name. */}
                  <div className="order-2 w-[86px] shrink-0 whitespace-nowrap text-[12px] font-bold text-[#0b2321] sm:order-none sm:w-[80px] sm:border-e sm:border-[#eef2ee] sm:pe-2 sm:text-[13px] xl:w-[86px]">
                    {time12(item.time)}
                    <span className="ms-1 text-[10px] font-normal text-[#9aa59f]">· {item.duration} د</span>
                  </div>
                  <div className="order-1 shrink-0 sm:order-none">
                    <Avatar name={patientName} size={36} />
                  </div>
                  {/* The code has its own narrow column, so every name starts on the same
                      line down the table instead of shifting with the reference. */}
                  <span className="hidden w-[54px] shrink-0 font-mono text-[10.5px] text-[#9aa59f] xl:block">
                    {item.ref}
                  </span>
                  <div className="order-3 min-w-0 flex-1 basis-[150px] sm:order-none">
                    <p className="truncate text-[13px] font-bold text-[#1d2b27] sm:text-[13.5px]">{patientName}</p>
                    <p className="mt-0.5 truncate text-[11.5px] text-[#77837d]">
                      {serviceName} · {doctorName}
                    </p>
                  </div>
                  <div className="order-5 shrink-0 sm:order-none sm:w-[80px] xl:w-[88px]">
                    <StatusBadge status={item.status} />
                  </div>
                  <div className="order-6 shrink-0 text-end sm:order-none sm:w-[70px] xl:w-[80px]">
                    {due === null ? (
                      // The desk has not set this visit's price: nothing owed, nothing
                      // settled, and the row says so rather than claiming a zero.
                      <span className="text-[11px] font-medium text-[#8b9690]">يُحدد لاحقاً</span>
                    ) : due > 0 ? (
                      // The amount is a figure, not a warning: it is said in the row's own
                      // ink, and only the buttons carry the second colour.
                      <span className="text-[12.5px] font-bold text-[#1d2b27]">{money(due)}</span>
                    ) : (
                      // Zero due covers a paid visit, a voided charge and one never
                      // billed. "مدفوع" would be a claim the row cannot support.
                      <span className="inline-flex items-center gap-1 text-[11px] font-medium text-[#77837d]">
                        <Check size={12} strokeWidth={3} /> لا مستحق
                      </span>
                    )}
                  </div>
                  {/* Every action looks the same: one outline button, whichever it does. */}
                  <div className="order-7 ms-auto flex shrink-0 items-center gap-1.5 sm:order-none sm:ms-0">
                    {isDoctor && showClinical ? (
                      <Link href="/app/records" className="btn btn-ghost btn-sm">
                        <FileHeart size={14} /> السجل
                      </Link>
                    ) : null}
                    {!profile.readOnly && showOps && item.status === "confirmed" ? (
                      <button
                        type="button"
                        onClick={() => void move(item, "check-in")}
                        disabled={busyVisit === item.id}
                        className="btn btn-ghost btn-sm"
                      >
                        <UserCheck size={14} /> حضور
                      </button>
                    ) : null}
                    {!profile.readOnly && showOps && item.status === "checked_in" ? (
                      <button
                        type="button"
                        onClick={() => void move(item, "start")}
                        disabled={busyVisit === item.id}
                        className="btn btn-ghost btn-sm"
                      >
                        <Stethoscope size={14} /> بدء
                      </button>
                    ) : null}
                    {!profile.readOnly && isDoctor && item.status === "in_progress" ? (
                      <button
                        type="button"
                        onClick={() => void move(item, "complete")}
                        disabled={busyVisit === item.id}
                        className="btn btn-ghost btn-sm"
                      >
                        <Check size={14} /> إنهاء
                      </button>
                    ) : null}
                    {canCollect(profile) && due !== null && due > 0 && item.status !== "pending_approval" ? (
                      <button type="button" onClick={() => setCollecting(item)} className="btn btn-ghost btn-sm">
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
              className="mt-3 flex w-full items-center justify-center gap-1 rounded-xl border border-dashed border-[#d5ddd7] py-2 text-[11.5px] font-bold text-[var(--brand)] transition hover:bg-[var(--brand-soft)]"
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
                  { label: "محصّل", value: revenue, color: "var(--brand)" },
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
                  const patientName = item.patientName;
                  const doctorName = item.doctorName;
                  return (
                    <div key={item.id} className="rounded-xl border border-[#eef2ee] p-3">
                      <div className="flex items-center gap-2.5">
                        <Avatar name={patientName} size={32} />
                        <div className="min-w-0 flex-1">
                          <p className="truncate text-[12.5px] font-bold text-[#26332e]">{patientName}</p>
                          <p className="truncate text-[10.5px] text-[#8b9690]">
                            {doctorName} · {time12(item.time)}
                          </p>
                        </div>
                        <span className="text-[11px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                      </div>
                      <p className="mt-2 text-[10.5px] leading-4 text-[#8b9690]">
                        الموافقة اليدوية لم تعد في المنتج: هذه الصفوف قديمة وتحتاج مراجعة من الاستقبال.
                      </p>
                    </div>
                  );
                })}
              </div>
            </section>
          ) : null}
        </div>
      </div>

      {/* lower row */}
      <div className="mt-4 grid gap-4 [&>*]:min-w-0 xl:grid-cols-12">
        {showMoney ? (
          <section className="panel p-5 xl:col-span-8">
            <div className="mb-4 flex items-start justify-between gap-3">
              <div>
                <h2 className="text-[16.5px] font-bold text-[#0b2321]">الإيراد الأسبوعي</h2>
                <p className="mt-0.5 text-[11.5px] text-[#8b9690]">
                  {weekRevenue.currency === ""
                    ? "من دفتر الحسابات"
                    : `من دفتر الحسابات — بـ${currencyLabel(weekRevenue.currency)}`}
                </p>
              </div>
              <div className="flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-[#fafbf9] px-2.5 py-1.5 text-[11px] font-semibold text-[#4c5b55]">
                آخر 7 أيام
              </div>
            </div>
            <RevenueAreaChart
              currency={weekRevenue.currency}
              data={days.map((day, index) => ({
                day: index === days.length - 1 ? "اليوم" : shortDay(day),
                amount: revenueSeries[index] ?? 0,
              }))}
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
              data={days.map((day, index) => ({
                day: index === days.length - 1 ? "اليوم" : shortDay(day),
                appointments: weekSeries[index] ?? 0,
              }))}
            />
          </section>
        ) : null}

        <section className="panel p-5 xl:col-span-4">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="flex items-center gap-2 text-[16.5px] font-bold text-[#0b2321]">
              {showAudit ? "آخر النشاطات" : "تنبيهات اليوم"}
            </h2>
            <Activity size={17} className="text-[#9aa59f]" />
          </div>
          <div className="space-y-3">
            {showAudit
              ? auditLog.entries.slice(0, 5).map((entry) => (
                  <div key={entry.id} className="flex items-start gap-2.5">
                    <span className="mt-1.5 size-2 shrink-0 rounded-full bg-[#c9d8d0]" />
                    <div className="min-w-0 flex-1">
                      <p className="text-[12px] font-semibold text-[#26332e]">{AUDIT_LABEL[entry.action] ?? entry.action}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                        {ENTITY_LABEL[entry.entityType] ?? entry.entityType} · {entry.actorRole} · {clock(entry.occurredAt)}
                      </p>
                    </div>
                  </div>
                ))
              : inbox.items.slice(0, 4).map((item) => (
                  <div key={item.id} className="flex items-start gap-2.5">
                    <span className={`mt-1.5 size-2 shrink-0 rounded-full ${item.readAt === null ? "bg-[var(--brand)]" : "bg-[#dfe6e0]"}`} />
                    <div className="min-w-0 flex-1">
                      <p className="text-[12px] font-semibold text-[#26332e]">{EVENT_LABEL[item.eventType] ?? item.eventType}</p>
                      <p className="mt-0.5 text-[10.5px] text-[#8b9690]">{clock(item.createdAt)}</p>
                    </div>
                  </div>
                ))}
            {showAudit && auditLog.state === "ready" && auditLog.entries.length === 0 ? (
              <p className="text-[11.5px] text-[#8b9690]">لا نشاط مسجّل بعد.</p>
            ) : null}
            {showAudit && auditLog.forbidden ? (
              <p className="text-[11.5px] text-[#8b9690]">سجل النشاط يُعرض لمن يملك صلاحية المراجعة.</p>
            ) : null}
            {!showAudit && inbox.state === "ready" && inbox.items.length === 0 ? (
              <p className="text-[11.5px] text-[#8b9690]">لا إشعارات اليوم.</p>
            ) : null}
          </div>
          <Link href="/app/notifications" className="mt-4 flex items-center justify-center gap-1 rounded-xl border border-[#e6ebe6] py-2 text-[11.5px] font-bold text-[var(--brand)] transition hover:bg-[var(--brand-soft)]">
            كل التنبيهات <ChevronLeft size={13} />
          </Link>
        </section>
      </div>


      {/* collect modal */}
      {collecting ? <CollectModal appointment={collecting} onClose={() => setCollecting(null)} /> : null}
    </div>
  );
}

/**
 * What this visit still owes, read from the API.
 *
 * Recording the payment is the finance screen's work - it owns the ledger and the
 * obligation - so this dialog stops at the number and says where the money is
 * recorded. A dialog that answered "تم تسجيل الدفعة" without a ledger entry would be
 * telling the desk money moved when it had not.
 */
function CollectModal({ appointment, onClose }: { appointment: Visit; onClose: () => void }) {
  const due = appointment.dueMinor;
  return (
    <div className="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-6">
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[#06201d]/45 backdrop-blur-[2px]" onClick={onClose} />
      <div className="relative z-10 w-full max-w-[480px] rounded-t-[26px] bg-white p-6 sm:rounded-[26px] sm:p-7">
        <div className="mb-5 flex items-start justify-between">
          <div>
            <p className="section-label">تحصيل دفعة</p>
            <h2 className="mt-1 text-[19px] font-bold text-[#0b2321]">{appointment.patientName}</h2>
            <p className="mt-1 text-[12px] text-[#77837d]">
              {appointment.serviceName} · {appointment.doctorName} · {time12(appointment.time)}
            </p>
          </div>
          <button type="button" onClick={onClose} className="text-[12px] font-semibold text-[#8b9690] hover:text-[#0b2321]">
            إغلاق
          </button>
        </div>

        <div className="rounded-2xl bg-[#f5f8f5] p-4">
          <div className="flex items-center justify-between">
            <span className="text-[12px] text-[#66736d]">المستحق</span>
            <span className="text-[24px] font-bold text-[#0b2321]">{dueLabel(due)}</span>
          </div>
          <div className="mt-1 flex items-center justify-between text-[11px] text-[#8b9690]">
            <span>سعر الخدمة {money(appointment.amountMinor)}</span>
            <span>{appointment.hasObligation ? "عليه مستحق" : "لا يوجد استحقاق على الزيارة"}</span>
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
