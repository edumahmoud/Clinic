"use client";

import { CalendarRange, Download, TrendingUp, Users } from "lucide-react";
import { useState } from "react";
import { PageHeader, Progress } from "@/components/ui";
import { useSession } from "@/components/session";
import { useReports } from "@/lib/reports";
import { money, percent } from "@/lib/format";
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
  const { providerId } = useSession();
  const [range, setRange] = useState("today");
  const days = RANGES.find((item) => item.id === range)?.days ?? 0;
  const { data, state, forbidden } = useReports(providerId, dayOffset(days), dayOffset(0));

  const status = data.appointments?.byStatus ?? {};
  const total = data.appointments?.total ?? 0;
  const noShow = status.no_show ?? 0;
  const cancelled = Object.entries(status)
    .filter(([key]) => key.startsWith("cancelled"))
    .reduce((sum, [, value]) => sum + value, 0);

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
      <PageHeader
        eyebrow="التقارير"
        title="تقارير المركز"
        subtitle="الأرقام من تقارير المركز نفسها التي تُبنى منها ملفات التصدير."
      />

      <div className="mb-4 flex flex-wrap items-center gap-2">
        {RANGES.map((item) => (
          <button
            key={item.id}
            type="button"
            onClick={() => setRange(item.id)}
            className={
              item.id === range
                ? "rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white"
                : "rounded-xl border border-[#e6ebe6] bg-white px-3.5 py-2 text-[12.5px] font-semibold text-[#5c6a64] hover:bg-[var(--brand-soft)]"
            }
          >
            {item.label}
          </button>
        ))}
        <a
          href={exportHref("csv")}
          download
          className="ms-auto inline-flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-3 py-2 text-[12px] font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)]"
        >
          <Download size={13} />
          تصدير CSV
        </a>
        <a
          href={exportHref("pdf")}
          download
          className="inline-flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-3 py-2 text-[12px] font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)]"
        >
          <Download size={13} />
          تصدير PDF
        </a>
        {state === "error" ? (
          <span className="text-[11.5px] font-semibold text-[#a3432c]">
            {forbidden ? "التقارير تُعرض لمن يملك صلاحية التقارير في المركز." : "تعذّر تحميل التقارير"}
          </span>
        ) : null}
      </div>

      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        {[
          { label: "المواعيد", value: state === "loading" ? "…" : String(total), icon: CalendarRange, tone: "var(--brand)", bg: "var(--brand-soft)" },
          { label: "مكتملة", value: String(status.completed ?? 0), icon: TrendingUp, tone: "var(--brand)", bg: "var(--brand-soft)" },
          { label: "لم يحضر", value: String(noShow), icon: Users, tone: "#c98a24", bg: "#fbf1dd" },
          { label: "ملغاة", value: String(cancelled), icon: Users, tone: "#dd6a56", bg: "#fcece8" },
        ].map((card) => {
          const Icon = card.icon;

          return (
            <div key={card.label} className="panel flex items-center gap-3 p-4">
              <span className="grid size-11 place-items-center rounded-2xl" style={{ background: card.bg, color: card.tone }}>
                <Icon size={19} />
              </span>
              <div>
                <p className="text-[20px] font-bold leading-none text-[#0b2321]">{card.value}</p>
                <p className="mt-1 text-[11px] font-semibold text-[#77837d]">{card.label}</p>
              </div>
            </div>
          );
        })}
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <section className="panel p-5 xl:col-span-7">
          <h2 className="mb-3 text-[16.5px] font-bold text-[#0b2321]">المواعيد يومًا بيوم</h2>
          {byDay.length === 0 ? (
            <p className="py-8 text-center text-[13px] text-[#8b9690]">لا مواعيد في هذا النطاق.</p>
          ) : (
            <WeekBars data={byDay} />
          )}
        </section>

        <section className="panel p-5 xl:col-span-5">
          <h2 className="mb-3 text-[16.5px] font-bold text-[#0b2321]">المعدلات</h2>
          <div className="space-y-4">
            <div>
              <div className="mb-1.5 flex items-center justify-between text-[12px]">
                <span className="font-semibold text-[#4c5b55]">نسبة عدم الحضور</span>
                <span className="font-bold text-[#0b2321]">
                  {data.rates?.noShowRate === null || data.rates === null ? "—" : percent((data.rates.noShowRate ?? 0) * 100)}
                </span>
              </div>
              <Progress value={(data.rates?.noShowRate ?? 0) * 100} tone="amber" />
              <p className="mt-1 text-[10.5px] text-[#8b9690]">لم يحضر ÷ (مكتملة + لم يحضر)</p>
            </div>
            <div>
              <div className="mb-1.5 flex items-center justify-between text-[12px]">
                <span className="font-semibold text-[#4c5b55]">نسبة الإلغاء</span>
                <span className="font-bold text-[#0b2321]">
                  {data.rates === null ? "—" : percent((data.rates.cancellationRate ?? 0) * 100)}
                </span>
              </div>
              <Progress value={(data.rates?.cancellationRate ?? 0) * 100} tone="violet" />
              <p className="mt-1 text-[10.5px] text-[#8b9690]">الملغاة ÷ كل مواعيد النطاق</p>
            </div>

            <div className="border-t border-[#eef2ee] pt-3">
              <p className="mb-2 text-[12px] font-semibold text-[#4c5b55]">المال في النطاق</p>
              {data.revenue.length === 0 ? (
                <p className="text-[11.5px] text-[#8b9690]">لا حركة مالية مسجّلة.</p>
              ) : (
                data.revenue.map((row) => (
                  <div key={row.currency} className="flex items-center justify-between text-[12px]">
                    <span className="font-bold text-[#26332e]">{row.currency}</span>
                    <span className="text-[#77837d]">
                      محصّل {money(row.collected)} · صافي {money(row.net)}
                    </span>
                  </div>
                ))
              )}
            </div>
          </div>
        </section>
      </div>

      <p className="mt-4 rounded-xl border border-[#eef2ee] px-3 py-2 text-[11.5px] leading-5 text-[#8b9690]">
        الملف يخرج من نفس تقرير المواعيد لهذا النطاق ويُبنى على الخادم؛ الوسيط يمرّره بنوعه الأصلي فينزل من المتصفح.
      </p>
    </div>
  );
}
