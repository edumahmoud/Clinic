/**
 * What the desk reads when the server refuses a payment or a refund.
 *
 * The old toast said «تعذّرت العملية. راجع الصلاحية والمبلغ.» for every refusal, so a
 * member who typed 900 against a visit that owed 850 was told to check their permission.
 * The server already knows which of the two it was: a 422 carries `errors.amount_minor`,
 * and an amount over what is owed is a 409 with `reason: payment_exceeds_outstanding`
 * (a refund past what was paid is `refund_exceeds_paid`). Those two get the desk's own
 * sentence, with the figure it is measured against.
 *
 * Anything else keeps the server's `message` when it wrote one, and the sentence this
 * sheet already showed when it wrote none - a refusal is never a reason code.
 */

/** The amount field's own complaint, when the refusal named it. */
const amountWords = (body) => {
  const errors = body !== null && typeof body === "object" ? body.errors : null;

  if (errors === null || typeof errors !== "object") return null;

  for (const field of ["amount_minor", "amount"]) {
    const list = errors[field];

    if (Array.isArray(list) && typeof list[0] === "string" && list[0].trim() !== "") return list[0];
  }

  return null;
};

/**
 * @param {unknown} error the thrown ApiError: `status` and the raw `body` text
 * @param {{mode?: "pay"|"refund", remainingLabel?: string, paidLabel?: string}} facts
 * @returns {{title: string, detail: string}}
 */
export function paymentRefusal(error, facts = {}) {
  const mode = facts.mode === "refund" ? "refund" : "pay";
  const title = mode === "pay" ? "لم تُسجَّل الدفعة" : "لم يُسجَّل الاسترجاع";
  const fallback = { title, detail: "تعذّرت العملية. راجع الصلاحية والمبلغ." };

  // The console's own writer throws a plain Error whose message is the body it read, so
  // the refusal travels as `message` there and as `body` from the API layer.
  const raw =
    error !== null && typeof error === "object"
      ? error.body ?? (typeof error.message === "string" ? error.message : undefined)
      : undefined;

  let body = null;

  if (typeof raw === "string" && raw.trim() !== "") {
    try {
      body = JSON.parse(raw);
    } catch {
      body = null;
    }
  } else if (raw !== null && typeof raw === "object") {
    body = raw;
  }

  const overTitle = mode === "pay" ? "المبلغ أكبر من المتبقي" : "المبلغ أكبر من المدفوع";
  const overLabel = mode === "pay" ? facts.remainingLabel : facts.paidLabel;

  const reason = body !== null && typeof body === "object" ? body.reason : undefined;

  if (reason === "payment_exceeds_outstanding") {
    return { title: "المبلغ أكبر من المتبقي", detail: overLabel === undefined ? "المبلغ أكبر من المتبقي على الزيارة." : `المتبقي على الزيارة ${overLabel}.` };
  }

  if (reason === "refund_exceeds_paid") {
    return { title: "المبلغ أكبر من المدفوع", detail: facts.paidLabel === undefined ? "المبلغ أكبر من المدفوع على الزيارة." : `المدفوع على الزيارة ${facts.paidLabel}.` };
  }

  const complaint = amountWords(body);

  if (complaint !== null) {
    if (/greater|max|exceed|أكبر|أكثر/i.test(complaint)) {
      return { title: overTitle, detail: overLabel === undefined ? "المبلغ أكبر من الحد المسموح على الزيارة." : `الحد المسموح ${overLabel}.` };
    }

    if (/required|min|zero|مطلوب|صفر/i.test(complaint)) {
      return { title: "المبلغ مطلوب", detail: "اكتب مبلغًا أكبر من صفر." };
    }

    return { title: "المبلغ غير صالح", detail: complaint };
  }

  const said = body !== null && typeof body === "object" ? body.message : undefined;

  if (typeof said === "string" && said.trim() !== "") return { title, detail: said };

  // A refusal with no words of its own: the sheet's own sentence, unchanged from the
  // toast this replaced.
  return fallback;
}
