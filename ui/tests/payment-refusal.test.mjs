import test from "node:test";
import assert from "node:assert/strict";

import { paymentRefusal } from "../src/lib/payment-refusal.js";

/**
 * What the sheet says when the server refuses the money.
 *
 * The toast used to say the same sentence for every refusal, so an amount typed past
 * what the visit owed was reported as a permission problem. The server already knows
 * which refusal it is; these are its three shapes, and the last case is the sentence
 * the sheet showed before - it must not get worse.
 */

const facts = { mode: "pay", remainingLabel: "850 ج.م", paidLabel: "0 ج.م" };
const error = (status, body) => ({ status, body: JSON.stringify(body) });

test("an amount over what is owed says so, with the figure", () => {
  const said = paymentRefusal(error(409, { state: "conflict", reason: "payment_exceeds_outstanding" }), facts);

  assert.equal(said.title, "المبلغ أكبر من المتبقي");
  assert.ok(said.detail.includes("850"));
  assert.ok(!said.detail.includes("payment_exceeds_outstanding"));
});

test("a refund past what was paid measures against the paid amount", () => {
  const said = paymentRefusal(error(409, { reason: "refund_exceeds_paid" }), { ...facts, mode: "refund" });

  assert.equal(said.title, "المبلغ أكبر من المدفوع");
  assert.ok(said.detail.includes("0"));
});

test("a missing or zero amount is the amount, not the permission", () => {
  for (const words of ["The amount minor field is required.", "The amount minor field must be at least 1."]) {
    const said = paymentRefusal(error(422, { message: "The given data was invalid.", errors: { amount_minor: [words] } }), facts);

    assert.equal(said.title, "المبلغ مطلوب");
    assert.equal(said.detail, "اكتب مبلغًا أكبر من صفر.");
  }
});

test("a validation message about the ceiling is read as the ceiling", () => {
  const said = paymentRefusal(
    error(422, { errors: { amount_minor: ["The amount minor field must not be greater than 85000."] } }),
    facts,
  );

  assert.equal(said.title, "المبلغ أكبر من المتبقي");
  assert.ok(said.detail.includes("850"));
});

test("the server's own sentence is printed when it wrote one", () => {
  const said = paymentRefusal(error(422, { message: "الزيارة اتقفلت، مينفعش يتحصل عليها." }), facts);

  assert.equal(said.detail, "الزيارة اتقفلت، مينفعش يتحصل عليها.");
});

test("a refusal with no words keeps the sentence the sheet already had", () => {
  assert.deepEqual(paymentRefusal(error(403, {}), facts), {
    title: "لم تُسجَّل الدفعة",
    detail: "تعذّرت العملية. راجع الصلاحية والمبلغ.",
  });
  assert.deepEqual(paymentRefusal(new Error("offline"), facts), {
    title: "لم تُسجَّل الدفعة",
    detail: "تعذّرت العملية. راجع الصلاحية والمبلغ.",
  });
  assert.equal(paymentRefusal(error(500, { message: "   " }), facts).detail, "تعذّرت العملية. راجع الصلاحية والمبلغ.");
});

test("the console's own writer throws the body as the error message", () => {
  const thrown = new Error(JSON.stringify({ state: "conflict", reason: "payment_exceeds_outstanding" }));

  assert.equal(paymentRefusal(thrown, facts).title, "المبلغ أكبر من المتبقي");
});

test("a refusal body that is not json is not a crash", () => {
  assert.deepEqual(paymentRefusal({ status: 502, body: "<html>bad gateway</html>" }, facts), {
    title: "لم تُسجَّل الدفعة",
    detail: "تعذّرت العملية. راجع الصلاحية والمبلغ.",
  });
});
