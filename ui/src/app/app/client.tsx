"use client";

import { Check, ChevronLeft, Stethoscope, Wallet } from "lucide-react";
import { useMemo, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { DataNotice } from "@/components/data-notice";
import { Empty } from "@/components/ui";
import { useToast } from "@/components/toast";
import { WeekBars } from "@/components/charts";
import { useSession, branchName } from "@/components/session";
import { AppointmentDrawer } from "@/components/appointment-drawer";
import { useAuditLog, useCatalogue, useCentre, useInbox } from "@/lib/centre";
import { canCapability, canManageStaff, canReadReports, canCollectMoney, canRecordMoney, canTransition, ROLE_LABEL } from "@/lib/permissions";
import { actionLabel, notificationText } from "@/lib/labels";
import { currencyLabel, dayLabel, dueLabel, end12, money, number, percent, time12, visitState } from "@/lib/format";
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
  new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone: "Africa/Cairo",
    day: "numeric",
    month: "short",
    hour: "numeric",
    minute: "2-digit",
  }).format(new Date(iso.replace(" ", "T")));

/** One figure in the day's summary strip: a label above, a number below, a hairline
 *  between it and the next. */
function Figure({ label, value }: { label: string; value: string }) {
  return (
    <div className="min-w-0">
      <p className="truncate text-[12px] font-normal text-[var(--muted)]">{label}</p>
      <p className="mt-0.5 whitespace-nowrap text-[20px] font-semibold leading-7 tabular-nums text-[var(--ink)]">{value}</p>
    </div>
  );
}

export default function DashboardPage() {
  const { profile, branchId, providerId, providerName } = useSession();
  const { toast } = useToast();
  const router = useRouter();
  const [collecting, setCollecting] = useState<Visit | null>(null);

  const isDoctor = profile?.roles.includes("doctor") ?? false;
  const isAccountant = profile?.roles.includes("accountant") ?? false;
  const isBooking = profile?.roles.includes("booking_employee") ?? false;
  const supervisor = profile?.roles.includes("provider_supervisor") ?? false;

  const { visits, state: visitsState, staleSince, reload: reloadVisits } = useTodayVisits(providerId, branchId);
/**
 * The clock a moment happened at, in the clinic's own time.
 *
 * The API sends the arrival and the start as timestamps; the row says them the way the
 * rest of the screen says a time.
 */
const momentClock = (iso: string): string => {
  const at = new Date(iso.includes("T") ? iso : `${iso.replace(" ", "T")}Z`);

  if (Number.isNaN(at.getTime())) return "";

  return time12(
    new Intl.DateTimeFormat("en-GB", {
      timeZone: "Africa/Cairo",
      hour: "2-digit",
      minute: "2-digit",
      hour12: false,
    }).format(at),
  );
};

/** A visit whose hour has gone with nobody arrived, and nobody has recorded anything. */
const late = (item: Visit): boolean => {
  if (!["confirmed", "booked", "not_confirmed"].includes(item.status)) return false;

  const hour = `${item.date} ${item.time}`;

  return hour < clinicNow();
};

/** What the row adds under its state: when they arrived, or when the doctor began. */
const presenceNote = (item: Visit): string | null => {
  if (item.status === "in_progress" && item.startedAt !== null) return `بدأ ${momentClock(item.startedAt)}`;
  if (item.checkedInAt !== null) return `وصل ${momentClock(item.checkedInAt)}`;

  return null;
};

/** The clinic's own clock, to the minute: a visit whose hour has gone is late. */
const clinicNow = (): string =>
  new Intl.DateTimeFormat("en-CA", {
    timeZone: "Africa/Cairo",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  })
    .format(new Date())
    .replace(",", "");

  const todayMoney = useTodayRevenue(providerId);
  const weekCounts = useWeekCounts(providerId, profile !== null && canReadReports(profile));
  const weekRevenue = useWeekRevenue(providerId);
  const auditLog = useAuditLog(providerId);
  const inbox = useInbox();

  // The visits the day ended without a word about: they are not upcoming any more and
  // they are not history either, so they get their own strip and their own door back
  // into the visit.
  const [openVisit, setOpenVisit] = useState<Visit | null>(null);
  const [reminding, setReminding] = useState<string | null>(null);
  const [reminded, setReminded] = useState<Record<string, string>>({});
  const unrecorded = visits.filter((item) => item.needsOutcome);

  const remind = async (visit: Visit): Promise<void> => {
    if (providerId === null) return;
    setReminding(visit.id);
    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/appointments/${visit.id}/remind`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
      });
      const body = (await answer.json().catch(() => null)) as { sent?: boolean; reason?: string } | null;
      setReminded((one) => ({
        ...one,
        [visit.id]: body?.sent === true ? "أُرسل التذكير" : body?.reason === "reminder_recent" ? "أُرسل قبل قليل" : "لم يُرسل",
      }));
    } catch {
      setReminded((one) => ({ ...one, [visit.id]: "تعذّر الإرسال" }));
    } finally {
      setReminding(null);
    }
  };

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
  // Only visits that have already ended say anything about attendance: counting a day
  // whose visits have not happened yet scored 100% on a morning nobody had arrived for.
  const decided = scoped.filter((item) => item.status === "completed" || item.status === "no_show");
  const attendance =
    decided.length === 0 ? null : ((decided.length - decided.filter((item) => item.status === "no_show").length) / decided.length) * 100;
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
  // A booking-only desk works the phone: the day's bookings and the calls waiting are
  // the two numbers its screen leads with, and money is not its business at all.
  const showVisitStats = showOps || showClinical || isBooking;
  const extraClinical = showClinical && !showMoney;
  const accountantExtras = isAccountant ? 2 : 0;
  const kpiCount =
    (showVisitStats ? 2 : 0) +
    (showMoney ? 2 : 0) +
    (showOps && !showMoney ? 1 : 0) +
    (extraClinical ? 1 : 0) +
    accountantExtras;
  const kpiCols = kpiCount <= 2 ? "xl:grid-cols-2" : kpiCount === 3 ? "xl:grid-cols-3" : "xl:grid-cols-4";


  // The same rule as the desk's queue: the day's work, with the visit that has gone in to
  // the doctor kept as information and the ones that have ended left out entirely.
  const OPEN_STATES = ["confirmed", "checked_in", "in_progress", "awaiting_payment", "pending_approval", "unknown"];
  const openVisits = scoped
    .filter((item) => OPEN_STATES.includes(item.status))
    .sort((a, b) => a.time.localeCompare(b.time));
  const timeline = openVisits.slice(0, 10);

  /**
   * Whether this person may take this step on this visit.
   *
   * The API answers that per row, and its answer is the one that counts: a start is the
   * visit's own doctor's and only once the money is in, which a screen cannot work out
   * from a role. The capability is only the fallback for a row the API sends no map for,
   * and for a clinical act that fallback is the clinician, never the desk.
   */
  const may = (visit: Visit, action: string, fallback: boolean): boolean =>
    typeof visit.can[action] === "boolean" ? visit.can[action] === true : fallback;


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
        answer.message ?? (answer.status === 403 ? "هذا الإجراء ليس من صلاحيتك على هذه الزيارة." : "تعذّر الانتقال."),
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


  // The order a centre is built in: a branch, the people, what they offer, the week they
  // offer it in. Read from the API - the branches the centre has and the catalogue it
  // published - so the list cannot claim a step is done that the server has not got.
  const centre = useCentre(providerId);
  const catalogue = useCatalogue(providerId);
  const firstRun = useMemo(() => {
    if (centre.centre === null || catalogue.state !== "ready") return null;
    if (profile.patient) return null;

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
        // A service on its own is not a bookable thing: the desk needs a price to
        // collect and the reference needs a letter, so the step counts only an offering
        // that has both. Counting any offering let a centre look ready with a service
        // nobody could be charged for.
        key: "services",
        title: "أضف خدمة بسعر وحرف",
        hint: "السعر كي تحصّل الاستقبال، والحرف الذي تبدأ به أرقام الحجوزات. بدونهما لا يمكن حجز الطبيب.",
        action: "أضف خدمة",
        href: "/app/services",
        done: catalogue.data.offerings.some((offering) => {
          if (offering.priceMinor === null) return false;

          const service = catalogue.data.services.find((one) => one.id === offering.serviceId);

          return service !== undefined && service.letter !== null && service.letter !== "";
        }),
      },
      {
        key: "week",
        title: "انشر أسبوع الطبيب",
        hint: "الأسبوع المنشور هو ما تُولَّد منه المواعيد المتاحة للحجز.",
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
  }, [centre.centre, catalogue.state, catalogue.data, profile.patient]);

  return (
    <div className="page-enter">
      {/* The day opens on its numbers: no greeting, no date line, no strip about where the
          figures come from, and no button left hanging from the row that carried them. */}
      {/* The figures below are drawn from the day's list: when that read fails or stops
          updating, the screen says so rather than drawing zeros with confidence. */}
      <DataNotice state={visitsState} staleSince={staleSince} onRetry={reloadVisits} what="مواعيد اليوم" />

      {profile.readOnly ? (
        <div className="mb-4 border-s-2 border-[var(--muted)] ps-2 text-[12px] font-semibold text-[var(--muted-strong)]">
          وصول قراءة فقط: يمكنك مراجعة الأرقام والتقارير، لكن أزرار التنفيذ معطّلة لهذا الدور.
        </div>
      ) : null}

      {firstRun !== null ? (
        // One line of steps, not four cards: the checklist is a reminder of what is
        // missing, and it should cost the day's work one row, not the top of the screen.
        <div className="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2 border-y border-[var(--line)] py-2">
          <span className="text-[12px] font-semibold text-[var(--ink)]">جهّز مركزك</span>
          <span className="text-[12px] text-[var(--muted)]">
            {firstRun.done} من {firstRun.steps.length}
          </span>
          <span className="h-4 w-px bg-[var(--line)]" />
          <ol className="flex flex-wrap items-center gap-x-3 gap-y-1">
            {firstRun.steps.map((step, index) => (
              <li key={step.key} className="flex items-center gap-1.5">
                <span
                  className={`grid size-4 place-items-center rounded-full text-[12px] font-bold ${
                    step.done ? "bg-[var(--brand)] text-[var(--brand-on)]" : "border border-[var(--line-strong)] text-[var(--muted)]"
                  }`}
                >
                  {step.done ? <Check size={10} strokeWidth={3} /> : index + 1}
                </span>
                {step.done ? (
                  <span className="text-[12px] text-[var(--muted)]">{step.title}</span>
                ) : (
                  <Link href={step.href} className="text-[12px] font-semibold text-[var(--brand)] hover:underline">
                    {step.title}
                  </Link>
                )}
              </li>
            ))}
          </ol>
        </div>
      ) : null}

      {/* The day's figures, on one line: a label, the number, and nothing else. A card
          per number turned the screen into a wall of boxes and pushed the visits, which
          are what the desk actually works on, below the fold. */}
      <div className="mb-4 grid grid-cols-2 gap-x-6 gap-y-3 border-b border-[var(--line)] pb-3 sm:flex sm:flex-wrap sm:gap-x-10">
        {showVisitStats ? (
          <Figure label={isDoctor ? "مرضاك اليوم" : "مواعيد اليوم"} value={number(scoped.length)} />
        ) : null}
        {showVisitStats && waiting > 0 ? <Figure label="في الانتظار الآن" value={number(waiting)} /> : null}
        {showMoney ? <Figure label="إيراد اليوم" value={money(revenue)} /> : null}
        {extraClinical && completed > 0 ? <Figure label="سجلات اليوم" value={number(completed)} /> : null}
        {isAccountant && paidCount > 0 ? <Figure label="إيصالات اليوم" value={number(paidCount)} /> : null}
        {isAccountant && revenue + pendingAmount > 0 ? (
          <Figure label="نسبة التحصيل" value={percent((revenue / Math.max(1, revenue + pendingAmount)) * 100)} />
        ) : null}
        {(showOps || showMoney) && (isAccountant ? pendingAmount > 0 : scoped.length > 0) ? (
          <Figure
            label={isAccountant ? "مستحقات معلّقة" : "نسبة الالتزام"}
            value={isAccountant ? money(pendingAmount) : attendance === null ? "—" : percent(attendance)}
          />
        ) : null}
      </div>

      {/* main grid */}
      <div className="mt-4 grid gap-6 [&>*]:min-w-0 xl:grid-cols-12 xl:items-start">
        {/* The day queue is the desk's own tool, so it owns the wide column and
            everything else - approvals, the week, the day's notices - sits beside it in
            the narrow one. Nothing may flow under the queue: with one appointment the
            queue is one row, and a panel beneath it reads as a second queue. */}
        <div className="min-w-0 xl:col-span-8">
        {unrecorded.length === 0 ? null : (
          <section className="mb-4 border-t border-[var(--line)] pt-4">
            <div className="mb-1 flex min-w-0 items-baseline gap-3">
              <h2 className="shrink-0 text-[15px] font-semibold text-[var(--ink)]">بحاجة إلى تسجيل</h2>
              <span className="min-w-0 truncate text-[12px] text-[var(--muted)]">
                {unrecorded.length} زيارة مرّ وقتها ولم تُسجَّل نتيجتها
              </span>
            </div>
            {unrecorded.map((item) => (
              <div
                key={item.id}
                className="flex min-h-11 flex-wrap items-center gap-3 border-b border-[var(--line-soft)] py-1.5"
              >
                <span className="w-[86px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[var(--muted)]">
                  {dayLabel(item.date, item.timezone)} · {time12(item.time)}
                </span>
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[14px] text-[var(--ink)]">{item.patientName}</p>
                  <p className="mt-0.5 truncate text-[12px] text-[var(--muted)]">
                    {item.serviceName} · {item.doctorName}
                  </p>
                </div>
                {reminded[item.id] === undefined ? (
                  <button
                    type="button"
                    onClick={() => void remind(item)}
                    disabled={reminding === item.id}
                    className="btn btn-ghost btn-sm shrink-0"
                  >
                    {reminding === item.id ? "…" : "تذكير"}
                  </button>
                ) : (
                  <span className="shrink-0 text-[12px] text-[var(--muted)]">{reminded[item.id]}</span>
                )}
                <button type="button" onClick={() => setOpenVisit(item)} className="btn btn-soft btn-sm shrink-0">
                  سجّل النتيجة
                </button>
              </div>
            ))}
          </section>
        )}

        <section className="border-t border-[var(--line)] pt-4">
          <div className="mb-1 flex min-w-0 items-baseline gap-3">
            <h2 className="shrink-0 text-[15px] font-semibold text-[var(--ink)]">
              {isDoctor ? "مرضاك اليوم" : isAccountant ? "مواعيد بانتظار التحصيل" : "خط اليوم"}
            </h2>
            <span className="min-w-0 truncate text-[12px] text-[var(--muted)]">
              {isDoctor ? "مرتبة حسب موعد الزيارة" : isBooking ? branchName(branchId) : "كل الفروع"}
            </span>
            <Link href="/app/appointments" className="flex shrink-0 items-center gap-1 whitespace-nowrap text-[12px] font-semibold text-[var(--muted-strong)] hover:text-[var(--brand)]">
              عرض الكل <ChevronLeft size={14} />
            </Link>
          </div>

          {/* The columns are named once, and every row keeps to those widths, so a single
              appointment reads as a row of a table rather than a card floating in space. */}
          <div className="hidden items-center gap-3 border-b border-[var(--line)] pb-1.5 text-[12px] text-[var(--muted)] sm:flex">
            <span className="w-[54px] shrink-0 sm:w-[72px]">الوقت</span>
            <span className="min-w-0 flex-1">المريض</span>
            <span className="w-[88px] shrink-0">الحالة</span>
            {/* Money is not the doctor's business: his queue carries the visit, not the
                bill, and the column is not drawn for him at all. */}
            {isDoctor ? null : <span className="w-[80px] shrink-0 text-end">المستحق</span>}
            <span className="w-[60px] shrink-0 text-end sm:w-[84px]">إجراء</span>
          </div>
          <div>
            {timeline.map((item) => {
              const patientName = item.patientName;
              const doctorName = item.doctorName;
              const serviceName = item.serviceName;
              const due = item.dueMinor;
              return (
                <div key={item.id} className="flex min-h-11 items-center gap-3 border-b border-[var(--line-soft)] py-1.5">
                  {/* The hour has a column of its own and never wraps into the name. */}
                  <span className="w-[54px] shrink-0 whitespace-nowrap text-[14px] font-semibold tabular-nums text-[var(--ink)] sm:w-[72px]">
                    {time12(item.time)}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-[14px] text-[var(--ink)]">{patientName}</p>
                    <p className="mt-0.5 truncate text-[12px] text-[var(--muted)]">
                      {serviceName} · {doctorName}
                    </p>
                    {/* On the phone the state takes its own line: there is no column to
                        spare for it, and the row still has to say it. */}
                    <span
                      className={`mt-0.5 block text-[12px] sm:hidden ${
                        item.status === "in_progress" ? "font-semibold text-[var(--brand)]" : "text-[var(--muted)]"
                      }`}
                    >
                      {visitState(item.status, item.confirmation).label}
                    </span>
                  </div>
                  {/* The word is the state, and under it the clock that proves it: when the
                      patient arrived, when the doctor took them, or that the hour went by
                      with nobody there. Only the visit happening now takes the colour. */}
                  <span
                    className={`hidden w-[88px] shrink-0 text-[12px] sm:block ${
                      item.status === "in_progress"
                        ? "font-semibold text-[var(--brand)]"
                        : late(item)
                          ? "font-semibold text-[var(--alert)]"
                          : "text-[var(--muted)]"
                    }`}
                  >
                    {item.status === "in_progress"
                      ? "عند الدكتور"
                      : late(item)
                        ? "تأخّر"
                        : visitState(item.status, item.confirmation).label}
                    {presenceNote(item) === null ? null : (
                      <span className="mt-0.5 block text-[11px] font-normal text-[var(--muted)]">{presenceNote(item)}</span>
                    )}
                  </span>
                  {/* Money only where there is money: an empty cell says nothing owed. */}
                  {isDoctor ? null : (
                    <span className="hidden w-[80px] shrink-0 text-end text-[14px] tabular-nums text-[var(--ink)] sm:block">
                      {due === null ? <span className="text-[12px] text-[var(--muted)]">بلا سعر</span> : due > 0 ? money(due) : null}
                    </span>
                  )}
                  <span className="w-[60px] shrink-0 text-end sm:w-[84px]">
                    {!profile.readOnly && may(item, "start", isDoctor && showClinical) && item.status === "checked_in" ? (
                      <button
                        type="button"
                        onClick={() => void move(item, "start")}
                        disabled={busyVisit === item.id}
                        className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                      >
                        بدء
                      </button>
                    ) : isDoctor && showClinical ? (
                      // The note is the doctor's second door, offered once the visit is
                      // not waiting on him to start it: a row that needs his press says so
                      // instead of pointing him at a screen that does not.
                      <Link href="/app/records" className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
                        السجل
                      </Link>
                    ) : !profile.readOnly && may(item, "check_in", showOps) && item.status === "confirmed" ? (
                      <button
                        type="button"
                        onClick={() => void move(item, "check-in")}
                        disabled={busyVisit === item.id}
                        className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                      >
                        حضور
                      </button>
                    ) : !profile.readOnly && may(item, "start", isDoctor && showClinical) && item.status === "checked_in" ? (
                      <button
                        type="button"
                        onClick={() => void move(item, "start")}
                        disabled={busyVisit === item.id}
                        className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                      >
                        بدء
                      </button>
                    ) : canCollectMoney(profile) && item.billed !== false && due !== null && due > 0 && item.status !== "pending_approval" ? (
                      // The money is offered before the sentence about the doctor: a visit
                      // waiting unpaid is the desk's to settle, and a row that only said
                      // "waiting for the doctor" left the desk with nothing to press.
                      <button
                        type="button"
                        onClick={() => setCollecting(item)}
                        className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                      >
                        تحصيل
                      </button>
                    ) : item.status === "checked_in" ? (
                      // The owner has to know a visit is sitting unstarted; he is not the
                      // one who starts it, so the row states it instead of offering it.
                      <span className="whitespace-nowrap text-[12px] text-[var(--muted)]">بانتظار بدء الطبيب</span>
                    ) : !profile.readOnly && may(item, "complete", isDoctor && showClinical) && item.status === "in_progress" ? (
                      <button
                        type="button"
                        onClick={() => void move(item, "complete")}
                        disabled={busyVisit === item.id}
                        className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline disabled:opacity-40"
                      >
                        إنهاء
                      </button>
                    ) : null}
                  </span>
                </div>
              );
            })}
          </div>

          {/* Three different facts, three different sentences: a day still being read, a
              day with nothing booked, and a day whose visits have all ended or moved. The
              panel used to say "no appointments in this range" for all three, which is a
              sentence about the day that the day had not answered yet. */}
          {timeline.length === 0 && (visitsState === "loading" || visitsState === "idle") ? (
            <div className="flex min-h-[88px] items-center border-b border-[var(--line-soft)] py-3">
              <p className="text-[14px] text-[var(--muted)]">جارٍ قراءة مواعيد اليوم…</p>
            </div>
          ) : null}
          {timeline.length === 0 && visitsState === "ready" && scoped.length === 0 ? (
            <div className="flex min-h-[88px] items-center justify-between gap-3 border-b border-[var(--line-soft)] py-3">
              <div>
                <p className="text-[14px] text-[var(--ink)]">لا مواعيد في هذا النطاق.</p>
                <p className="mt-0.5 text-[12px] text-[var(--muted)]">أول موعد في اليوم يظهر هنا بساعته ومريضه وحالته.</p>
              </div>
              <Link href="/app/book" className="btn btn-soft btn-sm shrink-0">
                احجز موعدًا
              </Link>
            </div>
          ) : null}
          {timeline.length === 0 && visitsState === "ready" && scoped.length > 0 ? (
            <div className="flex min-h-[88px] items-center border-b border-[var(--line-soft)] py-3">
              <div>
                <p className="text-[14px] text-[var(--ink)]">لا مواعيد مفتوحة الآن.</p>
                <p className="mt-0.5 text-[12px] text-[var(--muted)]">
                  المواعيد التي انتهت أو نُقلت إلى موعد آخر لا تظهر هنا، وتبقى في إدارة المواعيد.
                </p>
              </div>
            </div>
          ) : null}
          {/* The link counts what the queue holds, not what the day holds: a moved visit
              is on the day's record but never in the queue, and a number that promised
              rows the panel does not show read as a missing row. */}
          {scoped.length > timeline.length ? (
            <Link
              href="/app/appointments"
              className="mt-2 inline-flex items-center gap-1 text-[12px] font-semibold text-[var(--muted-strong)] hover:text-[var(--brand)]"
            >
              {openVisits.length > timeline.length ? `عرض كل ${number(openVisits.length)} موعدًا` : "عرض كل المواعيد"}
              <ChevronLeft size={13} />
            </Link>
          ) : null}
        </section>
        </div>

        <div className="flex min-w-0 flex-col gap-6 xl:col-span-4">
          {showOps && approvals.length > 0 ? (
            <section className="border-t border-[var(--line)] pt-4">
              <div className="mb-1 flex items-baseline gap-2">
                <h2 className="text-[15px] font-semibold text-[var(--ink)]">بانتظار موافقتك</h2>
                <span className="text-[12px] tabular-nums text-[var(--muted)]">{approvals.length}</span>
              </div>
              <div>
                {approvals.slice(0, 2).map((item) => {
                  const patientName = item.patientName;
                  const doctorName = item.doctorName;
                  return (
                    <div key={item.id} className="flex min-h-11 items-center gap-3 border-b border-[var(--line-soft)] py-1.5">
                      <span className="w-[64px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[var(--muted)]">
                        {time12(item.time)}
                      </span>
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-[14px] text-[var(--ink)]">{patientName}</p>
                        <p className="mt-0.5 truncate text-[12px] text-[var(--muted)]">{doctorName}</p>
                      </div>
                      <span className="shrink-0 text-[14px] tabular-nums text-[var(--ink)]">{money(item.amountMinor)}</span>
                    </div>
                  );
                })}
              </div>
            </section>
          ) : null}
        {/* The week's revenue is a report, and the accountant's home is his queue: a home
            that has to scroll to reach its own footer is not a home. He reads the week on
            التقارير, which already carries it. */}
        {showMoney && !isAccountant ? (
          <section className="border-t border-[var(--line)] pt-4">
            <div className="mb-2 flex items-baseline justify-between gap-3">
              <div className="flex items-baseline gap-2">
                <h2 className="text-[15px] font-semibold text-[var(--ink)]">الإيراد الأسبوعي</h2>
                <p className="text-[12px] text-[var(--muted)]">
                  {weekRevenue.currency === ""
                    ? "من دفتر الحسابات — آخر ٧ أيام"
                    : `من دفتر الحسابات — آخر ٧ أيام، بـ${currencyLabel(weekRevenue.currency)}`}
                </p>
              </div>
            </div>
            {revenueSeries.reduce((sum, amount) => sum + amount, 0) === 0 ? (
              // Seven zeroes is not a chart: it is the absence of one. Words say it, and
              // the way to the ledger sits beside them.
              <div className="flex flex-wrap items-baseline gap-3 border-t border-[var(--line-soft)] pt-3">
                <p className="text-[14px] text-[var(--muted-strong)]">لا إيراد مسجّل في آخر ٧ أيام.</p>
                <Link href="/app/finance" className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
                  افتح المالية
                </Link>
              </div>
            ) : (
              // Seven numbers on rules, not a plot: the week's money is a fact the desk
              // reads, and a chart of it only ever drew a shape.
              <div className="border-t border-[var(--line-soft)]">
                {days.map((day, index) => (
                  <div key={day} className="flex items-baseline justify-between border-b border-[var(--line-soft)] py-2">
                    <span className="text-[12px] text-[var(--muted)]">
                      {index === days.length - 1 ? "اليوم" : shortDay(day)}
                    </span>
                    <span className="text-[14px] tabular-nums text-[var(--ink)]">
                      {money((revenueSeries[index] ?? 0) * 100, weekRevenue.currency)}
                    </span>
                  </div>
                ))}
              </div>
            )}
          </section>
        ) : null}

        {showOps && !showMoney ? (
          <section className="border-t border-[var(--line)] pt-4">
            <div className="mb-2 flex items-baseline gap-2">
              <h2 className="text-[15px] font-semibold text-[var(--ink)]">إيقاع الأسبوع</h2>
              <p className="text-[12px] text-[var(--muted)]">عدد المواعيد المسجلة يوميًا</p>
            </div>
            {weekSeries.every((count) => count === 0) ? (
              <Empty
                icon={<Stethoscope size={14} />}
                title="لا مواعيد مسجّلة في آخر ٧ أيام"
                action={
                  <Link href="/app/book" className="btn btn-soft btn-sm">
                    احجز موعدًا
                  </Link>
                }
              />
            ) : (
              <WeekBars
                data={days.map((day, index) => ({
                  day: index === days.length - 1 ? "اليوم" : shortDay(day),
                  appointments: weekSeries[index] ?? 0,
                }))}
              />
            )}
          </section>
        ) : null}

        <section className="border-t border-[var(--line)] pt-4">
          <div className="mb-1">
            <h2 className="text-[15px] font-semibold text-[var(--ink)]">
              {showAudit ? "آخر النشاطات" : "تنبيهات اليوم"}
            </h2>
          </div>
          {/* The column has to end inside the fold at 1280x720, because «كل التنبيهات»
              is the only way to the full list and it may not sit under the fold. The list
              is capped and scrolls in its own box; the way out stays below it. */}
          <div className="space-y-2">
            {showAudit
              ? auditLog.entries.slice(0, 5).map((entry) => {
                  // A recorded action the console has no Arabic for is a sentence, never the
                  // key: an English enum set in bold is the heaviest text on the page, and
                  // it tells the reader nothing they can use.
                  const words = AUDIT_LABEL[entry.action] ?? actionLabel(entry.action);
                  const unnamed = !(entry.action in AUDIT_LABEL) && words === "إجراء مسجَّل";

                  return (
                  <div key={entry.id} className="flex items-start gap-2.5">
                    <span className="mt-1.5 size-1.5 shrink-0 rounded-full bg-[var(--wash)]" />
                    <div className="min-w-0 flex-1">
                      <p className={`text-[12px] ${unnamed ? "font-normal text-[var(--muted)]" : "font-semibold text-[var(--ink-soft)]"}`}>{words}</p>
                      <p className="mt-0.5 text-[12px] text-[var(--muted)]">
                        {ENTITY_LABEL[entry.entityType] ?? "سجل"} · {(ROLE_LABEL as Record<string, string>)[entry.actorRole] ?? "موظف"} · {clock(entry.occurredAt)}
                      </p>
                    </div>
                  </div>
                  );
                })
              : [...inbox.items]
                  .sort((a, b) => b.createdAt.localeCompare(a.createdAt))
                  .slice(0, 3)
                  .map((item) => {
                    // The event's own key never reaches the screen: a type this build has
                    // no sentence for reads as «إشعار جديد» with a neutral line, and the
                    // list stays in the order it happened.
                    const said = notificationText(item.eventType, item.payload);

                    return (
                      <div key={item.id} className="flex items-start gap-2.5">
                        <span
                          title={item.readAt === null ? "غير مقروء" : "مقروء"}
                          className={`mt-1.5 size-1.5 shrink-0 rounded-full ${item.readAt === null ? "bg-[var(--brand)]" : "bg-[var(--wash)]"}`}
                        />
                        <div className="min-w-0 flex-1">
                          <p className="truncate text-[12px] font-semibold text-[var(--ink-soft)]">{said.title}</p>
                          {/* Two lines, then an ellipsis: a notice is cut by its own
                              sentence, never by the edge of the box it sits in. */}
                          <p className="mt-0.5 line-clamp-2 text-[12px] leading-5 text-[var(--muted)]">{said.body}</p>
                          <p className="mt-0.5 text-[12px] text-[var(--muted)]">{clock(item.createdAt)}</p>
                        </div>
                      </div>
                    );
                  })}
            {showAudit && auditLog.state === "ready" && auditLog.entries.length === 0 ? (
              <p className="text-[12px] text-[var(--muted)]">لا نشاط مسجّل بعد.</p>
            ) : null}
            {showAudit && auditLog.forbidden ? (
              <p className="text-[12px] text-[var(--muted)]">سجل النشاط يُعرض لمن يملك صلاحية المراجعة.</p>
            ) : null}
            {!showAudit && inbox.state === "ready" && inbox.items.length === 0 ? (
              <p className="text-[12px] text-[var(--muted)]">لا إشعارات اليوم.</p>
            ) : null}
          </div>
          {showAudit ? null : (
            <Link
              href="/app/notifications"
              className="mt-3 inline-flex items-center gap-1 text-[12px] font-medium text-[var(--muted)] transition hover:text-[var(--brand)]"
            >
              كل التنبيهات <ChevronLeft size={13} />
            </Link>
          )}
        </section>
        </div>
      </div>


      {/* collect modal */}
      {collecting ? <CollectModal appointment={collecting} onClose={() => setCollecting(null)} /> : null}

      {/* The visit behind «بحاجة إلى تسجيل», opened where the strip is: recording the
          outcome should not cost a trip to another screen. */}
      {openVisit === null ? null : (
        <AppointmentDrawer
          appointment={openVisit}
          onClose={() => setOpenVisit(null)}
          onMove={reloadVisits}
          providerId={providerId}
          readOnly={!canTransition(profile)}
        />
      )}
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
      <button type="button" aria-label="إغلاق" className="absolute inset-0 bg-[var(--ink)]/45 backdrop-blur-[2px]" onClick={onClose} />
      <div className="relative z-10 w-full max-w-[480px] rounded-t-[4px] bg-[var(--surface)] p-6 sm:rounded-[4px] sm:p-7">
        <div className="mb-5 flex items-start justify-between">
          <div>
            <p className="text-[12px] text-[var(--muted)]">تحصيل دفعة</p>
            <h2 className="mt-0.5 text-[15px] font-semibold text-[var(--ink)]">{appointment.patientName}</h2>
            <p className="mt-1 text-[12px] text-[var(--muted)]">
              {appointment.serviceName} · {appointment.doctorName} · {time12(appointment.time)}
            </p>
          </div>
          <button type="button" onClick={onClose} className="text-[12px] font-semibold text-[var(--muted)] hover:text-[var(--ink)]">
            إغلاق
          </button>
        </div>

        <div className="border-y border-[var(--line)] py-3">
          <div className="flex items-center justify-between">
            <span className="text-[12px] text-[var(--muted)]">المستحق</span>
            <span className="text-[24px] font-bold text-[var(--ink)]">{dueLabel(due)}</span>
          </div>
          <div className="mt-1 flex items-center justify-between text-[12px] text-[var(--muted)]">
            <span>سعر الخدمة {money(appointment.amountMinor)}</span>
            <span>{appointment.hasObligation ? "عليه مستحق" : "لا يوجد استحقاق على الزيارة"}</span>
          </div>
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
