"use client";

import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { CalendarCheck, CalendarClock, CheckCheck, UserRoundCheck, Wallet } from "lucide-react";
import { WeekBars } from "@/components/charts";
import { CardHead, DashCard, MiniCalendar, ProfileCard, StatCard, WelcomeBanner, type Trend } from "@/components/dashboard";
import { useSession, branchName } from "@/components/session";
import { StatusBadge } from "@/components/ui";
import { lastSevenDays, useTodayRevenue, useTodayVisits, useWeekCounts, useWeekRevenue } from "@/lib/visits";
import { money, number, time12 } from "@/lib/format";
import { ROLE_LABEL } from "@/lib/permissions";

/**
 * The manager's home.
 *
 * One screen that answers the questions a manager opens the console with: how many
 * visits today, how many have arrived, what came in, and what is next. Every figure is
 * read from the API for this centre and this branch - there is no sample number and no
 * placeholder that could be mistaken for one - and a figure the API has not answered yet
 * shows a dash rather than a zero.
 */
export function ManagerHome() {
  const { providerId, profile, branding, branchId, memberships, account, role } = useSession();
  const today = useTodayVisits(providerId, branchId);
  const revenue = useTodayRevenue(providerId);
  const week = useWeekCounts(providerId);
  const weekMoney = useWeekRevenue(providerId);

  // The clock is read after the first paint: a server render that bakes in today's date
  // is a page that shows yesterday's date for the first second of the morning.
  const [now, setNow] = useState<Date | null>(null);
  useEffect(() => setNow(new Date()), []);

  const visits = today.visits;
  const arrived = visits.filter(
    (visit) => visit.checkedInAt !== null || visit.status === "in_progress" || visit.status === "completed",
  ).length;
  const waiting = visits.filter((visit) => visit.status === "confirmed" || visit.status === "pending_approval").length;
  const missed = visits.filter((visit) => visit.status === "no_show").length;

  const weekTotal = Object.values(week.byDay).reduce((sum, value) => sum + value, 0);
  const weekMoneyTotal = Object.values(weekMoney.byDay).reduce((sum, value) => sum + value, 0);

  // A comparison needs something to compare with: one day of data is not a week's
  // average, and an arrow drawn from it is a made-up number wearing a percentage.
  const daysWithVisits = Object.values(week.byDay).filter((value) => value > 0).length;
  const comparable = daysWithVisits >= 3;

  const trendOf = (value: number, average: number): Trend => {
    if (!comparable || average <= 0) return null;

    const change = ((value - average) / average) * 100;

    return {
      direction: Math.abs(change) < 3 ? "flat" : change > 0 ? "up" : "down",
      percent: change,
      label: "مقارنة بمتوسط الأسبوع",
    };
  };

  const next = useMemo(
    () =>
      [...visits]
        .filter((visit) => visit.status !== "completed" && !visit.status.startsWith("cancelled"))
        .sort((left, right) => left.time.localeCompare(right.time))
        .slice(0, 5),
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
          year: "numeric",
        }).format(now);

  const managerName = account.name ?? branding.name ?? "مدير المركز";
  const branchLabel = branchName(branchId);
  const initials = (account.name ?? "م").trim().charAt(0);
  const roleLabel = role === null ? "مدير المركز" : (ROLE_LABEL[role] ?? "مدير المركز");
  const loaded = today.state !== "loading";

  return (
    <div className="grid gap-4">
      <WelcomeBanner greeting="أهلًا" name={managerName} date={dateLine}>
        <div className="flex flex-wrap items-center gap-x-5 gap-y-1 text-[12px]">
          <span className="rounded-full bg-[var(--brand-on)]/12 px-2 py-0.5 font-semibold">{branchLabel}</span>
          <span className="opacity-90">
            {loaded ? `${number(visits.length)} موعد اليوم` : "جارٍ تحميل اليوم…"}
          </span>
          <span className="opacity-90">
            {loaded ? `${number(arrived)} وصلوا` : ""}
            {loaded && waiting > 0 ? ` · ${number(waiting)} في الانتظار` : ""}
          </span>
        </div>
      </WelcomeBanner>

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          name="kpi-appointments"
          label="مواعيد اليوم"
          value={loaded ? number(visits.length) : "—"}
          hint="كل الفروع المصرّح بها"
          trend={loaded && weekTotal > 0 ? trendOf(visits.length, weekTotal / 7) : null}
          icon={<CalendarClock size={14} />}
        />
        <StatCard
          name="kpi-arrived"
          label="وصلوا"
          value={loaded ? number(arrived) : "—"}
          hint={loaded && visits.length > 0 ? `${number(Math.round((arrived / visits.length) * 100))}% من مواعيد اليوم` : "لا مواعيد بعد"}
          icon={<UserRoundCheck size={14} />}
        />
        <StatCard
          name="kpi-revenue"
          label="إيراد اليوم"
          value={revenue.state === "loading" ? "—" : money(revenue.net, weekMoney.currency || branding.currency || undefined)}
          hint="صافي المحصّل"
          trend={revenue.state === "loading" || weekMoneyTotal <= 0 ? null : trendOf(revenue.net, weekMoneyTotal / 7)}
          icon={<Wallet size={14} />}
        />
        <StatCard
          name="kpi-missed"
          label="لم يحضروا"
          value={loaded ? number(missed) : "—"}
          hint={loaded && waiting > 0 ? `${number(waiting)} لم يصلوا بعد` : "لا غياب مسجّل"}
          icon={<CheckCheck size={14} />}
        />
      </div>

      <div className="grid items-start gap-4 xl:grid-cols-3">
        <div className="grid gap-4 xl:col-span-2">
          <DashCard name="chart">
            <CardHead title="مواعيد الأسبوع" hint="آخر سبعة أيام، من واقع المواعيد المسجّلة" />
            {week.state === "loading" ? (
              <div className="h-[190px]" />
            ) : (
              <WeekBars data={weekSeries(week.byDay)} height={170} />
            )}
          </DashCard>

          <DashCard name="next">
            <CardHead
              title="التالي اليوم"
              hint={loaded ? `${number(visits.length)} موعد في يوم المركز` : undefined}
              action={<Link href="/app/appointments">كل المواعيد</Link>}
            />
            {next.length === 0 ? (
              <p className="py-6 text-center text-[12px] text-[var(--muted)]">
                {loaded ? "لا مواعيد متبقية اليوم." : "جارٍ التحميل…"}
              </p>
            ) : (
              <ul className="divide-y divide-[var(--line-soft)]">
                {next.map((visit) => (
                  <li key={visit.id} className="flex items-center gap-3 py-2">
                    <span className="w-14 shrink-0 text-[12px] font-semibold text-[var(--ink)]" dir="ltr">
                      {time12(visit.time)}
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-[12px] font-semibold text-[var(--ink)]">{visit.patientName}</span>
                      <span className="block truncate text-[11px] text-[var(--muted)]">
                        {visit.serviceName} · {visit.doctorName}
                      </span>
                    </span>
                    <StatusBadge status={visit.status} confirmation={visit.confirmation} />
                  </li>
                ))}
              </ul>
            )}
          </DashCard>

          <DashCard name="shortcuts">
            <CardHead title="اختصارات" />
            <div className="grid gap-1.5 text-[12px] font-semibold">
              <Link href="/app/appointments" className="rounded-[8px] px-2 py-1.5 text-[var(--ink)] hover:bg-[var(--brand-soft)]">
                مواعيد اليوم
              </Link>
              <Link href="/app/calls" className="rounded-[8px] px-2 py-1.5 text-[var(--ink)] hover:bg-[var(--brand-soft)]">
                مكالمات الكول سنتر
              </Link>
              <Link href="/app/finance" className="rounded-[8px] px-2 py-1.5 text-[var(--ink)] hover:bg-[var(--brand-soft)]">
                المالية والتحصيل
              </Link>
              <Link href="/app/settings" className="rounded-[8px] px-2 py-1.5 text-[var(--ink)] hover:bg-[var(--brand-soft)]">
                إعدادات المركز
              </Link>
            </div>
          </DashCard>
        </div>

        <div className="grid content-start gap-4">
          <ProfileCard
            name={managerName}
            role={roleLabel}
            branch={branchLabel}
            initials={initials}
            photoUrl={account.photoUrl}
          />

          <DashCard name="calendar">
            <CardHead title="الشهر" hint="نقطة تحت كل يوم فيه مواعيد" />
            <MiniCalendar anchor={now} counts={week.byDay} />
          </DashCard>

          <DashCard name="attendance">
            <CardHead title="حضور اليوم" hint="من وصل من مواعيد اليوم" />
            <div className="flex items-end gap-3">
              <span className="text-[26px] font-bold leading-none text-[var(--ink)]">
                {loaded && visits.length > 0 ? `${number(Math.round((arrived / visits.length) * 100))}%` : "—"}
              </span>
              <span className="pb-1 text-[12px] text-[var(--muted)]">
                {loaded ? `${number(arrived)} من ${number(visits.length)}` : ""}
              </span>
            </div>
            <div className="mt-3 h-2 overflow-hidden rounded-full bg-[var(--wash)]">
              <span
                className="block h-full rounded-full bg-[var(--brand)]"
                style={{ width: `${visits.length === 0 ? 0 : Math.round((arrived / visits.length) * 100)}%` }}
              />
            </div>
            <p className="mt-2 text-[11px] text-[var(--muted)]">
              {memberships.length === 0 ? "لا فروع مسجّلة" : `${number(memberships.length)} عضوية في هذا المركز`}
            </p>
          </DashCard>

        </div>
      </div>
    </div>
  );
}

/** The week's counts in the order the bars read: oldest day first, in Cairo's day. */
function weekSeries(byDay: Record<string, number>): { day: string; appointments: number }[] {
  // Seven bars always: a day with no visits is a zero, not a missing column, and a chart
  // that grows and shrinks with the data reads as a broken chart rather than a quiet day.
  return lastSevenDays().map((day) => ({ day: shortDay(day), appointments: byDay[day] ?? 0 }));
}

function shortDay(day: string): string {
  const [, month, date] = day.split("-");

  return `${Number(date)}/${Number(month)}`;
}
