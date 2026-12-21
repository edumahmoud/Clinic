"use client";

import {
  ArrowDownRight,
  CalendarRange,
  Download,
  FileSpreadsheet,
  FileText,
  TrendingUp,
  Users,
} from "lucide-react";
import { useState } from "react";
import { PageHeader, Progress, ReadOnlyBanner, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { appointments, doctors, payments, revenueWeek } from "@/lib/data";
import { money, percent } from "@/lib/format";
import { RevenueAreaChart, WeekBars } from "@/components/charts";

const RANGES = ["اليوم", "آخر ٧ أيام", "آخر ٣٠ يومًا", "هذا الشهر"];

export default function ReportsPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [range, setRange] = useState("اليوم");

  if (!profile) return null;

  const readOnly = profile.roles.includes("accountant");
  const total = payments.filter((item) => item.state === "paid").reduce((sum, item) => sum + item.amountMinor, 0);
  const noShow = appointments.filter((item) => item.status === "no_show").length;
  const noShowRate = (noShow / appointments.length) * 100;
  const avgTicket = total / Math.max(1, payments.filter((item) => item.state === "paid").length);

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="التقارير"
        title="تقارير المركز"
        subtitle="أرقام المركز من نفس مصدر الشاشة — التصدير CSV وPDF من نفس الخدمة."
        actions={
          <>
            <button type="button" onClick={() => toast("تصدير CSV", "ملف UTF-8 مع BOM لقراءة العربية.", "info")} className="btn btn-ghost">
              <FileSpreadsheet size={16} /> CSV
            </button>
            <button type="button" onClick={() => toast("تصدير PDF", "تقرير منسق — Unicode محدود في PDF.", "info")} className="btn btn-primary">
              <FileText size={16} /> PDF
            </button>
          </>
        }
      />

      {readOnly ? <ReadOnlyBanner /> : null}

      <div className="mb-4 flex flex-wrap gap-2">
        {RANGES.map((item) => (
          <button
            key={item}
            type="button"
            onClick={() => setRange(item)}
            className={`rounded-full px-4 py-2 text-[12.5px] font-semibold transition ${
              range === item ? "bg-[#0e5e57] text-white" : "border border-[#e6ebe6] bg-white text-[#5c6a64] hover:bg-[#f0f5f1]"
            }`}
          >
            {item}
          </button>
        ))}
        <span className="ms-auto flex items-center gap-1.5 rounded-xl border border-[#e6ebe6] bg-white px-3 py-2 text-[11px] font-semibold text-[#66736d]">
          <CalendarRange size={13} /> {range === "اليوم" ? "21 ديسمبر 2026" : range}
        </span>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {[
          { label: "إجمالي الإيراد", value: money(total), sub: "بعد الخصم والاسترداد", icon: TrendingUp, tone: "#0e8a74" },
          { label: "إجمالي المواعيد", value: String(appointments.length), sub: "في كل الفروع", icon: Users, tone: "#0e5e57" },
          { label: "متوسط قيمة الزيارة", value: money(avgTicket), sub: "لكل دفعة محصّلة", icon: CalendarRange, tone: "#3a7fc1" },
          { label: "نسبة عدم الحضور", value: percent(noShowRate), sub: `${noShow} من ${appointments.length}`, icon: ArrowDownRight, tone: "#dd6a56" },
        ].map((item) => {
          const Icon = item.icon;
          return (
            <div key={item.label} className="panel p-4">
              <div className="flex items-start justify-between">
                <div>
                  <p className="text-[11.5px] font-semibold text-[#66736d]">{item.label}</p>
                  <p className="mt-1.5 text-[23px] font-bold leading-none text-[#0b2321]">{item.value}</p>
                  <p className="mt-1.5 text-[10.5px] text-[#8b9690]">{item.sub}</p>
                </div>
                <span className="grid size-9 place-items-center rounded-xl" style={{ background: `${item.tone}14`, color: item.tone }}>
                  <Icon size={16} />
                </span>
              </div>
            </div>
          );
        })}
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-12">
        <section className="panel p-5 xl:col-span-7">
          <div className="mb-3 flex items-center justify-between">
            <div>
              <h2 className="text-[16px] font-bold text-[#0b2321]">الإيراد خلال الفترة</h2>
              <p className="mt-0.5 text-[11px] text-[#8b9690]">إجمالي القيود المؤكدة</p>
            </div>
            <ToneBadge tone="green">نمو 12%</ToneBadge>
          </div>
          <RevenueAreaChart data={revenueWeek} height={230} />
        </section>

        <section className="panel p-5 xl:col-span-5">
          <h2 className="text-[16px] font-bold text-[#0b2321]">حجم المواعيد</h2>
          <p className="mt-0.5 text-[11px] text-[#8b9690]">عدد الزيارات المسجلة يوميًا</p>
          <div className="mt-3">
            <WeekBars data={revenueWeek} height={230} />
          </div>
        </section>

        <section className="panel p-5 xl:col-span-12">
          <div className="mb-4 flex items-center justify-between">
            <div>
              <h2 className="text-[16px] font-bold text-[#0b2321]">الأداء حسب الطبيب</h2>
              <p className="mt-0.5 text-[11px] text-[#8b9690]">الزيارات، الالتزام، والإيراد</p>
            </div>
            <button type="button" onClick={() => toast("تم تنزيل التفاصيل", "CSV — الأداء حسب الطبيب.", "info")} className="btn btn-ghost btn-sm">
              <Download size={14} /> تنزيل
            </button>
          </div>
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>الطبيب</th>
                  <th>التخصص</th>
                  <th>المواعيد</th>
                  <th>مكتملة</th>
                  <th>الإيراد</th>
                  <th>الالتزام</th>
                  <th>التقييم</th>
                </tr>
              </thead>
              <tbody>
                {doctors.map((doctor) => {
                  const list = appointments.filter((item) => item.doctorId === doctor.id);
                  const done = list.filter((item) => item.status === "completed" || item.status === "in_progress").length;
                  const revenue = list.reduce((sum, item) => sum + item.paidMinor, 0);
                  return (
                    <tr key={doctor.id}>
                      <td className="text-[12.5px] font-bold text-[#26332e]">{doctor.name}</td>
                      <td className="text-[11.5px] text-[#66736d]">{doctor.specialty}</td>
                      <td className="text-[12.5px] font-semibold">{list.length}</td>
                      <td className="text-[12.5px] font-semibold">{done}</td>
                      <td className="text-[12.5px] font-bold text-[#0b2321]">{money(revenue)}</td>
                      <td>
                        <div className="flex items-center gap-2">
                          <Progress value={list.length ? (done / list.length) * 100 : 0} tone="green" height={6} />
                          <span className="w-9 text-[10.5px] font-semibold text-[#66736d]">
                            {percent(list.length ? (done / list.length) * 100 : 0)}
                          </span>
                        </div>
                      </td>
                      <td>
                        <span className="text-[11.5px] font-bold text-[#c98a24]">{doctor.rating}</span>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-2">
        <section className="panel p-5">
          <h2 className="text-[16px] font-bold text-[#0b2321]">أسباب عدم الحضور</h2>
          <div className="mt-4 space-y-3.5">
            {[
              { label: "المريض لم يحضر", value: 60, tone: "coral" },
              { label: "ظرف طارئ", value: 25, tone: "amber" },
              { label: "خطأ في الموعد", value: 15, tone: "sky" },
            ].map((row) => (
              <div key={row.label}>
                <div className="mb-1.5 flex items-center justify-between text-[11.5px]">
                  <span className="font-semibold text-[#4c5b55]">{row.label}</span>
                  <span className="font-bold text-[#0b2321]">{row.value}%</span>
                </div>
                <Progress value={row.value} tone={row.tone} height={7} />
              </div>
            ))}
          </div>
        </section>

        <section className="panel p-5">
          <h2 className="text-[16px] font-bold text-[#0b2321]">مصدر الحجوزات</h2>
          <div className="mt-4 space-y-3">
            {[
              { label: "التطبيق", count: appointments.filter((item) => item.channel === "التطبيق").length, color: "#0e5e57" },
              { label: "الاستقبال", count: appointments.filter((item) => item.channel === "الاستقبال").length, color: "#3a7fc1" },
              { label: "الهاتف", count: 0, color: "#c98a24" },
            ].map((row) => {
              const pct = appointments.length ? (row.count / appointments.length) * 100 : 0;
              return (
                <div key={row.label} className="flex items-center gap-3">
                  <span className="size-2.5 rounded-full" style={{ background: row.color }} />
                  <span className="flex-1 text-[12px] font-semibold text-[#4c5b55]">{row.label}</span>
                  <span className="text-[11px] text-[#8b9690]">{row.count} حجز</span>
                  <div className="w-24">
                    <Progress value={pct} tone="green" height={6} />
                  </div>
                </div>
              );
            })}
          </div>
          <p className="mt-4 rounded-xl bg-[#f5f8f5] p-3 text-[11px] leading-5 text-[#77837d]">
            تقارير CSV تفتح العربية بشكل صحيح في Excel. PDF يقتصر على الحروف اللاتينية حاليًا.
          </p>
        </section>
      </div>
    </div>
  );
}
