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

test("the phone line's screen is the call centre's", () => {
  const copy = callsCopy(false);

  assert.equal(copy.title, "مكالمات الكول سنتر");
  assert.ok(copy.subtitle.includes("استلم المكالمة"));
  assert.ok(copy.hint.includes("استلام المكالمة"));
});

test("the desk's screen is the day's confirmed visits, and asks nothing of it", () => {
  const copy = callsCopy(true);

  assert.equal(copy.title, "الزيارات المؤكدة");
  assert.ok(!copy.title.includes("كول سنتر"));
  assert.ok(copy.subtitle.includes("المؤكدة وغير المؤكدة"));
  // The desk does not claim, decide or cancel: its words must not name those actions.
  assert.ok(!copy.hint.includes("استلام"));
  assert.ok(!copy.hint.includes("قائمتك"));
  assert.ok(copy.hint.includes("للقراءة"));
});

test("the two versions do not share a single heading", () => {
  assert.notEqual(callsCopy(true).eyebrow, callsCopy(false).eyebrow);
  assert.notEqual(callsCopy(true).title, callsCopy(false).title);
  assert.notEqual(callsCopy(true).subtitle, callsCopy(false).subtitle);
  assert.notEqual(callsCopy(true).hint, callsCopy(false).hint);
});

test("the sidebar names the calls screen for whoever is reading it", () => {
  const item = { key: "calls", label: "مكالمات اليوم" };

  assert.equal(navLabel(item, working), "مكالمات الكول سنتر");
  assert.equal(navLabel(item, reading), "الزيارات المؤكدة");
});

test("every other sidebar entry keeps its own name", () => {
  const item = { key: "patients", label: "المرضى" };

  assert.equal(navLabel(item, working), "المرضى");
  assert.equal(navLabel(item, reading), "المرضى");
});
