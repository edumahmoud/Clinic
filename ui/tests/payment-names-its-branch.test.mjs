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
  assert.ok(money.includes("recordPayment(providerId, obligation.id, typed, method, reason, visit.branchId, key)"));
  assert.ok(money.includes("recordRefund(providerId, obligation.id, typed, method, reason, visit.branchId, key)"));
  assert.ok(money.includes("setObligationAmount(providerId, obligation.id, minor, undefined, visit.branchId)"));
});

/**
 * One tap is one ledger entry.
 *
 * The sheet minted a fresh idempotency key inside the request helper, so the API's own
 * idempotency never engaged and two taps were two payments. The key belongs to the
 * attempt: it is minted once, reused by a second tap or a retry, and replaced only when
 * an answer has landed.
 */
test("the key belongs to the attempt, not to the call", () => {
  assert.ok(centre.includes("const withKey = async <T,>(path: string, body: unknown, key?: string)"));
  assert.ok(centre.includes('"Idempotency-Key": key === undefined || key === "" ? newIdempotencyKey() : key'), "the request carries the attempt key");
  assert.ok(money.includes("const attemptKey = useRef<string>(newIdempotencyKey())"));
  assert.ok(money.includes("if (busy) return;"), "a second tap while one is in flight sends nothing");
  assert.ok(money.includes("attemptKey.current = newIdempotencyKey()"), "a spent attempt is replaced");
});
