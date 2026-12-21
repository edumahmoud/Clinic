"use client";

import { CircleDollarSign, Landmark, Receipt, TrendingDown, Wallet } from "lucide-react";
import { useState } from "react";
import { Modal, PageHeader } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { recordPayment, recordRefund, useObligation, type PaymentMethod } from "@/lib/centre";
import { useLedgerToday } from "@/lib/reports";
import { useTodayVisits, type Visit } from "@/lib/visits";
import { money, time12 } from "@/lib/format";

const METHOD_LABEL: Record<PaymentMethod, string> = {
  cash: "نقدي",
  card: "بطاقة",
  transfer: "تحويل",
};

/**
 * Today's money, from the ledger the reports read.
 *
 * What was collected, what was refunded and what is still owed are three different
 * answers from two sources: the payment ledger for money that moved, and each visit's own
 * obligation for what has not. Recording a payment is the payments flow on the API, which
 * this screen does not drive yet - it shows the numbers and says so.
 */
export default function FinancePage() {
  const { providerId, profile } = useSession();
  const { rows, state: ledgerState, forbidden: ledgerForbidden } = useLedgerToday(providerId);
  const { visits, state: visitsState, reload } = useTodayVisits(providerId);
  const [recording, setRecording] = useState<Visit | null>(null);

  // Money is the finance capability's work on the API, and the screen offers the same
  // door: the supervisor holds it by role, everybody else needs the grant.
  const canRecord =
    profile !== null &&
    !profile.readOnly &&
    (profile.roles.includes("provider_supervisor") ||
      profile.capabilities.includes("finance") ||
      profile.capabilities.includes("collection"));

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
              {canRecord ? (
                <button
                  type="button"
                  onClick={() => setRecording(visit)}
                  className="rounded-lg bg-[#0e5e57] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[#0b4d47]"
                >
                  تسجيل دفعة
                </button>
              ) : null}
            </div>
          ))}
          {owed.length === 0 && visitsState !== "loading" ? (
            <p className="py-8 text-center text-[13px] text-[#8b9690]">لا مستحقات على زيارات اليوم.</p>
          ) : null}
        </div>

        <p className="mt-4 rounded-xl border border-[#eef2ee] px-3 py-2 text-[11.5px] leading-5 text-[#8b9690]">
          الدفعة تُسجَّل على استحقاق الزيارة نفسه، وكل محاولة تحمل مفتاحًا واحدًا فلا تتكرر مرتين لو تكرر الضغط.
          {canRecord ? "" : " تسجيل الدفعات لمن يملك صلاحية المالية."}
        </p>
      </div>

      {recording === null ? null : (
        <RecordMoney
          visit={recording}
          providerId={providerId ?? ""}
          onClose={() => setRecording(null)}
          onDone={() => {
            setRecording(null);
            reload();
          }}
        />
      )}
    </div>
  );
}

/**
 * The payment and refund dialog.
 *
 * It reads the visit's own obligation first, so the amount it offers is the amount the
 * API says is left - never a number this screen worked out. What the server answers is
 * what the toast says; a refusal is shown as a refusal.
 */
function RecordMoney({
  visit,
  providerId,
  onClose,
  onDone,
}: {
  visit: Visit;
  providerId: string;
  onClose: () => void;
  onDone: () => void;
}) {
  const { toast } = useToast();
  const { obligation, state } = useObligation(providerId === "" ? null : providerId, visit.id);
  const [mode, setMode] = useState<"pay" | "refund">("pay");
  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState<PaymentMethod>("cash");
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);

  const ceiling = obligation === null ? 0 : mode === "pay" ? obligation.remainingMinor : obligation.paidMinor;
  const typed = Math.round(Number(amount === "" ? "0" : amount) * 100);
  const valid = typed > 0 && typed <= ceiling;

  const submit = async () => {
    if (obligation === null || providerId === "") return;

    setBusy(true);
    try {
      const answer =
        mode === "pay"
          ? await recordPayment(providerId, obligation.id, typed, method, reason)
          : await recordRefund(providerId, obligation.id, typed, method, reason);

      toast(
        mode === "pay" ? "تم تسجيل الدفعة" : "تم تسجيل الاسترجاع",
        `${visit.patientName} · ${money(typed, obligation.currency)} · ${METHOD_LABEL[method]}${
          answer.state === undefined ? "" : ` · ${answer.state}`
        }`,
        "success",
      );
      onDone();
    } catch {
      toast("لم تُسجَّل", "رفض الخادم العملية. راجع الصلاحية والمبلغ.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal
      open
      onClose={onClose}
      title={mode === "pay" ? "تسجيل دفعة" : "تسجيل استرجاع"}
      subtitle={`${visit.patientName} · ${visit.ref} · ${visit.serviceName}`}
      footer={
        <>
          <button type="button" onClick={onClose} className="rounded-xl border border-[#e6ebe6] px-3.5 py-2 text-[12.5px] font-semibold text-[#5c6a64]">
            إلغاء
          </button>
          <button
            type="button"
            disabled={!valid || busy || obligation === null}
            onClick={() => void submit()}
            className="rounded-xl bg-[#0e5e57] px-3.5 py-2 text-[12.5px] font-semibold text-white hover:bg-[#0b4d47] disabled:opacity-50"
          >
            {busy ? "جارٍ التسجيل…" : mode === "pay" ? "تسجيل الدفعة" : "تسجيل الاسترجاع"}
          </button>
        </>
      }
    >
      {state === "loading" ? (
        <p className="py-6 text-center text-[12.5px] text-[#8b9690]">جارٍ قراءة الاستحقاق…</p>
      ) : obligation === null ? (
        <p className="rounded-xl border border-dashed border-[#e6ebe6] px-4 py-6 text-center text-[12.5px] text-[#8b9690]">
          لا استحقاق على هذه الزيارة، فلا شيء يُحصَّل أو يُسترجع.
        </p>
      ) : (
        <div className="space-y-3">
          <div className="grid grid-cols-3 gap-2 rounded-xl bg-[#f7faf8] p-3 text-center">
            <div>
              <p className="text-[10.5px] font-semibold text-[#77837d]">قيمة الزيارة</p>
              <p className="mt-0.5 text-[13px] font-bold text-[#0b2321]">{money(obligation.amountMinor, obligation.currency)}</p>
            </div>
            <div>
              <p className="text-[10.5px] font-semibold text-[#77837d]">مدفوع</p>
              <p className="mt-0.5 text-[13px] font-bold text-[#0e8a74]">{money(obligation.paidMinor, obligation.currency)}</p>
            </div>
            <div>
              <p className="text-[10.5px] font-semibold text-[#77837d]">المتبقي</p>
              <p className="mt-0.5 text-[13px] font-bold text-[#b8791a]">{money(obligation.remainingMinor, obligation.currency)}</p>
            </div>
          </div>

          <div className="flex gap-1.5">
            {(["pay", "refund"] as const).map((option) => (
              <button
                key={option}
                type="button"
                onClick={() => {
                  setMode(option);
                  setAmount("");
                }}
                disabled={option === "refund" && obligation.paidMinor <= 0}
                className={
                  mode === option
                    ? "rounded-xl bg-[#0e5e57] px-3 py-1.5 text-[11.5px] font-semibold text-white disabled:opacity-50"
                    : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64] disabled:opacity-40"
                }
              >
                {option === "pay" ? "دفعة" : "استرجاع"}
              </button>
            ))}
          </div>

          <label className="block">
            <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">
              المبلغ (حتى {money(ceiling, obligation.currency)})
            </span>
            <div className="flex items-center gap-2">
              <input
                value={amount}
                onChange={(event) => setAmount(event.target.value.replace(/[^0-9.]/g, ""))}
                inputMode="decimal"
                dir="ltr"
                placeholder={(ceiling / 100).toString()}
                className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] outline-none focus:border-[#0e5e57]"
              />
              <button
                type="button"
                onClick={() => setAmount((ceiling / 100).toString())}
                className="shrink-0 rounded-xl border border-[#e6ebe6] px-2.5 py-2 text-[11.5px] font-semibold text-[#0e5e57]"
              >
                الكل
              </button>
            </div>
          </label>

          <div>
            <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">طريقة الدفع</span>
            <div className="flex gap-1.5">
              {(["cash", "card", "transfer"] as const).map((option) => (
                <button
                  key={option}
                  type="button"
                  onClick={() => setMethod(option)}
                  className={
                    method === option
                      ? "rounded-xl bg-[#0e5e57] px-3 py-1.5 text-[11.5px] font-semibold text-white"
                      : "rounded-xl border border-[#e6ebe6] px-3 py-1.5 text-[11.5px] font-semibold text-[#5c6a64]"
                  }
                >
                  {METHOD_LABEL[option]}
                </button>
              ))}
            </div>
          </div>

          <label className="block">
            <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">ملاحظة (اختياري)</span>
            <input
              value={reason}
              onChange={(event) => setReason(event.target.value)}
              className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] outline-none focus:border-[#0e5e57]"
            />
          </label>

          <p className="flex items-center gap-1.5 text-[11px] text-[#8b9690]">
            <Wallet size={12} />
            يُسجَّل على استحقاق الزيارة في دفتر الحسابات، ويظهر في تقرير الإيراد فورًا.
          </p>
        </div>
      )}
    </Modal>
  );
}
