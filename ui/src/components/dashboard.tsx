"use client";

import type { ReactNode } from "react";
import { ArrowDownRight, ArrowUpRight, Minus } from "lucide-react";
import { number } from "@/lib/format";

/**
 * The pieces a role's home is built from.
 *
 * One shape for every block - the same radius, the same hairline, the same quiet shadow -
 * so four different cards read as one surface rather than four widgets that met on a
 * page. Nothing here names a colour of its own: every fill and every word comes from the
 * centre's two colours and the tokens derived from them.
 */

export function DashCard({
  children,
  className = "",
  name,
}: {
  children: ReactNode;
  className?: string;
  /** A name for the measurement harness, so a screenshot can report each card's height. */
  name?: string;
}) {
  return (
    <section
      data-card={name}
      className={`rounded-[12px] border border-[var(--line)] bg-[var(--surface)] p-4 shadow-[0_1px_3px_rgba(34,30,24,0.06)] ${className}`}
    >
      {children}
    </section>
  );
}

export function CardHead({ title, hint, action }: { title: string; hint?: string; action?: ReactNode }) {
  return (
    <div className="mb-3 flex items-start justify-between gap-3">
      <div className="min-w-0">
        <h2 className="text-[13px] font-bold text-[var(--ink)]">{title}</h2>
        {hint === undefined ? null : <p className="mt-0.5 text-[12px] text-[var(--muted)]">{hint}</p>}
      </div>
      {action === undefined ? null : <div className="shrink-0 text-[12px] font-semibold text-[var(--brand)]">{action}</div>}
    </div>
  );
}

/**
 * A change worth pointing at, or nothing at all.
 *
 * The number only appears when there is a real thing to compare against: a card whose
 * comparison is missing shows no arrow rather than an invented one, and a card whose
 * change is a rounding error says so with a dash instead of a proud arrow.
 */
export type Trend = { direction: "up" | "down" | "flat"; percent: number; label: string } | null;

export function TrendChip({ trend }: { trend: Trend }) {
  if (trend === null) return null;

  const Icon = trend.direction === "up" ? ArrowUpRight : trend.direction === "down" ? ArrowDownRight : Minus;
  const tone =
    trend.direction === "flat"
      ? "bg-[var(--wash)] text-[var(--muted)]"
      : "bg-[var(--brand-soft)] text-[var(--brand)]";

  return (
    <span className={`inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 text-[11px] font-semibold ${tone}`}>
      <Icon size={11} />
      <span dir="ltr">{trend.direction === "flat" ? "ثابت" : `${number(Math.round(Math.abs(trend.percent)))}%`}</span>
    </span>
  );
}

export function StatCard({
  label,
  value,
  hint,
  trend,
  icon,
  name,
}: {
  label: string;
  value: string;
  hint?: string;
  trend?: Trend;
  icon?: ReactNode;
  name?: string;
}) {
  return (
    <DashCard name={name} className="flex flex-col gap-2">
      <div className="flex items-center justify-between gap-2">
        <span className="text-[12px] font-semibold text-[var(--muted)]">{label}</span>
        {icon === undefined ? null : (
          <span className="grid size-7 place-items-center rounded-[8px] bg-[var(--brand-soft)] text-[var(--brand)]">{icon}</span>
        )}
      </div>
      <span className="text-[26px] font-bold leading-none text-[var(--ink)]">{value}</span>
      <div className="flex min-h-[18px] items-center gap-1.5">
        <TrendChip trend={trend ?? null} />
        {hint === undefined ? null : <span className="truncate text-[11px] text-[var(--muted)]">{hint}</span>}
      </div>
    </DashCard>
  );
}

export function WelcomeBanner({
  greeting,
  name,
  date,
  children,
}: {
  greeting: string;
  name: string;
  date: string;
  children?: ReactNode;
}) {
  return (
    <section
      data-card="banner"
      className="relative overflow-hidden rounded-[14px] bg-[linear-gradient(120deg,var(--brand)_0%,var(--brand-dark)_100%)] p-5 text-[var(--brand-on)]"
    >
      {/* Two quiet discs, not a picture: the surface is the centre's colour, and a
          drawing behind the words would fight them on a narrow screen. */}
      <span aria-hidden className="pointer-events-none absolute -end-8 -top-10 size-40 rounded-full bg-[var(--brand-on)]/10" />
      <span aria-hidden className="pointer-events-none absolute -bottom-16 end-28 size-32 rounded-full bg-[var(--brand-on)]/5" />
      <p className="text-[12px] opacity-85">{date}</p>
      <h1 className="mt-1 text-[20px] font-bold leading-snug">
        {greeting}، {name}
      </h1>
      {children === undefined ? null : <div className="mt-3">{children}</div>}
    </section>
  );
}

/**
 * The month at a glance: today filled, and a dot under every day that has visits.
 *
 * The grid says its direction itself and every day is placed in a named column, so the
 * number under "ثلا" is the Tuesday whatever the page around it is doing: a month that
 * starts on a Tuesday leaves two empty cells at the start of its first row, which is the
 * right-hand side of the row.
 */
/**
 * A card whose read failed says so.
 *
 * A failure drawn as zero is worse than an empty screen: the reader believes the
 * number. Every home uses this, so a refused or broken call looks the same everywhere.
 */
export function LoadFailed({ onRetry }: { onRetry?: () => void }) {
  return (
    <div className="flex flex-col items-center justify-center gap-2 py-6 text-center">
      <p className="text-[12px] font-semibold text-[var(--ink)]">تعذّر تحميل البيانات</p>
      <p className="text-[11px] text-[var(--muted)]">فشل الاتصال، والأرقام غير معروضة كي لا تُقرأ خطأً.</p>
      {onRetry === undefined ? null : (
        <button
          type="button"
          onClick={onRetry}
          className="rounded-[8px] border border-[var(--line-strong)] px-2.5 py-1 text-[11px] font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)]"
        >
          إعادة المحاولة
        </button>
      )}
    </div>
  );
}

export function MiniCalendar({ anchor, counts }: { anchor: Date | null; counts: Record<string, number> }) {
  if (anchor === null) return <div className="h-[196px]" />;

  const year = anchor.getFullYear();
  const month = anchor.getMonth();
  const firstWeekday = new Date(year, month, 1).getDay();
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  // Whole weeks only: the grid is filled with the days either side of the month
  // so every cell lines up under its weekday name.
  const weeks = Math.ceil((firstWeekday + daysInMonth) / 7);

  const key = (day: number): string =>
    `${year}-${String(month + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;

  const monthName = new Intl.DateTimeFormat("ar-EG-u-nu-latn", { month: "long", year: "numeric" }).format(anchor);
  const weekdays = ["أحد", "اثن", "ثلا", "أرب", "خمي", "جمع", "سبت"];
  const columns = "repeat(7, minmax(0, 1fr))";

  return (
    <div>
      <p className="mb-2 text-[12px] font-semibold text-[var(--muted)]">{monthName}</p>
      <div dir="rtl" className="flex flex-col gap-2.5">
        <div style={{ display: "grid", gridTemplateColumns: columns, gap: 5 }} className="text-center">
          {weekdays.map((day, index) => (
            <span
              key={day}
              style={{ gridColumnStart: index + 1 }}
              className="text-[10px] font-semibold text-[var(--muted)]"
            >
              {day}
            </span>
          ))}
        </div>
        <div style={{ display: "grid", gridTemplateColumns: columns, gap: 5 }}>
          {Array.from({ length: weeks * 7 }, (_, index) => {
            const weekday = index % 7;
            const week = Math.floor(index / 7);
            const date = new Date(year, month, index - firstWeekday + 1);
            const inMonth = date.getMonth() === month;
            const day = date.getDate();
            const isToday = inMonth && day === anchor.getDate();
            const has = inMonth && (counts[key(day)] ?? 0) > 0;

            return (
              <span
                key={index}
                style={{
                  gridColumnStart: weekday + 1,
                  gridRowStart: week + 1,
                  background: isToday ? "var(--brand)" : "color-mix(in srgb, var(--wash) 70%, transparent)",
                  color: isToday ? "var(--brand-on)" : undefined,
                }}
                className={`flex h-12 flex-col items-center justify-center rounded-[8px] text-[11px] font-semibold ${
                  inMonth ? "" : "opacity-20"
                }`}
              >
                <span>{number(day)}</span>
                <span
                  aria-hidden
                  className="mt-1 size-1 rounded-full"
                  style={{ background: has ? (isToday ? "var(--brand-on)" : "var(--brand)") : "transparent" }}
                />
              </span>
            );
          })}
        </div>
      </div>
    </div>
  );
}

export function ProfileCard({
  name,
  role,
  branch,
  initials,
  photoUrl,
}: {
  name: string;
  role: string;
  branch: string;
  initials: string;
  photoUrl: string | null;
}) {
  return (
    <DashCard className="flex items-center gap-3">
      {photoUrl === null ? (
        <span className="grid size-11 shrink-0 place-items-center rounded-full bg-[var(--brand-soft)] text-[14px] font-bold text-[var(--brand)]">
          {initials}
        </span>
      ) : (
        <img src={photoUrl} alt="" className="size-11 shrink-0 rounded-full object-cover" />
      )}
      <div className="min-w-0">
        <p className="truncate text-[13px] font-bold text-[var(--ink)]">{name}</p>
        <p className="truncate text-[12px] text-[var(--muted)]">{role}</p>
        <p className="truncate text-[12px] text-[var(--muted)]">{branch}</p>
      </div>
    </DashCard>
  );
}

/** One figure in a strip: the number is the loud thing, the label sits under it. */
export function Kpi({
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

/**
 * A share, as a ring: a full grey track and an arc that is exactly the share.
 *
 * `pathLength` normalises the circle to a hundred units, so the dash is the percentage
 * itself - nothing drawn at zero, a closed circle at a hundred - and the arc cannot drift
 * from the number printed beside it.
 */
export function Ring({ share, label }: { share: number; label: string }) {
  const radius = 15;
  const share100 = Math.min(100, Math.max(0, Math.round(share)));

  return (
    <div className="flex shrink-0 items-center gap-1.5">
      <svg width="38" height="38" viewBox="0 0 38 38" aria-hidden>
        <circle cx="19" cy="19" r={radius} fill="none" stroke="var(--wash)" strokeWidth="4" />
        {share100 > 0 ? (
          <circle
            cx="19"
            cy="19"
            r={radius}
            fill="none"
            stroke="var(--brand)"
            strokeWidth="4"
            strokeLinecap="round"
            pathLength={100}
            strokeDasharray={`${share100} ${100 - share100}`}
            transform="rotate(-90 19 19)"
          />
        ) : null}
      </svg>
      <span className="text-[11px] font-semibold text-[var(--muted)]">{label}</span>
    </div>
  );
}
