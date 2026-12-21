"use client";

import { CircleDollarSign, Landmark, Receipt, TrendingDown } from "lucide-react";
import { PageHeader } from "@/components/ui";
import { useSession } from "@/components/session";
import { useLedgerToday } from "@/lib/reports";
import { useTodayVisits } from "@/lib/visits";
import { money, time12 } from "@/lib/format";

/**
 * Today's money, from the ledger the reports read.
 *
 * What was collected, what was refunded and what is still owed are three different
 * answers from two sources: the payment ledger for money that moved, and each visit's own
 * obligation for what has not. Recording a payment is the payments flow on the API, which
 * this screen does not drive yet - it shows the numbers and says so.
 */
export default function FinancePage() {
  const { providerId } = useSession();
  const { rows, state: ledgerState, forbidden: ledgerForbidden } = useLedgerToday(providerId);
  const { visits, state: visitsState } = useTodayVisits(providerId);

  const owed = visits.filter((visit) => visit.dueMinor > 0);
  const owedTotal = owed.reduce((sum, visit) => sum + visit.dueMinor, 0);

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="المالية"
        title="مالية اليوم"
        subtitle="ما دخل الخزينة اليوم وما زال مستحقًا — من دفتر الحسابات ومن استحقاق كل زيارة."
      />

      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        {[
          {
            label: "محصّل اليوم",
            value: rows.length === 0 ? "—" : money(rows.reduce((sum, row) => sum + row.collected, 0)),
            icon: CircleDollarSign,
            tone: "#0e8a74",
            bg: "#eaf6f3",
          },
          {
            label: "مسترجع اليوم",
            value: rows.length === 0 ? "—" : money(rows.reduce((sum, row) => sum + row.refunded, 0)),
            icon: TrendingDown,
            tone: "#c98a24",
            bg: "#fbf1dd",
          },
          {
            label: "الصافي",
            value: rows.length === 0 ? "—" : money(rows.reduce((sum, row) => sum + row.net, 0)),
            icon: Landmark,
            tone: "#0e5e57",
            bg: "#eef6f2",
          },
          {
            label: "مستحق على زيارات اليوم",
            value: visitsState === "loading" ? "…" : money(owedTotal),
            icon: Receipt,
            tone: "#dd6a56",
            bg: "#fcece8",
          },
        ].map((card) => {
          const Icon = card.icon;

          return (
            <div key={card.label} className="panel flex items-center gap-3 p-4">
              <span className="grid size-11 place-items-center rounded-2xl" style={{ background: card.bg, color: card.tone }}>
                <Icon size={19} />
              </span>
              <div className="min-w-0">
                <p className="truncate text-[20px] font-bold leading-none text-[#0b2321]">{card.value}</p>
                <p className="mt-1 text-[11px] font-semibold text-[#77837d]">{card.label}</p>
              </div>
            </div>
          );
        })}
      </div>

      {rows.length > 1 ? (
        <div className="mt-4 panel p-5">
          <h2 className="mb-3 text-[16.5px] font-bold text-[#0b2321]">حسب العملة</h2>
          <div className="space-y-2">
            {rows.map((row) => (
              <div key={row.currency} className="flex items-center justify-between rounded-xl border border-[#eef2ee] px-3 py-2 text-[12px]">
                <span className="font-bold text-[#26332e]">{row.currency}</span>
                <span className="text-[#77837d]">
                  محصّل {money(row.collected)} · مسترجع {money(row.refunded)} · صافي {money(row.net)}
                </span>
              </div>
            ))}
          </div>
        </div>
      ) : null}

      <div className="mt-4 panel p-5">
        <div className="mb-3 flex items-center justify-between">
          <h2 className="text-[16.5px] font-bold text-[#0b2321]">زيارات عليها مستحق</h2>
          <span className="text-[11px] font-semibold text-[#8b9690]">
            {ledgerState === "error"
              ? ledgerForbidden
                ? "الأرقام تُعرض لمن يملك صلاحية التقارير"
                : "تعذّر تحميل دفتر الحسابات"
              : `${owed.length} زيارة`}
          </span>
        </div>

        <div className="space-y-1.5">
          {owed.map((visit) => (
            <div key={visit.id} className="flex flex-wrap items-center gap-3 rounded-xl border border-transparent px-2 py-2 hover:border-[#e6ebe6] hover:bg-[#fafcf9]">
              <div className="w-[70px] shrink-0 border-e border-[#eef2ee] pe-2 text-center">
                <p className="whitespace-nowrap text-[12px] font-bold text-[#0b2321]">{time12(visit.time)}</p>
              </div>
              <div className="min-w-0 flex-1">
                <p className="truncate text-[12.5px] font-bold text-[#26332e]">{visit.patientName}</p>
                <p className="mt-0.5 truncate text-[10.5px] text-[#8b9690]">
                  {visit.serviceName} · {visit.doctorName} · {visit.ref}
                </p>
              </div>
              <span className="text-[12px] font-bold text-[#b8791a]">{money(visit.dueMinor)}</span>
            </div>
          ))}
          {owed.length === 0 && visitsState !== "loading" ? (
            <p className="py-8 text-center text-[13px] text-[#8b9690]">لا مستحقات على زيارات اليوم.</p>
          ) : null}
        </div>

        <p className="mt-4 rounded-xl border border-[#f2e3c8] bg-[#fdf8ee] px-3 py-2 text-[11.5px] leading-5 text-[#8a6a1f]">
          تسجيل الدفعات والاسترجاع يحتاج مسار المدفوعات في الـAPI، ولم يُوصل بعد. هذه الشاشة تعرض الأرقام فقط ولا تُسجّل شيئًا.
        </p>
      </div>
    </div>
  );
}
