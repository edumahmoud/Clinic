import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * The money routes name the branch they are taken on.
 *
 * Reception at this centre holds `collection` on one branch. The payment was posted
 * without a branch, the API answered 403 `branch_scope_required`, and the desk read it
 * as "collection does not work from reception".
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const centre = read("lib/centre.ts");
const money = read("components/money.tsx");

test("every money write can name the branch", () => {
  for (const route of ["amount", "payments", "refunds"]) {
    assert.match(
      centre,
      new RegExp(`obligations/\\$\\{obligationId\\}/${route}\\$\\{scopeOf\\(branchId\\)\\}`),
      `${route} carries the branch`,
    );
  }
});

test("the visit's own branch is the one sent", () => {
  assert.ok(money.includes("recordPayment(providerId, obligation.id, typed, method, reason, visit.branchId)"));
  assert.ok(money.includes("recordRefund(providerId, obligation.id, typed, method, reason, visit.branchId)"));
  assert.ok(money.includes("setObligationAmount(providerId, obligation.id, minor, undefined, visit.branchId)"));
});
