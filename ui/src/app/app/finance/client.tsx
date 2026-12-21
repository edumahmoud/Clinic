"use client";

import {
  ArrowDownLeft,
  ArrowUpRight,
  Banknote,
  CircleDollarSign,
  Download,
  Landmark,
  LockKeyhole,
  Receipt,
  TrendingUp,
  Wallet,
} from "lucide-react";
import { useState } from "react";
import { PageHeader, Progress, ReadOnlyBanner, Tabs, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { appointments, patients, payments } from "@/lib/data";
import { canCollect } from "@/lib/permissions";
import { METHOD_LABEL, PAYMENT_STATE_LABEL, money, paymentTone } from "@/lib/format";
import { RevenueAreaChart } from "@/components/charts";

export default function FinancePage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [tab, setTab] = useState("ledger");

  if (!profile) return null;

  const canAct = canCollect(profile);
  const readOnly = !canAct;
  const collected = payments.filter((item) => item.state === "paid").reduce((sum, item) => sum + item.amountMinor, 0);
  const pending = appointments.reduce((sum, item) => sum + (item.amountMinor - item.paidMinor), 0);
  const refunds = 0;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المالية والتحصيل"
        title="دفتر اليوم"
        subtitle="كل القيود من دفتر الحسابات — لا يُعدّل رقم هنا، بل يُنشأ قيد جديد بمرجعه."
        actions={
          <>
            <button type="button" onClick={() => toast("تصدير دفتر اليوم", "CSV — كل القيود والإيصالات.", "info")} className="btn btn-ghost">
              <Download size={16} /> تصدير
            </button>
            {canAct ? (
              <button type="button" onClick={() => toast("تحصيل دفعة", "اختر موعدًا غير محصّل من الجدول.", "info")} className="btn btn-primary">
                <CircleDollarSign size={16} /> تحصيل
              </button>
            ) : null}
          </>
        }
      />

      {readOnly ? <ReadOnlyBanner /> : null}

      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">المحصّل اليوم</p>
              <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none text-[#0b2321] sm:text-[28px]">{money(collected)}</p>
              <p className="mt-2 flex items-center gap-1 text-[11px] text-[#0e8a74]">
                <TrendingUp size={12} /> {payments.filter((item) => item.state === "paid").length} دفعة
              </p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#eaf6f3] text-[#0e8a74]">
              <Banknote size={18} />
            </span>
          </div>
        </div>
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">مستحقات معلّقة</p>
              <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none text-[#0b2321] sm:text-[28px]">{money(pending)}</p>
              <p className="mt-2 text-[11px] text-[#b8791a]">
                {appointments.filter((item) => item.amountMinor - item.paidMinor > 0).length} موعدًا غير محصّل
              </p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#fbf1dd] text-[#c98a24]">
              <Landmark size={18} />
            </span>
          </div>
        </div>
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">استردادات</p>
              <p className="mt-2 whitespace-nowrap text-[26px] font-bold leading-none text-[#0b2321] sm:text-[28px]">{money(refunds)}</p>
              <p className="mt-2 text-[11px] text-[#8b9690]">لا استردادات اليوم</p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#f2effb] text-[#6656c9]">
              <ArrowDownLeft size={18} />
            </span>
          </div>
        </div>
        <div className="panel p-5">
          <div className="flex items-start justify-between">
            <div>
              <p className="text-[12px] font-semibold text-[#66736d]">إيصالات اليوم</p>
              <p className="mt-2 text-[28px] font-bold leading-none text-[#0b2321]">{payments.filter((item) => item.state === "paid").length}</p>
              <p className="mt-2 text-[11px] text-[#8b9690]">نقدي + بطاقة + محفظة</p>
            </div>
            <span className="grid size-10 place-items-center rounded-xl bg-[#fcece8] text-[#dd6a56]">
              <Receipt size={18} />
            </span>
          </div>
        </div>
      </div>

      <div className="mt-4 grid gap-4 xl:grid-cols-12">
        <section className="panel p-5 xl:col-span-8">
          <Tabs
            tabs={[
              { id: "ledger", label: "القيود اليوم", count: payments.length },
              { id: "receivables", label: "المستحقات", count: appointments.filter((item) => item.amountMinor - item.paidMinor > 0).length },
              { id: "receipts", label: "الإيصالات", count: payments.filter((item) => item.state === "paid").length },
            ]}
            value={tab}
            onChange={setTab}
          />

          {tab === "ledger" ? (
            <div className="table-wrap mt-4">
              <table className="table">
                <thead>
                  <tr>
                    <th>الإيصال</th>
                    <th>المريض</th>
                    <th>المبلغ</th>
                    <th>الطريقة</th>
                    <th>الحالة</th>
                    <th>الوقت</th>
                    <th />
                  </tr>
                </thead>
                <tbody>
                  {payments.map((item) => {
                    const patient = patients.find((entry) => entry.id === item.patientId);
                    return (
                      <tr key={item.id}>
                        <td>
                          <span className="font-mono text-[11.5px] font-semibold text-[#0e5e57]">{item.receipt}</span>
                          <p className="mt-0.5 text-[10px] text-[#9aa59f]">{item.id.toUpperCase()}</p>
                        </td>
                        <td className="text-[12.5px] font-semibold text-[#26332e]">{patient?.name}</td>
                        <td className="text-[12.5px] font-bold text-[#0b2321]">{money(item.amountMinor)}</td>
                        <td>
                          <span className="chip chip-gray">{METHOD_LABEL[item.method]}</span>
                        </td>
                        <td>
                          <ToneBadge tone={paymentTone(item.state) as "green" | "amber" | "coral" | "violet" | "gray"}>
                            {PAYMENT_STATE_LABEL[item.state]}
                          </ToneBadge>
                        </td>
                        <td className="text-[11px] text-[#77837d]">
                          {item.date === "2026-12-21" ? "اليوم" : item.date} · {item.time}
                        </td>
                        <td>
                          <button type="button" onClick={() => toast("إيصال جاهز للطباعة", `${item.receipt} · ${money(item.amountMinor)}`, "info")} className="btn btn-ghost btn-sm">
                            <Receipt size={13} /> إيصال
                          </button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          ) : null}

          {tab === "receivables" ? (
            <div className="mt-4 space-y-2">
              {appointments
                .filter((item) => item.amountMinor - item.paidMinor > 0)
                .map((item) => {
                  const patient = patients.find((entry) => entry.id === item.patientId);
                  const due = item.amountMinor - item.paidMinor;
                  return (
                    <div key={item.id} className="flex flex-wrap items-center gap-3 rounded-xl border border-[#eef2ee] p-3">
                      <span className="font-mono text-[11px] font-semibold text-[#0e5e57]">{item.ref}</span>
                      <span className="text-[12.5px] font-semibold text-[#26332e]">{patient?.name}</span>
                      <span className="text-[11px] text-[#8b9690]">المستحق</span>
                      <span className="text-[13px] font-bold text-[#b8791a]">{money(due)}</span>
                      <span className="ms-auto" />
                      {canAct ? (
                        <button type="button" onClick={() => toast("فتح تحصيل", `${item.ref} · ${money(due)}`, "info")} className="btn btn-primary btn-sm">
                          تحصيل
                        </button>
                      ) : (
                        <span className="text-[10.5px] text-[#9aa59f]">قراءة فقط</span>
                      )}
                    </div>
                  );
                })}
            </div>
          ) : null}

          {tab === "receipts" ? (
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
              {payments
                .filter((item) => item.state === "paid")
                .map((item) => {
                  const patient = patients.find((entry) => entry.id === item.patientId);
                  return (
                    <div key={item.id} className="rounded-2xl border border-[#eef2ee] p-4">
                      <div className="flex items-center justify-between">
                        <span className="font-mono text-[12px] font-bold text-[#0e5e57]">{item.receipt}</span>
                        <ToneBadge tone="green">مدفوع</ToneBadge>
                      </div>
                      <p className="mt-2 text-[14px] font-bold text-[#0b2321]">{patient?.name}</p>
                      <div className="mt-2 flex items-center justify-between text-[11px] text-[#77837d]">
                        <span>{METHOD_LABEL[item.method]} · {item.time}</span>
                        <span className="text-[14px] font-bold text-[#0b2321]">{money(item.amountMinor)}</span>
                      </div>
                      <button type="button" onClick={() => toast("جارٍ تجهيز الإيصال", "PDF — إيصال رسمي بختم المركز.", "info")} className="btn btn-soft btn-sm mt-3 w-full">
                        <Receipt size={13} /> طباعة الإيصال
                      </button>
                    </div>
                  );
                })}
            </div>
          ) : null}
        </section>

        <div className="flex flex-col gap-4 xl:col-span-4">
          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">إيراد الأسبوع</h2>
            <p className="mt-0.5 text-[11px] text-[#8b9690]">من القيود المؤكدة</p>
            <div className="mt-3">
              <RevenueAreaChart
                height={190}
                data={[
                  { day: "15", amount: 3850 },
                  { day: "16", amount: 2480 },
                  { day: "17", amount: 3120 },
                  { day: "18", amount: 2050 },
                  { day: "19", amount: 4200 },
                  { day: "20", amount: 3860 },
                  { day: "21", amount: 2400 },
                ]}
              />
            </div>
          </section>

          <section className="panel p-5">
            <h2 className="text-[16px] font-bold text-[#0b2321]">توزيع طرق الدفع</h2>
            <div className="mt-4 space-y-3.5">
              {[
                { label: "نقدي", value: 45000, tone: "green", pct: 35 },
                { label: "بطاقة", value: 45000, tone: "sky", pct: 35 },
                { label: "محفظة", value: 60000, tone: "violet", pct: 18 },
                { label: "إنستا باي", value: 45000, tone: "amber", pct: 12 },
              ].map((row) => (
                <div key={row.label}>
                  <div className="mb-1.5 flex items-center justify-between text-[11.5px]">
                    <span className="font-semibold text-[#4c5b55]">{row.label}</span>
                    <span className="font-bold text-[#0b2321]">{money(row.value)}</span>
                  </div>
                  <Progress value={row.pct} tone={row.tone} height={6} />
                </div>
              ))}
            </div>
          </section>

          <section className="rounded-2xl bg-[#0b2321] p-4 text-white">
            <div className="flex items-center gap-2">
              <Wallet size={16} className="text-[#8ee6d1]" />
              <p className="text-[13px] font-bold">قاعدة القيد</p>
            </div>
            <p className="mt-1.5 text-[11px] leading-5 text-[#b7d2ca]">
              لا يُعدّل قيد ولا يُحذف. التصحيح يتم بقيد جديد، والاسترداد له قيد معاكس. كل حركة تحمل
              Idempotency-Key.
            </p>
          </section>
        </div>
      </div>
    </div>
  );
}
