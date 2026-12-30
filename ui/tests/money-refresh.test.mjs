import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * A payment that landed must look like one.
 *
 * The panel posted the payment, the API answered 201, and the sheet went on showing
 * «المتبقي 300 ج.م» with the collect button - so the person at the desk could not tell
 * whether the money had been recorded. The write now re-reads what it wrote.
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const centre = read("lib/centre.ts");
const money = read("components/money.tsx");
const drawer = read("components/appointment-drawer.tsx");

test("the obligation read can be asked again", () => {
  assert.match(centre, /\): \{ obligation: Obligation \| null; state: LoadState; reload: \(\) => void \}/);
  assert.match(centre, /reload,\n  \};\n\}/);
});

test("a payment, a refund and an amount change re-read the row", () => {
  assert.match(money, /reloadObligation\(\);\n      onDone\(\);/, "after the money");
  assert.match(money, /setAmount\(""\);\n      reloadObligation\(\);/, "and the box is refilled from the new remaining");
});

test("the sheet behind the panel re-reads the visit", () => {
  assert.match(drawer, /setCollecting\(false\);\n            \/\/ The sheet behind the panel shows the same money/);
  assert.ok(drawer.includes("onMove();"));
});
