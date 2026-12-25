"use client";

import { CalendarRange, Download, TrendingUp, Users } from "lucide-react";
import { useState } from "react";
import { Figures } from "@/components/ui";
import { useSession } from "@/components/session";
import { useReports } from "@/lib/reports";
import { APPOINTMENT_COUNT, counted, money } from "@/lib/format";
import { symbolFor } from "@/lib/currency";
import { WeekBars } from "@/components/charts";

const RANGES: { id: string; label: string; days: number }[] = [
  { id: "today", label: "اليوم", days: 0 },
  { id: "week", label: "آخر ٧ أيام", days: 6 },
  { id: "month", label: "آخر ٣٠ يومًا", days: 29 },
];

const dayOffset = (days: number): string =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Cairo", year: "numeric", month: "2-digit", day: "2-digit" }).format(
    new Date(Date.now() - days * 86_400_000),
  );

/**
 * The centre's own numbers.
 *
 * Every figure here comes from the provider's report endpoints - the same service the
 * exports are built from - so this screen cannot disagree with a file taken from it.
 */
export default function ReportsPage() {
  const { providerId, branchId } = useSession();
  const [range, setRange] = useState("today");
  const days = RANGES.find((item) => item.id === range)?.days ?? 0;
  const { data, state, forbidden } = useReports(providerId, dayOffset(days), dayOffset(0), branchId);

  const status = data.appointments?.byStatus ?? {};
  const hasStatus = Object.keys(status).length > 0;
  const total = data.appointments?.total ?? 0;
  const noShow = status.no_show ?? 0;
  const cancelled = Object.entries(status)
    .filter(([key]) => key.startsWith("cancelled"))
    .reduce((sum, [, value]) => sum + value, 0);

  // A rate the read did not return prints nothing it can be read as: a zero rate is a
  // measurement, and only the API can report one.
  const rateText = (value: number | null | undefined): string =>
    value === null || value === undefined ? "—" : `${Math.round(value * 100)}%`;
  const rateWidth = (value: number | null | undefined): number =>
    value === null || value === undefined ? 0 : Math.min(100, value * 100);

  // The API builds the file from the same report the screen reads, so a download and the
  // numbers above it cannot disagree. The proxy passes the file through untouched.
  const exportHref = (format: "csv" | "pdf"): string =>
    providerId === null
      ? "#"
      : `/api/proxy/providers/${providerId}/reports/appointments/export?from=${dayOffset(days)}&to=${dayOffset(0)}&format=${format}`;

  const byDay = Object.entries(data.appointments?.byDay ?? {})
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([day, count]) => ({ day: day.slice(5).replace("-", "/"), appointments: count }));

  return (
    <div className="page-enter">
      {/* The range is the screen's question and the export is its one action; the two
          numbers that answer the question sit under the title as facts, not as badges. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">التقارير</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">
            {state === "loading" ? "جارٍ التحميل" : state === "error" || !hasStatus ? "—" : counted(total, APPOINTMENT_COUNT)}
          </span>
        </div>
        <a
          href={exportHref("csv")}
          download
          className="btn btn-primary btn-sm"
        >
          <Download size={14} />
          تصدير CSV
        </a>
      </header>

      <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
        <div className="flex items-center gap-1">
          {RANGES.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => setRange(item.id)}
              aria-pressed={item.id === range}
              className={`rounded-[4px] px-2.5 py-1 text-[12px] font-semibold ${
                item.id === range ? "bg-[var(--line-soft)] text-[var(--ink)]" : "text-[var(--muted-strong)] hover:bg-[var(--wash)]"
              }`}
            >
              {item.label}
            </button>
          ))}
        </div>
        <a href={exportHref("pdf")} download className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
          تصدير PDF
        </a>
        {state === "error" ? (
          <span className="text-[12px] font-semibold text-[var(--alert)]">
            {forbidden ? "التقارير تُعرض لمن يملك صلاحية التقارير في المركز." : "تعذّر تحميل التقارير"}
          </span>
        ) : null}
      </div>

      {/* A zero is a fact only when the read returned one: an empty status map is not a
          day with nothing in it, and drawing zeros over it is the failure this console
          keeps refusing. */}
      <Figures
        items={[
          { label: "المواعيد", value: state === "loading" ? "…" : state === "error" || !hasStatus ? "—" : String(total) },
          { label: "زيارات مكتملة", value: hasStatus ? String(status.completed ?? 0) : "—" },
          { label: "زيارات فائتة", value: hasStatus ? String(noShow) : "—" },
          { label: "ملغاة", value: hasStatus ? String(cancelled) : "—" },
        ]}
      />

      <div className="mt-4 grid gap-6 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="xl:col-span-7">
          <h2 className="mb-2 text-[15px] font-semibold text-[var(--ink)]">المواعيد يومًا بيوم</h2>
          {byDay.length === 0 ? (
            <p className="border-b border-[var(--line-soft)] py-8 text-[14px] text-[var(--muted)]">لا مواعيد في هذا النطاق.</p>
          ) : (
            <WeekBars data={byDay} />
          )}
        </section>

        <section className="xl:col-span-5">
          <h2 className="mb-2 text-[15px] font-semibold text-[var(--ink)]">المعدلات</h2>
          <div className="flex items-center gap-3 border-b border-[var(--line-soft)] py-2 text-[12px]">
            <span className="w-[130px] shrink-0 text-[var(--muted-strong)]">نسبة عدم الحضور</span>
            <div className="h-[3px] w-[120px] shrink-0 bg-[var(--line-soft)]">
              <div className="h-[3px] bg-[var(--brand)]" style={{ width: `${rateWidth(data.rates?.noShowRate)}%` }} />
            </div>
            <span className="font-semibold tabular-nums text-[var(--ink)]">{rateText(data.rates?.noShowRate)}</span>
          </div>
          <div className="flex items-center gap-3 border-b border-[var(--line-soft)] py-2 text-[12px]">
            <span className="w-[130px] shrink-0 text-[var(--muted-strong)]">نسبة الإلغاء</span>
            <div className="h-[3px] w-[120px] shrink-0 bg-[var(--line-soft)]">
              <div className="h-[3px] bg-[var(--brand)]" style={{ width: `${rateWidth(data.rates?.cancellationRate)}%` }} />
            </div>
            <span className="font-semibold tabular-nums text-[var(--ink)]">{rateText(data.rates?.cancellationRate)}</span>
          </div>

          <p className="mt-4 mb-1 text-[12px] font-semibold text-[var(--muted)]">المال في النطاق</p>
          {data.revenue.length === 0 ? (
            <p className="border-b border-[var(--line-soft)] py-3 text-[12px] text-[var(--muted)]">لا حركة مالية مسجّلة.</p>
          ) : (
            data.revenue.map((row) => (
              <div key={row.currency} className="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-[var(--wash)] py-1.5 text-[12px]">
                {/* The symbol the amounts beside it already use: a row that names the
                    currency twice, once as a code and once as a glyph, reads as two
                    different monies. One glyph, from the currency module. */}
                <span className="text-[var(--ink)]">{symbolFor(row.currency)}</span>
                <span className="tabular-nums text-[var(--muted)]">
                  {[
                    row.hasCollected ? `محصّل ${money(row.collected)}` : null,
                    row.hasNet ? `صافي ${money(row.net)}` : null,
                  ]
                    .filter((part) => part !== null)
                    .join(" · ") || "—"}
                </span>
              </div>
            ))
          )}
        </section>
      </div>
    </div>
  );
}
