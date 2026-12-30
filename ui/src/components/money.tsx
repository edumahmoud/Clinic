"use client";

import { useEffect, useRef, useState } from "react";
import { Modal } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { newIdempotencyKey, recordPayment, recordRefund, setObligationAmount, useObligation, type PaymentMethod } from "@/lib/centre";
import { canRecordMoney } from "@/lib/permissions";
import { paymentRefusal } from "@/lib/payment-refusal";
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
  const { profile } = useSession();
  // The visit's own branch travels with the read: a grant made for one branch is a grant
  // for that branch, and without it the route refuses and the sheet reads "nothing owed".
  const { obligation, state, reload: reloadObligation } = useObligation(providerId === "" ? null : providerId, visit.id, visit.branchId);
  // Taking the money is `collection`'s (and `finance`'s); a refund and the price itself
  // are `finance`'s alone, and the sheet does not draw what the API would refuse.
  const mayFinance = profile !== null && canRecordMoney(profile);
  // The amount is the visit's, not the typist's: reception records what the examination
  // already says, and only a member who holds `finance` may change it (a part payment or
  // a settlement is the accountant's and the manager's decision, not the desk's).
  const mayEditAmount = mayFinance;
  const [mode, setMode] = useState<"pay" | "refund">("pay");
  const [amount, setAmount] = useState("");

  // The desk does not type the amount: the visit already says what it costs, and the
  // sheet opens with that number in the box. Typing stays possible - the box is an
  // input, not a label - for the day the amount collected is not the whole of it.
  useEffect(() => {
    if (obligation === null || mode !== "pay") return;

    setAmount((current) => (current === "" ? (obligation.remainingMinor / 100).toString() : current));
  }, [obligation, mode]);
  const [method, setMethod] = useState<PaymentMethod>("cash");
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [priced, setPriced] = useState("");
  // One key per attempt: the first tap mints it, a second tap or a retry sends the same
  // one, and the API answers with the outcome it already recorded instead of taking the
  // money twice. It is replaced only once an answer has landed.
  const attemptKey = useRef<string>(newIdempotencyKey());

  const undetermined = obligation !== null && obligation.amountMinor === null;
  const ceiling = obligation === null ? 0 : mode === "pay" ? obligation.remainingMinor : obligation.paidMinor;
  const typed = Math.round(Number(amount === "" ? "0" : amount) * 100);
  const valid = typed > 0 && typed <= ceiling;

  const submit = async () => {
    if (obligation === null || providerId === "") return;
    // Locked before the request, not after the answer: a second tap while the first is
    // still in flight must not send anything at all.
    if (busy) return;

    setBusy(true);
    const key = attemptKey.current;
    try {
      const answer =
        mode === "pay"
          ? await recordPayment(providerId, obligation.id, typed, method, reason, visit.branchId, key)
          : await recordRefund(providerId, obligation.id, typed, method, reason, visit.branchId, key);

      toast(
        mode === "pay" ? "تم تسجيل الدفعة" : "تم تسجيل الاسترجاع",
        `${visit.patientName} · ${money(typed, obligation.currency)} · ${METHOD_LABEL[method]}${
          answer.state === undefined ? "" : ` · ${answer.state}`
        }`,
        "success",
      );
      // The written answer is the only one that counts, so the panel reads it again: the
      // remaining amount, the button and the sheet behind it all follow the row.
      setAmount("");
      // The attempt is spent: the next one is a new decision and gets a new key.
      attemptKey.current = newIdempotencyKey();
      reloadObligation();
      onDone();
    } catch (error) {
      // The refusal is the server's: an amount past what is owed, a missing amount, or a
      // sentence of its own. The sheet prints that instead of one sentence for all three.
      const refusal = paymentRefusal(error, {
        mode,
        remainingLabel: money(obligation.remainingMinor, obligation.currency),
        paidLabel: money(obligation.paidMinor, obligation.currency),
      });

      toast(refusal.title, refusal.detail, "warning");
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
      await setObligationAmount(providerId, obligation.id, minor, undefined, visit.branchId);
      toast("حُدد المبلغ", `${visit.patientName} · ${money(minor, obligation.currency)}`, "success");
      setPriced("");
      setAmount("");
      reloadObligation();
      onDone();
    } catch {
      toast("لم يُحفظ المبلغ", "تعذّر تحديد المبلغ. راجع صلاحية المالية.", "warning");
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
          <button type="button" onClick={onClose} className="rounded-xl border border-[var(--line)] px-3.5 py-2 text-[12px] font-semibold text-[var(--muted)]">
            إلغاء
          </button>
          <button
            type="button"
            disabled={!valid || busy || obligation === null}
            onClick={() => void submit()}
            className="rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-50"
          >
            {busy ? "جارٍ التسجيل…" : mode === "pay" ? "تسجيل الدفعة" : "تسجيل الاسترجاع"}
          </button>
        </>
      }
    >
      {state === "loading" ? (
        <p className="py-6 text-center text-[12px] text-[var(--muted)]">جارٍ قراءة الاستحقاق…</p>
      ) : undetermined && !mayFinance ? (
        <p className="rounded-xl border border-dashed border-[var(--line)] px-4 py-6 text-center text-[12px] leading-5 text-[var(--muted)]">
          هذه الزيارة بلا سعر محدد بعد، فلا شيء يُحصَّل منها. من يملك صلاحية المالية هو من يكتب قيمتها.
        </p>
      ) : undetermined ? (
        <div className="space-y-3">
          <p className="rounded-xl border border-dashed border-[var(--line)] px-4 py-3 text-[12px] leading-5 text-[var(--muted)]">
            هذه الزيارة بلا سعر محدد. اكتب قيمتها الآن ليصبح تحصيلها ممكنًا — قبل ذلك لا يُحصَّل منها شيء.
          </p>
          <label className="block">
            <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">قيمة الزيارة</span>
            <input
              value={priced}
              onChange={(event) => setPriced(event.target.value.replace(/[^0-9.]/g, ""))}
              inputMode="decimal"
              dir="ltr"
              placeholder="0"
              className="w-full rounded-xl border border-[var(--line)] bg-[var(--surface)] px-3 py-2.5 text-[14px] outline-none focus:border-[var(--brand)]"
            />
          </label>
          <button
            type="button"
            disabled={busy || priced.trim() === ""}
            onClick={() => void price()}
            className="w-full rounded-xl bg-[var(--brand)] px-3.5 py-2 text-[12px] font-semibold text-white hover:bg-[var(--brand-dark)] disabled:opacity-50"
          >
            {busy ? "جارٍ الحفظ…" : "احفظ القيمة"}
          </button>
        </div>
      ) : obligation === null ? (
        <p className="rounded-xl border border-dashed border-[var(--line)] px-4 py-6 text-center text-[12px] text-[var(--muted)]">
          لا استحقاق على هذه الزيارة، فلا شيء يُحصَّل أو يُسترجع.
        </p>
      ) : (
        <div className="space-y-3">
          <div className="grid grid-cols-3 gap-2 rounded-xl bg-[var(--brand-tint)] p-3 text-center">
            <div>
              <p className="text-[12px] font-semibold text-[var(--muted)]">قيمة الزيارة</p>
              <p className="mt-0.5 text-[14px] font-bold text-[var(--ink)]">{dueLabel(obligation.amountMinor, obligation.currency)}</p>
            </div>
            <div>
              <p className="text-[12px] font-semibold text-[var(--muted)]">مدفوع</p>
              <p className="mt-0.5 text-[14px] font-bold text-[var(--brand)]">{money(obligation.paidMinor, obligation.currency)}</p>
            </div>
            <div>
              <p className="text-[12px] font-semibold text-[var(--muted)]">المتبقي</p>
              <p className="mt-0.5 text-[14px] font-bold text-[var(--amber)]">{money(obligation.remainingMinor, obligation.currency)}</p>
            </div>
          </div>

          <div className="flex gap-1.5">
            {(mayFinance ? (["pay", "refund"] as const) : (["pay"] as const)).map((option) => (
              <button
                key={option}
                type="button"
                onClick={() => {
                  setMode(option);
                  // A pay sheet always starts from what the visit still owes; a member who
                  // cannot type the amount must never be left with an empty box.
                  setAmount(option === "pay" ? (obligation.remainingMinor / 100).toString() : "");
                }}
                disabled={option === "refund" && obligation.paidMinor <= 0}
                className={
                  mode === option
                    ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-50"
                    : "rounded-xl border border-[var(--line)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] disabled:opacity-40"
                }
              >
                {option === "pay" ? "دفعة" : "استرجاع"}
              </button>
            ))}
          </div>

          <label className="block">
            <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">
              {mayEditAmount ? `المبلغ (حتى ${money(ceiling, obligation.currency)})` : "المبلغ المستحق على الزيارة"}
            </span>
            <div className="flex items-center gap-2">
              <input
                value={amount}
                onChange={(event) => setAmount(event.target.value.replace(/[^0-9.]/g, ""))}
                inputMode="decimal"
                dir="ltr"
                readOnly={!mayEditAmount}
                aria-readonly={!mayEditAmount}
                placeholder={(ceiling / 100).toString()}
                className={
                  mayEditAmount
                    ? "w-full rounded-xl border border-[var(--line)] bg-[var(--surface)] px-3 py-2.5 text-[14px] outline-none focus:border-[var(--brand)]"
                    : "w-full cursor-default rounded-xl border border-[var(--line)] bg-[var(--wash)] px-3 py-2.5 text-[14px] font-semibold tabular-nums text-[var(--ink)] outline-none"
                }
              />
              {mayEditAmount ? (
                <button
                  type="button"
                  onClick={() => setAmount((ceiling / 100).toString())}
                  className="shrink-0 rounded-xl border border-[var(--line)] px-2.5 py-2 text-[12px] font-semibold text-[var(--brand)]"
                >
                  الكل
                </button>
              ) : null}
            </div>
            {mayEditAmount ? null : (
              <p className="mt-1 text-[11px] text-[var(--muted)]">المبلغ محسوب على الزيارة، ويُسجَّل كما هو.</p>
            )}
          </label>

          <div>
            <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">طريقة الدفع</span>
            <div className="flex gap-1.5">
              {(["cash", "card", "transfer"] as const).map((option) => (
                <button
                  key={option}
                  type="button"
                  onClick={() => setMethod(option)}
                  className={
                    method === option
                      ? "rounded-xl bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white"
                      : "rounded-xl border border-[var(--line)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)]"
                  }
                >
                  {METHOD_LABEL[option]}
                </button>
              ))}
            </div>
          </div>

          <label className="block">
            <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">ملاحظة (اختياري)</span>
            <input
              value={reason}
              onChange={(event) => setReason(event.target.value)}
              className="w-full rounded-xl border border-[var(--line)] bg-[var(--surface)] px-3 py-2.5 text-[14px] outline-none focus:border-[var(--brand)]"
            />
          </label>

        </div>
      )}
    </Modal>
  );
}
