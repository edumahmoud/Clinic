"use client";

import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { CalendarDays, PhoneCall, UserRoundCheck, Wallet } from "lucide-react";
import { WeekBars } from "@/components/charts";
import { CardHead, DashCard, Kpi, LoadFailed, MiniCalendar, Ring } from "@/components/dashboard";
import { useSession, branchName } from "@/components/session";
import { StatusBadge } from "@/components/ui";
import { useCallWorklist, useTodayVisits, useWeekCounts, lastSevenDays } from "@/lib/visits";
import { number, time12 } from "@/lib/format";
import { canReadReports, postLabel } from "@/lib/permissions";

/**
 * The desk's home: the calls owed and the day in front of them.
 *
 * One permission shape covers the phone line and the front desk, so one home serves
 * both and names the post the member was hired into. The worklist is the API's own -
 * every booking still waiting for its confirmation call - so a call another employee
 * took has already left this list, and nothing here decides what a desk may see.
 */
export function DeskHome() {
  const { providerId, branding, branchId, profile, role } = useSession();
  const today = useTodayVisits(providerId, branchId);
  const worklist = useCallWorklist(providerId, branchId);
  // The desk has no `reports` grant: the week's numbers come from the list it reads.
  const week = useWeekCounts(providerId, profile !== null && canReadReports(profile));

  const [now, setNow] = useState<Date | null>(null);
  useEffect(() => setNow(new Date()), []);

  const visits = today.visits;
  const loaded = today.state === "ready" || today.state === "stale";
  const calls = worklist.visits;
  const arrived = visits.filter(
    (visit) => visit.checkedInAt !== null || visit.status === "in_progress" || visit.status === "completed",
  ).length;
  const missed = visits.filter((visit) => visit.status === "no_show").length;

  const due = useMemo(
    () => [...calls].sort((left, right) => `${left.date}${left.time}`.localeCompare(`${right.date}${right.time}`)).slice(0, 6),
    [calls],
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

  const post = postLabel(profile?.post, role ?? "booking_employee");

  return (
    <div className="grid grid-cols-12 items-start gap-3">
      <section
        data-card="banner"
        className="col-span-12 grid grid-cols-12 items-center gap-3 rounded-[12px] bg-[linear-gradient(120deg,var(--brand)_0%,var(--brand-dark)_100%)] px-4 py-3 text-[var(--brand-on)]"
      >
        <div className="col-span-12 min-w-0 lg:col-span-6">
          <p className="text-[11px] opacity-85">{dateLine}</p>
          <p className="truncate text-[16px] font-bold leading-tight">مكتب {post}</p>
        </div>
        <div className="col-span-12 flex flex-wrap items-center gap-1.5 lg:col-span-6 lg:justify-end">
          <Link href="/app/calls" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <PhoneCall size={12} /> المكالمات
          </Link>
          <Link href="/app/desk" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <UserRoundCheck size={12} /> مكتب الاستقبال
          </Link>
          <Link href="/app/book" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <CalendarDays size={12} /> حجز موعد
          </Link>
        </div>
      </section>


      <DashCard name="kpis" className="col-span-12 grid grid-cols-2 gap-0 py-0 sm:grid-cols-4">
        <Kpi label="مكالمات مستحقة" value={worklist.state === "loading" ? "—" : number(calls.length)} unit="في قائمة الانتظار" first />
        <Kpi label="مواعيد اليوم" value={loaded ? number(visits.length) : "—"} unit="موعد" />
        <Kpi label="وصلوا" value={loaded ? number(arrived) : "—"} unit={loaded && visits.length > 0 ? `${number(Math.round((arrived / visits.length) * 100))}% من اليوم` : "لم يبدأ اليوم"} />
        <Kpi label="لم يحضروا" value={loaded ? number(missed) : "—"} unit="غياب مسجّل" />
      </DashCard>

      <DashCard name="calls" className="col-span-12 lg:col-span-7">
        <div className="mb-2 flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="text-[13px] font-bold text-[var(--ink)]">المكالمات المستحقة</h2>
            <p className="mt-0.5 text-[11px] text-[var(--muted)]">الأقدم أولاً</p>
          </div>
          {/* The ring is the share of the day that has arrived, the same measure the
              manager's home draws, so a desk with no calls left does not show a closed
              ring for work that is not done. */}
          <Ring
            share={visits.length === 0 ? 0 : Math.round((arrived / visits.length) * 100)}
            label={`${number(arrived)} من ${number(visits.length)} وصلوا`}
          />
        </div>

        {worklist.state === "error" ? (
          <LoadFailed onRetry={worklist.reload} />
        ) : due.length === 0 ? (
          <div className="flex flex-col items-center justify-center gap-1 py-6 text-center">
            <PhoneCall size={18} className="text-[var(--muted)]" />
            <p className="text-[12px] text-[var(--muted)]">{worklist.state === "loading" ? "جارٍ التحميل…" : "لا مكالمات مستحقة الآن."}</p>
          </div>
        ) : (
          <table className="w-full text-start text-[12px]">
            <thead>
              <tr className="text-[11px] text-[var(--muted)]">
                <th className="w-16 pb-1 text-start font-semibold">الوقت</th>
                <th className="pb-1 text-start font-semibold">المريض</th>
                <th className="pb-1 text-start font-semibold">الهاتف</th>
                <th className="pb-1 text-start font-semibold">الحالة</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--line-soft)]">
              {due.map((visit) => (
                <tr key={visit.id}>
                  <td className="w-16 whitespace-nowrap border-e border-[var(--line-soft)] py-1.5 pe-3 font-semibold text-[var(--ink)]">
                    <span dir="ltr">{time12(visit.time)}</span>
                  </td>
                  <td className="py-1.5 pe-2 text-[var(--ink)]">
                    <span className="block max-w-[170px] truncate">{visit.patientName}</span>
                  </td>
                  <td className="py-1.5 pe-2 text-[var(--muted)]">
                    <span className="block max-w-[130px] truncate" dir="ltr">
                      {visit.patientPhone}
                    </span>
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
        <CardHead title="مواعيد الأسبوع" hint="آخر سبعة أيام" />
        {week.state === "loading" ? (
          <div className="h-[150px]" />
        ) : week.state === "error" ? (
          <LoadFailed onRetry={week.reload} />
        ) : (
          <WeekBars data={weekSeries(week.byDay)} height={150} barGap={6} />
        )}
      </DashCard>

      <DashCard name="calendar" className="col-span-12 lg:col-span-7">
        <CardHead title="الشهر" hint="نقطة تحت كل يوم فيه مواعيد" />
        <MiniCalendar anchor={now} counts={week.byDay} />
      </DashCard>

      <DashCard name="today" className="col-span-12 lg:col-span-5">
        <CardHead title="يوم المركز" hint="أقرب المواعيد" action={<Link href="/app/desk">مكتب الاستقبال</Link>} />
        <ul className="divide-y divide-[var(--line-soft)]">
          {visits
            .slice()
            .sort((left, right) => left.time.localeCompare(right.time))
            .slice(0, 4)
            .map((visit) => (
              <li
                key={visit.id}
                dir="rtl"
                style={{ display: "flex", flexDirection: "row" }}
                className="items-center gap-2 py-2 text-[12px]"
              >
                <span style={{ width: 64, flexShrink: 0 }} className="text-[11px] font-semibold text-[var(--muted)]">
                  <span dir="ltr">{time12(visit.time)}</span>
                </span>
                <span className="min-w-0 flex-1 truncate text-[var(--ink)]">
                  {visit.patientName} · {visit.doctorName}
                </span>
              </li>
            ))}
          {visits.length === 0 ? <li className="py-2 text-[12px] text-[var(--muted)]">{loaded ? "لا مواعيد اليوم." : "جارٍ التحميل…"}</li> : null}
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
