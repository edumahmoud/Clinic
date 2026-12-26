import test from "node:test";
import assert from "node:assert/strict";

import { callsCopy } from "../src/lib/calls-copy.js";
import { navLabel } from "../src/lib/nav.js";

/**
 * One screen, two jobs, two sets of words.
 *
 * The phone line works the calls screen; the desk reads what the calls decided. The
 * same heading on both told the desk it had calls to make, and the same sidebar entry
 * told it the same thing - so the words follow the capability that opened the screen.
 */

// The queue has its own grant now: `calls`. A member holding it works the phones; a
// member holding only the desk's grants reads what the calls decided.
const working = { capabilities: ["booking", "calls"] };
const reading = { capabilities: ["booking", "operations", "collection"] };

test("the worklist names the work it holds", () => {
  const copy = callsCopy(false);

  assert.equal(copy.title, "تأكيد الحجز");
  assert.ok(copy.subtitle.includes("مكالمة التأكيد"));
  assert.ok(copy.hint.includes("استلام المكالمة"));
});

test("the worklist is one screen with one name, whoever reads it", () => {
  // The owner settled the split: the screen holds the calls still owed, so it is named
  // for that work and not for the result. One version for the caller and the reader.
  assert.equal(callsCopy(true).title, "تأكيد الحجز");
  assert.equal(callsCopy(false).title, "تأكيد الحجز");
  assert.equal(callsCopy(true).hint, callsCopy(false).hint);
  assert.ok(callsCopy(false).subtitle.includes("مكالمة التأكيد"));
});

test("the sidebar gives the worklist one name, whoever is reading it", () => {
  const item = { key: "calls", label: "تأكيد الحجز" };

  assert.equal(navLabel(item, working), "تأكيد الحجز");
  assert.equal(navLabel(item, reading), "تأكيد الحجز");
});

test("every other sidebar entry keeps its own name", () => {
  const item = { key: "patients", label: "المرضى" };

  assert.equal(navLabel(item, working), "المرضى");
  assert.equal(navLabel(item, reading), "المرضى");
});
