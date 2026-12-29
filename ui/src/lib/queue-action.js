/**
 * What the queue's action column offers a row.
 *
 * Three answers, and the middle one is the one the screen used to lose: a patient who
 * has arrived but whose visit is not paid cannot be started - collection comes first,
 * decided by the owner on 19 December 2026 - so the row said nothing at all and read as
 * "there is nothing to do here". The gate is the API's, and this module never opens it;
 * it only says why the button is not there.
 *
 * The money is read from the ledger's own word, never from a price minus a remainder:
 * `paymentState` is the doctor's read (`payment_state` on `GET /me/doctor/appointments`)
 * and `dueMinor` is the desk's, where a positive remainder is the only certain sign that
 * nothing has been settled yet.
 */

/** The states the API calls collected: no charge, or one that is paid or voided. */
const SETTLED = ["paid", "void"];

/**
 * @param {{ status: string, canStart: boolean, paymentState?: string | null, dueMinor?: number | null }} row
 * @returns {"start" | "awaiting_payment" | "none"}
 */
export function queueAction({ status, canStart, paymentState = null, dueMinor = null }) {
  if (canStart) return "start";
  if (status !== "checked_in") return "none";

  if (typeof paymentState === "string" && !SETTLED.includes(paymentState)) return "awaiting_payment";

  // Zero is three different things - paid, voided, never billed - so only a positive
  // remainder is evidence. A null price is not a settled one either, and is not this.
  if (typeof dueMinor === "number" && dueMinor > 0) return "awaiting_payment";

  return "none";
}

/** The words the column prints for each answer. */
export const QUEUE_ACTION_LABEL = {
  start: "بدء الزيارة",
  awaiting_payment: "بانتظار التحصيل",
  none: "—",
};
