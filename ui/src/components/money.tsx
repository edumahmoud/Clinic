"use client";

import { Wallet } from "lucide-react";
import { useState } from "react";
import { Modal } from "@/components/ui";
import { useToast } from "@/components/toast";
import { recordPayment, recordRefund, setObligationAmount, useObligation, type PaymentMethod } from "@/lib/centre";
import { dueLabel, money } from "@/lib/format";
import type { Visit } from "@/lib/visits";

const METHOD_LABEL: Record<PaymentMethod, string> = {
  cash: "نقدي",
  card: "بطاقة",
  transfer: "تحويل",
};

/**
 * The payment and refund dialog.
 *
 * It reads the visit's own obligation first, so the amount it offers is the amount the
 * API says is left - never a number this screen worked out. What the server answers is
 * what the toast says; a refusal is shown as a refusal.
 */
export function RecordMoney({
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
  const [priced, setPriced] = useState("");

  const undetermined = obligation !== null && obligation.amountMinor === null;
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

  /**
   * The amount the visit costs, written here the first time.
   *
   * A visit booked before it was quoted owes nothing until this is saved, and nothing can
   * be collected against it. The desk knows the price when the patient arrives.
   */
  const price = async (): Promise<void> => {
    if (obligation === null || providerId === "") return;

    const minor = Math.round(Number(priced === "" ? "0" : priced) * 100);

    if (!Number.isFinite(minor) || minor < 0) {
      toast("مبلغ غير صالح", "اكتب مبلغًا صحيحًا، أو صفرًا لزيارة مجانية.", "warning");

      return;
    }

    setBusy(true);
    try {
      await setObligationAmount(providerId, obligation.id, minor);
      toast("حُدد المبلغ", `${visit.patientName} · ${money(minor, obligation.currency)}`, "success");
      setPriced("");
      onDone();
    } catch {
      toast("لم يُحفظ المبلغ", "رفض الخادم التحديد. راجع صلاحية المالية.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal
      open
      onClose={onClose}
      title={undetermined ? "تحديد قيمة الزيارة" : mode === "pay" ? "تسجيل دفعة" : "تسجيل استرجاع"}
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
            className="rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-50"
          >
            {busy ? "جارٍ التسجيل…" : mode === "pay" ? "تسجيل الدفعة" : "تسجيل الاسترجاع"}
          </button>
        </>
      }
    >
      {state === "loading" ? (
        <p className="py-6 text-center text-[12.5px] text-[#8b9690]">جارٍ قراءة الاستحقاق…</p>
      ) : undetermined ? (
        <div className="space-y-3">
          <p className="rounded-xl border border-dashed border-[#e6ebe6] px-4 py-3 text-[12px] leading-5 text-[#66736d]">
            هذه الزيارة بلا سعر محدد. اكتب قيمتها الآن ليصبح تحصيلها ممكنًا — قبل ذلك لا يُحصَّل منها شيء.
          </p>
          <label className="block">
            <span className="mb-1 block text-[11.5px] font-semibold text-[#77837d]">قيمة الزيارة</span>
            <input
              value={priced}
              onChange={(event) => setPriced(event.target.value.replace(/[^0-9.]/g, ""))}
              inputMode="decimal"
              dir="ltr"
              placeholder="0"
              className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] outline-none focus:border-[var(--brand)]"
            />
          </label>
          <button
            type="button"
            disabled={busy || priced.trim() === ""}
            onClick={() => void price()}
            className="w-full rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-50"
          >
            {busy ? "جارٍ الحفظ…" : "احفظ القيمة"}
          </button>
        </div>
      ) : obligation === null ? (
        <p className="rounded-xl border border-dashed border-[#e6ebe6] px-4 py-6 text-center text-[12.5px] text-[#8b9690]">
          لا استحقاق على هذه الزيارة، فلا شيء يُحصَّل أو يُسترجع.
        </p>
      ) : (
        <div className="space-y-3">
          <div className="grid grid-cols-3 gap-2 rounded-xl bg-[var(--brand-tint)] p-3 text-center">
            <div>
              <p className="text-[10.5px] font-semibold text-[#77837d]">قيمة الزيارة</p>
              <p className="mt-0.5 text-[13px] font-bold text-[#0b2321]">{dueLabel(obligation.amountMinor, obligation.currency)}</p>
            </div>
            <div>
              <p className="text-[10.5px] font-semibold text-[#77837d]">مدفوع</p>
              <p className="mt-0.5 text-[13px] font-bold text-[var(--brand)]">{money(obligation.paidMinor, obligation.currency)}</p>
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
                    ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white disabled:opacity-50"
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
                className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] outline-none focus:border-[var(--brand)]"
              />
              <button
                type="button"
                onClick={() => setAmount((ceiling / 100).toString())}
                className="shrink-0 rounded-xl border border-[#e6ebe6] px-2.5 py-2 text-[11.5px] font-semibold text-[var(--brand)]"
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
                      ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[11.5px] font-semibold text-white"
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
              className="w-full rounded-xl border border-[#e6ebe6] bg-white px-3 py-2.5 text-[13px] outline-none focus:border-[var(--brand)]"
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
