"use client";

import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { CalendarDays, ClipboardList, Stethoscope, Users } from "lucide-react";
import { WeekBars } from "@/components/charts";
import { CardHead, DashCard, Kpi, LoadFailed, MiniCalendar, Ring } from "@/components/dashboard";
import { useSession, branchName } from "@/components/session";
import { StatusBadge } from "@/components/ui";
import { useTodayVisits, useWeekVisits, lastSevenDays } from "@/lib/visits";
import { number, time12 } from "@/lib/format";

/**
 * The doctor's home.
 *
 * A doctor opens the console between patients, so the page is the day: who is waiting,
 * who is in the chair, and what has been finished. The API answers a doctor with their
 * own appointments only, so nothing here filters by doctor on the screen - the row a
 * doctor may not see is a row the API never sent.
 */
export function DoctorHome() {
  const { providerId, branding, branchId, profile } = useSession();
  const today = useTodayVisits(providerId, branchId);
  // A doctor's week is their own visits, read from the list they are allowed to read.
  // The provider's report is the manager's: it answers 403 for a doctor, and a chart
  // drawn from a refused call is a chart of nothing.
  const days = lastSevenDays();
  const week = useWeekVisits(providerId, days[0], branchId);
  const weekByDay = useMemo(() => {
    const counts: Record<string, number> = {};
    for (const visit of week.visits) counts[visit.date] = (counts[visit.date] ?? 0) + 1;
    return counts;
  }, [week.visits]);

  const [now, setNow] = useState<Date | null>(null);
  useEffect(() => setNow(new Date()), []);

  const visits = today.visits;
  const failed = today.state === "error";
  const loaded = today.state === "ready" || today.state === "stale";
  const waiting = visits.filter((visit) => visit.status === "checked_in").length;
  const inside = visits.filter((visit) => visit.status === "in_progress").length;
  const done = visits.filter((visit) => visit.status === "completed").length;
  const arrived = visits.filter(
    (visit) => visit.checkedInAt !== null || visit.status === "in_progress" || visit.status === "completed",
  ).length;

  const schedule = useMemo(
    () =>
      [...visits]
        .filter((visit) => !visit.status.startsWith("cancelled"))
        .sort((left, right) => left.time.localeCompare(right.time))
        .slice(0, 6),
    [visits],
  );

  const dateLine =
    now === null
      ? ""
      : new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
          timeZone: "Africa/Cairo",
          weekday: "long",
          day: "numeric",
          month: "long",
        }).format(now);

  const greeting = profile?.name ?? "دكتور";

  return (
    <div className="grid grid-cols-12 items-start gap-3">
      <section
        data-card="banner"
        className="col-span-12 grid grid-cols-12 items-center gap-3 rounded-[12px] bg-[linear-gradient(120deg,var(--brand)_0%,var(--brand-dark)_100%)] px-4 py-3 text-[var(--brand-on)]"
      >
        <div className="col-span-12 min-w-0 lg:col-span-6">
          <p className="text-[11px] opacity-85">{dateLine}</p>
          <p className="truncate text-[16px] font-bold leading-tight">يومك، {greeting}</p>
        </div>
        <div className="col-span-12 flex flex-wrap items-center gap-1.5 lg:col-span-6 lg:justify-end">
          <Link href="/app/appointments" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <CalendarDays size={12} /> مواعيدي
          </Link>
          <Link href="/app/patients" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <Users size={12} /> المرضى
          </Link>
          <Link href="/app/records" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <ClipboardList size={12} /> السجلات
          </Link>
        </div>
      </section>


      <DashCard name="kpis" className="col-span-12 grid grid-cols-2 gap-0 py-0 sm:grid-cols-4">
        <Kpi label="مواعيدي اليوم" value={loaded ? number(visits.length) : "—"} unit="موعد" first />
        <Kpi label="في الانتظار" value={loaded ? number(waiting) : "—"} unit="دخلوا العيادة" />
        <Kpi label="في العيادة" value={loaded ? number(inside) : "—"} unit="عندك الآن" />
        <Kpi label="انتهت" value={loaded ? number(done) : "—"} unit="زيارة مكتملة" />
      </DashCard>

      <DashCard name="schedule" className="col-span-12 lg:col-span-7">
        <div className="mb-2 flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="text-[13px] font-bold text-[var(--ink)]">يومك بالساعات</h2>
            <p className="mt-0.5 text-[11px] text-[var(--muted)]">مرتّبة بالساعة</p>
          </div>
          <Ring share={visits.length === 0 ? 0 : Math.round((arrived / visits.length) * 100)} label={`${number(arrived)} من ${number(visits.length)}`} />
        </div>

        {failed ? (
          <LoadFailed onRetry={today.reload} />
        ) : schedule.length === 0 ? (
          <div className="flex flex-col items-center justify-center gap-1 py-6 text-center">
            <CalendarDays size={18} className="text-[var(--muted)]" />
            <p className="text-[12px] text-[var(--muted)]">{loaded ? "لا مواعيد لك اليوم." : "جارٍ التحميل…"}</p>
          </div>
        ) : (
          <table className="w-full text-start text-[12px]">
            <thead>
              <tr className="text-[11px] text-[var(--muted)]">
                <th className="w-16 pb-1 text-start font-semibold">الوقت</th>
                <th className="pb-1 text-start font-semibold">المريض</th>
                <th className="pb-1 text-start font-semibold">الخدمة</th>
                <th className="pb-1 text-start font-semibold">الحالة</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--line-soft)]">
              {schedule.map((visit) => (
                <tr key={visit.id}>
                  <td className="w-16 whitespace-nowrap border-e border-[var(--line-soft)] py-1.5 pe-3 font-semibold text-[var(--ink)]">
                    <span dir="ltr">{time12(visit.time)}</span>
                  </td>
                  <td className="py-1.5 pe-2 text-[var(--ink)]">
                    <span className="block max-w-[170px] truncate">{visit.patientName}</span>
                  </td>
                  <td className="py-1.5 pe-2 text-[var(--muted)]">
                    <span className="block max-w-[140px] truncate">{visit.serviceName}</span>
                  </td>
                  <td className="py-1.5">
                    <StatusBadge status={visit.status} confirmation={visit.confirmation} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </DashCard>

      <DashCard name="chart" className="col-span-12 lg:col-span-5">
        <CardHead title="مواعيدي هذا الأسبوع" hint="آخر سبعة أيام" />
        {week.state === "loading" ? (
          <div className="h-[150px]" />
        ) : week.state === "error" ? (
          <LoadFailed onRetry={week.reload} />
        ) : (
          <WeekBars data={weekSeries(weekByDay)} height={150} barGap={6} />
        )}
      </DashCard>

      <DashCard name="calendar" className="col-span-12 lg:col-span-7">
        <CardHead title="الشهر" hint="نقطة تحت كل يوم فيه مواعيد" />
        <MiniCalendar anchor={now} counts={weekByDay} />
      </DashCard>

      <DashCard name="next" className="col-span-12 lg:col-span-5">
        <CardHead title="التالي" hint="أقرب المواعيد التي لم تنته" />
        <ul className="divide-y divide-[var(--line-soft)]">
          {schedule
            .filter((visit) => visit.status !== "completed")
            .slice(0, 4)
            .map((visit) => (
              <li key={visit.id} className="flex items-center justify-between gap-3 py-1.5 text-[12px]">
                <span className="truncate text-[var(--ink)]">{visit.patientName}</span>
                <span className="shrink-0 text-[11px] text-[var(--muted)]" dir="ltr">
                  {time12(visit.time)}
                </span>
              </li>
            ))}
          {schedule.filter((visit) => visit.status !== "completed").length === 0 ? (
            <li className="flex flex-col items-center justify-center gap-1 py-6 text-center">
              <CalendarDays size={18} className="text-[var(--muted)]" />
              <span className="text-[12px] text-[var(--muted)]">لا مواعيد متبقية اليوم.</span>
            </li>
          ) : null}
        </ul>
      </DashCard>
    </div>
  );
}

function weekSeries(byDay: Record<string, number>): { day: string; appointments: number }[] {
  return lastSevenDays().map((day) => {
    const [, month, date] = day.split("-");

    return { day: `${Number(date)}/${Number(month)}`, appointments: byDay[day] ?? 0 };
  });
}
