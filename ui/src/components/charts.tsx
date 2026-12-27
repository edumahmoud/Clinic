"use client";

import {
  Area,
  AreaChart,
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts";
import type { AppointmentStatus } from "@/lib/types";
import { money } from "@/lib/format";

// The tooltip is part of the system like any other overlay: the same surface, the same
// hairline, radius 4, and the type step the rest of the console uses. Without a
// background the chart library paints it pure white, which is the one white left on a
// warm page and reads as a hole in the panel.
const tooltipStyle = {
  background: "var(--surface)",
  color: "var(--ink)",
  borderRadius: 4,
  border: "1px solid var(--line)",
  boxShadow: "var(--shadow-overlay)",
  fontFamily: "inherit",
  fontSize: 12,
  padding: "6px 8px",
  direction: "rtl" as const,
};

const tooltipItem = { color: "var(--ink)", fontSize: 12 };
const tooltipLabel = { color: "var(--muted)", fontWeight: 600, fontSize: 12, marginBottom: 2 };

export function RevenueAreaChart({
  data,
  currency,
  height = 210,
}: {
  data: { day: string; amount: number }[];
  currency?: string;
  height?: number;
}) {
  return (
    <ResponsiveContainer width="100%" height={height}>
      <AreaChart data={data} margin={{ top: 10, right: 6, left: -18, bottom: 0 }}>
        <defs>
          <linearGradient id="revFill" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor="var(--brand)" stopOpacity={0.32} />
            <stop offset="100%" stopColor="var(--brand)" stopOpacity={0.02} />
          </linearGradient>
          <linearGradient id="revStroke" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="var(--brand)" />
            <stop offset="100%" stopColor="var(--brand)" />
          </linearGradient>
        </defs>
        <CartesianGrid stroke="var(--line-soft)" strokeDasharray="4 6" vertical={false} />
        <XAxis
          dataKey="day"
          tick={{ fill: "var(--muted)", fontSize: 12 }}
          axisLine={false}
          tickLine={false}
          tickMargin={10}
          reversed
        />
        <YAxis
          tick={{ fill: "var(--muted)", fontSize: 12 }}
          axisLine={false}
          tickLine={false}
          tickFormatter={(value: number) => (value >= 1000 ? `${Math.round(value / 1000)}k` : `${Math.round(value)}`)}
          width={46}
        />
        <Tooltip
          contentStyle={tooltipStyle}
          formatter={(value: unknown) => [money(Number(Array.isArray(value) ? value[0] : (value ?? 0)) * 100, currency), "الإيراد"]}
          labelStyle={tooltipLabel}
          itemStyle={tooltipItem}
          cursor={{ stroke: "var(--line-strong)", strokeDasharray: "3 3" }}
        />
        <Area
          type="monotone"
          dataKey="amount"
          stroke="url(#revStroke)"
          strokeWidth={2.5}
          fill="url(#revFill)"
          activeDot={{ r: 5, fill: "var(--brand)", stroke: "#fff", strokeWidth: 2 }}
        />
      </AreaChart>
    </ResponsiveContainer>
  );
}

export function WeekBars({
  data,
  height = 190,
  barGap = 14,
}: {
  data: { day: string; appointments: number }[];
  height?: number;
  /** Space between bars: a narrow chart gives the bars more of it. */
  barGap?: number;
}) {
  // The axis reads in equal steps: a chart whose ticks are 0, 2, 5 makes the reader
  // measure the bars against a ruler with uneven marks.
  const highest = Math.max(1, ...data.map((row) => row.appointments));
  const step = Math.max(1, Math.ceil(highest / 4));
  const top = step * Math.ceil(highest / step);
  const ticks = Array.from({ length: top / step + 1 }, (_, index) => index * step);

  return (
    <ResponsiveContainer width="100%" height={height}>
      <BarChart data={data} margin={{ top: 8, right: 4, left: -20, bottom: 0 }} barCategoryGap={barGap}>
        <CartesianGrid stroke="var(--line-soft)" strokeDasharray="4 6" vertical={false} />
        <XAxis dataKey="day" tick={{ fill: "var(--muted)", fontSize: 12 }} axisLine={false} tickLine={false} tickMargin={8} reversed />
        <YAxis
          tick={{ fill: "var(--muted)", fontSize: 12 }}
          axisLine={false}
          tickLine={false}
          allowDecimals={false}
          domain={[0, top]}
          ticks={ticks}
          width={34}
        />
        <Tooltip
          contentStyle={tooltipStyle}
          formatter={(value: unknown) => [`${Array.isArray(value) ? value[0] : (value ?? 0)} موعد`, "المواعيد"]}
          labelStyle={tooltipLabel}
          itemStyle={tooltipItem}
          cursor={{ fill: "color-mix(in srgb, var(--brand) 10%, transparent)" }}
        />
        {/* The series wears the centre's colour, not the ink: near-black bars on warm
            paper read as the chart library's default rather than as this console. The
            hovered bar steps darker so the cursor still has something to say. */}
        <Bar
          dataKey="appointments"
          fill="var(--brand)"
          radius={0}
          maxBarSize={26}
          isAnimationActive={false}
          activeBar={{ fill: "var(--brand-dark)" }}
        />
      </BarChart>
    </ResponsiveContainer>
  );
}

const STATUS_COLORS: Record<string, string> = {
  confirmed: "var(--sky)",
  checked_in: "var(--violet)",
  in_progress: "var(--sky)",
  completed: "var(--brand)",
  pending_approval: "var(--amber)",
  no_show: "var(--muted)",
};

export function StatusDonut({
  data,
  total,
  label,
}: {
  data: { status: AppointmentStatus; count: number }[];
  total: number;
  label: string;
}) {
  return (
    <div className="flex items-center gap-6">
      <div className="relative h-[150px] w-[150px] shrink-0">
        <ResponsiveContainer width="100%" height="100%">
          <PieChart>
            <Pie
              data={data.map((entry) => ({ name: entry.status, value: entry.count }))}
              dataKey="value"
              nameKey="name"
              innerRadius={52}
              outerRadius={68}
              paddingAngle={3}
              cornerRadius={5}
              stroke="none"
            >
              {data.map((entry) => (
                <Cell key={entry.status} fill={STATUS_COLORS[entry.status] ?? "var(--line-strong)"} />
              ))}
            </Pie>
          </PieChart>
        </ResponsiveContainer>
        <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
          <p className="text-[25px] font-bold leading-none text-[var(--ink)]">{total}</p>
          <p className="mt-1 text-[12px] font-medium text-[var(--muted)]">{label}</p>
        </div>
      </div>
      <ul className="flex min-w-0 flex-1 flex-col gap-2.5">
        {data.map((entry) => (
          <li key={entry.status} className="flex items-center gap-2.5 text-[12px]">
            <span className="size-2.5 shrink-0 rounded-full" style={{ background: STATUS_COLORS[entry.status] }} />
            <span className="flex-1 text-[var(--muted-strong)]">{entry.status === "pending_approval" ? "بانتظار الموافقة" : entry.status === "checked_in" ? "تم الحضور" : entry.status === "in_progress" ? "في العيادة" : entry.status === "completed" ? "زيارة مكتملة" : entry.status === "no_show" ? "زيارة فائتة" : "حجز قائم"}</span>
            <span className="font-bold text-[var(--ink)]">{entry.count}</span>
          </li>
        ))}
      </ul>
    </div>
  );
}

export function MiniSpark({
  values,
  color = "var(--brand)",
  width = 96,
  height = 34,
}: {
  values: number[];
  color?: string;
  width?: number;
  height?: number;
}) {
  const max = Math.max(...values);
  const min = Math.min(...values);
  const range = max - min || 1;
  const step = width / Math.max(1, values.length - 1);
  const points = values
    .map((value, index) => `${(index * step).toFixed(1)},${(height - 3 - ((value - min) / range) * (height - 8)).toFixed(1)}`)
    .join(" ");
  return (
    <svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} className="overflow-visible" aria-hidden>
      <polyline points={points} fill="none" stroke={color} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
