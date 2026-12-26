"use client";

import { Landmark, Receipt, TrendingDown, Wallet } from "lucide-react";
import { useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { Figures } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { RecordMoney } from "@/components/money";
import { useLedgerToday } from "@/lib/reports";
import { useTodayVisits, type Visit } from "@/lib/visits";
import { counted, dueLabel, money, time12, VISIT_COUNT } from "@/lib/format";

/**
 * Today's money, from the ledger the reports read.
 *
 * What was collected, what was refunded and what is still owed are three different
 * answers from two sources: the payment ledger for money that moved, and each visit's own
 * obligation for what has not. Recording a payment and a refund is the API's own payments
 * flow, opened on the visit's obligation - the amount the dialog offers is the amount the
 * API says is left, never one this screen worked out.
 */
export default function FinancePage() {
  const { providerId, profile, branchId, branding } = useSession();
  // A payment recorded here moves the ledger this strip reads, and the strip's own request
  // would not ask again: the counter is the ask.
  const [ledgerRevision, setLedgerRevision] = useState(0);
  const { rows, state: ledgerState, forbidden: ledgerForbidden } = useLedgerToday(providerId, branchId, ledgerRevision);
  const { visits, state: visitsState, staleSince, reload } = useTodayVisits(providerId, branchId);
  const [recording, setRecording] = useState<Visit | null>(null);

  // Money is the finance capability's work on the API, and the screen offers the same
  // door: the supervisor holds it by role, everybody else needs the grant.
  const canRecord =
    profile !== null &&
    !profile.readOnly &&
    (profile.roles.includes("provider_supervisor") ||
      profile.capabilities.includes("finance") ||
      profile.capabilities.includes("collection"));

  // Only decided dues: a visit whose price is not set yet is not an amount owed.
  const owed = visits.filter((visit) => visit.dueMinor !== null && visit.dueMinor > 0);
  const owedTotal = owed.reduce((sum, visit) => sum + (visit.dueMinor ?? 0), 0);
  const undetermined = visits.filter((visit) => visit.dueMinor === null).length;

  // A ledger that has loaded and holds nothing is a known zero: nothing has ever been
  // collected through the product, and the report counts money taken, not money owed.
  // «—» stays for a figure the screen does not have yet - still loading, refused, or spread
  // over more than one currency, which the section below breaks down instead of adding up.
  const ledgerTotal = (key: "collected" | "refunded" | "net"): string => {
    if (ledgerState !== "ready") return "—";

    const currency = rows[0]?.currency ?? branding.currency ?? "";

    if (rows.length === 0) return money(0, currency);
    if (rows.some((row) => row.currency !== currency)) return "—";

    return money(
      rows.reduce((sum, row) => sum + row[key], 0),
      currency,
    );
  };

  return (
    <div className="page-enter">
      {/* Today's money: three figures from the ledger, then the visits that still owe.
          One ruled list, the amount in ink, and the row's own action quiet - a screen of
          coral buttons would say every row is the primary thing on the page. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">مالية اليوم</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">
            {visitsState === "loading" ? "جارٍ التحميل" : counted(visits.length, VISIT_COUNT)}
          </span>
        </div>
      </header>

      <DataNotice state={visitsState} staleSince={staleSince} onRetry={reload} what="زيارات اليوم" />

      <Figures
        items={[
          { label: "محصّل اليوم", value: ledgerTotal("collected") },
          { label: "مسترجع اليوم", value: ledgerTotal("refunded") },
          { label: "الصافي", value: ledgerTotal("net") },
        ]}
      />

      {rows.length > 1 ? (
        <section className="mt-4">
          <h2 className="mb-2 text-[15px] font-semibold text-[var(--ink)]">حسب العملة</h2>
          {rows.map((row) => (
            <div
              key={row.currency}
              className="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-[var(--line-soft)] py-2 text-[12px]"
            >
              <span className="font-semibold text-[var(--ink)]">{row.currency}</span>
              <span className="tabular-nums text-[var(--muted-strong)]">
                محصّل {money(row.collected, row.currency)} · مسترجع {money(row.refunded, row.currency)} · صافي{" "}
                {money(row.net, row.currency)}
              </span>
            </div>
          ))}
        </section>
      ) : null}

      <section className="mt-6">
        <h2 className="mb-2 flex items-baseline gap-2 text-[15px] font-semibold text-[var(--ink)]">
          زيارات عليها مستحق
          <span className="text-[12px] font-normal tabular-nums text-[var(--muted)]">
            {ledgerState === "error"
              ? ledgerForbidden
                ? "الأرقام تُعرض لمن يملك صلاحية التقارير"
                : "تعذّر تحميل دفتر الحسابات"
              : `${counted(owed.length, VISIT_COUNT)} · ${money(owedTotal)}`}
          </span>
        </h2>

        {owed.length === 0 && visitsState !== "loading" ? (
          <p className="border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">لا مستحقات على زيارات اليوم.</p>
        ) : (
          <ul>
            {owed.map((visit) => (
              <li key={visit.id}>
                <div className="flex min-h-11 w-full flex-wrap items-center gap-3 border-b border-[var(--line-soft)] px-2 py-2">
                  <span className="w-[64px] shrink-0 text-[12px] tabular-nums text-[var(--muted-strong)]" dir="ltr">
                    {time12(visit.time)}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-[14px] font-semibold text-[var(--ink)]">{visit.patientName}</span>
                    <span className="mt-0.5 block truncate text-[12px] text-[var(--muted)]">
                      {visit.serviceName} · {visit.doctorName} · {visit.ref}
                    </span>
                  </span>
                  <span className="text-[12px] font-semibold tabular-nums text-[var(--ink)]">{dueLabel(visit.dueMinor)}</span>
                  {canRecord ? (
                    <button
                      type="button"
                      onClick={() => setRecording(visit)}
                      className="text-[12px] font-semibold text-[var(--ink)] underline-offset-4 hover:underline"
                    >
                      {visit.dueMinor === null ? "حدّد المبلغ" : "تسجيل دفعة"}
                    </button>
                  ) : null}
                </div>
              </li>
            ))}
          </ul>
        )}

        {undetermined === 0 ? null : (
          <p className="mt-2 text-[12px] text-[var(--muted)]">
            و{counted(undetermined, VISIT_COUNT)} بلا مبلغ محدد بعد.
          </p>
        )}

        <p className="mt-3 text-[12px] leading-5 text-[var(--muted)]">
          تُسجَّل الدفعة على استحقاق الزيارة نفسها.
          {canRecord ? "" : " تسجيل الدفعات لمن يملك صلاحية المالية."}
        </p>
      </section>

      {recording === null ? null : (
        <RecordMoney
          visit={recording}
          providerId={providerId ?? ""}
          onClose={() => setRecording(null)}
          onDone={() => {
            setRecording(null);
            setLedgerRevision((count) => count + 1);
            reload();
          }}
        />
      )}
    </div>
  );
}
