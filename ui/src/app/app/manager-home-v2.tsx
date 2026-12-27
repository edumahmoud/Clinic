"use client";

import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { CalendarDays, MessagesSquare, Settings, Wallet } from "lucide-react";
import { WeekBars } from "@/components/charts";
import { CardHead, DashCard, MiniCalendar, StatCard } from "@/components/dashboard";
import { useSession, branchName } from "@/components/session";
import { StatusBadge } from "@/components/ui";
import { useAuditLog } from "@/lib/centre";
import { useTodayRevenue, useTodayVisits, useWeekCounts, useWeekRevenue, lastSevenDays } from "@/lib/visits";
import { money, number, time12 } from "@/lib/format";
import { actionLabel } from "@/lib/labels";

/**
 * The manager's home, second shape.
 *
 * The same figures as the first one, laid out the way a working screen is read: a short
 * strip of numbers, the day's own table beside the week's shape, then the month and what
 * happened last. Every block takes the height its content needs - an empty table is a
 * line, not a box - and nothing on the page is a number the API did not send.
 */
export function ManagerHomeV2() {
  const { providerId, branding, branchId, account } = useSession();
  const today = useTodayVisits(providerId, branchId);
  const revenue = useTodayRevenue(providerId);
  const week = useWeekCounts(providerId);
  const weekMoney = useWeekRevenue(providerId);
  const audit = useAuditLog(providerId);

  const [now, setNow] = useState<Date | null>(null);
  useEffect(() => setNow(new Date()), []);

  const visits = today.visits;
  const arrived = visits.filter(
    (visit) => visit.checkedInAt !== null || visit.status === "in_progress" || visit.status === "completed",
  ).length;
  const missed = visits.filter((visit) => visit.status === "no_show").length;
  const loaded = today.state !== "loading";
  const currency = weekMoney.currency || branding.currency || undefined;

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

  const arrivedShare = visits.length === 0 ? 0 : Math.round((arrived / visits.length) * 100);
  const name = account.name ?? branding.name ?? "مدير المركز";

  return (
    <div className="grid grid-cols-12 gap-3">
      {/* The banner carries the day and the four places a manager goes next, so the row
          under it is numbers rather than a second row of buttons. */}
      <section
        data-card="banner"
        className="col-span-12 grid grid-cols-12 items-center gap-3 rounded-[12px] bg-[linear-gradient(120deg,var(--brand)_0%,var(--brand-dark)_100%)] px-4 py-3 text-[var(--brand-on)] lg:col-span-9"
      >
        <div className="col-span-12 min-w-0 lg:col-span-5">
          <p className="text-[11px] opacity-85">{dateLine}</p>
          <p className="truncate text-[16px] font-bold leading-tight">أهلًا، {name}</p>
        </div>
        <div className="col-span-12 flex flex-wrap items-center gap-1.5 lg:col-span-7 lg:justify-end">
          <Link href="/app/appointments" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <CalendarDays size={12} /> مواعيد اليوم
          </Link>
          <Link href="/app/calls" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <MessagesSquare size={12} /> المكالمات
          </Link>
          <Link href="/app/finance" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <Wallet size={12} /> المالية
          </Link>
          <Link href="/app/settings" className="inline-flex items-center gap-1 rounded-full bg-[var(--brand-on)]/14 px-2.5 py-1 text-[11px] font-semibold">
            <Settings size={12} /> الإعدادات
          </Link>
        </div>
      </section>

      {/* The person, in the space the banner used to leave empty. */}
      <DashCard name="profile" className="col-span-12 flex items-center gap-2.5 lg:col-span-3">
        {account.photoUrl === null ? (
          <span className="grid size-9 shrink-0 place-items-center rounded-full bg-[var(--brand-soft)] text-[13px] font-bold text-[var(--brand)]">
            {name.trim().charAt(0)}
          </span>
        ) : (
          <img src={account.photoUrl} alt="" className="size-9 shrink-0 rounded-full object-cover" />
        )}
        <div className="min-w-0">
          <p className="truncate text-[12px] font-bold text-[var(--ink)]">{name}</p>
          <p className="truncate text-[11px] text-[var(--muted)]">مدير المركز · {branchName(branchId)}</p>
        </div>
      </DashCard>

      {/* Four numbers in one strip: a card each would be four boxes around four words. */}
      <DashCard name="kpis" className="col-span-12 grid grid-cols-2 gap-0 py-0 sm:grid-cols-4">
        <Kpi label="مواعيد اليوم" value={loaded ? number(visits.length) : "—"} unit="موعد" first />
        <Kpi label="وصلوا" value={loaded ? number(arrived) : "—"} unit={loaded && visits.length > 0 ? `${number(arrivedShare)}% من اليوم` : "لم يبدأ اليوم"} />
        <Kpi
          label="إيراد اليوم"
          value={revenue.state === "loading" ? "—" : money(revenue.net, currency)}
          unit="صافي المحصّل"
        />
        <Kpi label="لم يحضروا" value={loaded ? number(missed) : "—"} unit="غياب مسجّل" />
      </DashCard>

      <DashCard name="schedule" className="col-span-12 lg:col-span-7">
        <div className="mb-2 flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="text-[13px] font-bold text-[var(--ink)]">اليوم بالساعات</h2>
            <p className="mt-0.5 text-[11px] text-[var(--muted)]">
              {loaded ? `${number(visits.length)} موعد في يوم المركز` : "جارٍ التحميل…"}
            </p>
          </div>
          <Ring share={arrivedShare} label={`${number(arrived)} من ${number(visits.length)}`} />
        </div>

        {schedule.length === 0 ? (
          <p className="py-2 text-[12px] text-[var(--muted)]">
            {loaded ? "لا مواعيد مسجّلة اليوم." : "جارٍ التحميل…"}
          </p>
        ) : (
          <table className="w-full text-start text-[12px]">
            <thead>
              <tr className="text-[11px] text-[var(--muted)]">
                <th className="w-16 pb-1 text-start font-semibold">الوقت</th>
                <th className="pb-1 text-start font-semibold">المريض</th>
                <th className="pb-1 text-start font-semibold">الخدمة</th>
                <th className="pb-1 text-start font-semibold">الطبيب</th>
                <th className="pb-1 text-start font-semibold">الحالة</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--line-soft)]">
              {schedule.map((visit) => (
                <tr key={visit.id} className="align-middle">
                  <td className="w-16 whitespace-nowrap border-e border-[var(--line-soft)] py-1.5 pe-3 font-semibold text-[var(--ink)]">
                    <span dir="ltr">{time12(visit.time)}</span>
                  </td>
                  <td className="py-1.5 pe-2 text-[var(--ink)]">
                    <span className="block max-w-[170px] truncate">{visit.patientName}</span>
                  </td>
                  <td className="py-1.5 pe-2 text-[var(--muted)]">
                    <span className="block max-w-[130px] truncate">{visit.serviceName}</span>
                  </td>
                  <td className="py-1.5 pe-2 text-[var(--muted)]">
                    <span className="block max-w-[120px] truncate">{visit.doctorName}</span>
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
        ) : (
          <WeekBars data={weekSeries(week.byDay)} height={150} barGap={6} />
        )}
      </DashCard>

      <DashCard name="calendar" className="col-span-12 lg:col-span-4">
        <CardHead title="الشهر" hint="نقطة تحت كل يوم فيه مواعيد" />
        <MiniCalendar anchor={now} counts={week.byDay} />
      </DashCard>

      <DashCard name="activity" className="col-span-12 lg:col-span-8">
        <CardHead title="آخر ما حدث" hint="من سجل المركز" action={<Link href="/app/reports">التقارير</Link>} />
        {audit.entries.length === 0 ? (
          <p className="py-2 text-[12px] text-[var(--muted)]">{audit.state === "loading" ? "جارٍ التحميل…" : "لا نشاط مسجّل بعد."}</p>
        ) : (
          <ul className="divide-y divide-[var(--line-soft)]">
            {audit.entries.slice(0, 4).map((entry) => (
              <li key={entry.id} className="flex items-center justify-between gap-3 py-1.5 text-[12px]">
                <span className="truncate text-[var(--ink)]">{actionLabel(entry.action)}</span>
                <span className="shrink-0 text-[11px] text-[var(--muted)]" dir="ltr">
                  {clock(entry.occurredAt)}
                </span>
              </li>
            ))}
          </ul>
        )}
      </DashCard>
    </div>
  );
}

/** One figure in the strip: the number is the loud thing, the label sits under it. */
function Kpi({
  label,
  value,
  unit,
  first = false,
}: {
  label: string;
  value: string;
  unit: string;
  first?: boolean;
}) {
  return (
    <div className={`py-3 ${first ? "" : "border-s border-[var(--line-soft)] ps-3"} pe-3`}>
      <p className="text-[11px] font-semibold text-[var(--muted)]">{label}</p>
      <p className="mt-0.5 text-[22px] font-bold leading-none text-[var(--ink)]">{value}</p>
      <p className="mt-1 truncate text-[11px] text-[var(--muted)]">{unit}</p>
    </div>
  );
}

/** How much of the day has arrived, as a ring: the number inside is the count itself. */
function Ring({ share, label }: { share: number; label: string }) {
  const radius = 15;
  const circumference = 2 * Math.PI * radius;

  return (
    <div className="flex shrink-0 items-center gap-1.5">
      <svg width="38" height="38" viewBox="0 0 38 38" aria-hidden>
        <circle cx="19" cy="19" r={radius} fill="none" stroke="var(--wash)" strokeWidth="4" />
        <circle
          cx="19"
          cy="19"
          r={radius}
          fill="none"
          stroke="var(--brand)"
          strokeWidth="4"
          strokeLinecap="round"
          strokeDasharray={`${(circumference * share) / 100} ${circumference}`}
          transform="rotate(-90 19 19)"
        />
      </svg>
      <span className="text-[11px] font-semibold text-[var(--muted)]">{label}</span>
    </div>
  );
}

function weekSeries(byDay: Record<string, number>): { day: string; appointments: number }[] {
  return lastSevenDays().map((day) => {
    const [, month, date] = day.split("-");

    return { day: `${Number(date)}/${Number(month)}`, appointments: byDay[day] ?? 0 };
  });
}

/** A moment, said as a clock time on the centre's own day. */
function clock(iso: string): string {
  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone: "Africa/Cairo",
    hour: "numeric",
    minute: "2-digit",
  }).format(new Date(iso.replace(" ", "T")));
}
