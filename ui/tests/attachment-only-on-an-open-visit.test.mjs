import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * No attachment control on a visit that is closed or has not started.
 *
 * The rule lives on the visit sheet, and the sheet is not the only screen that draws a
 * note any more: the patient's medical file draws one per visit too, and it was handing
 * the doctor an «إضافة مرفق» on visits that ended weeks ago. Both now ask the same two
 * questions - is the visit open, and has it begun - so a closed visit has no control and
 * no disabled stand-in (owner, 2026-12-30).
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const lib = read("lib/visits.ts");
const sheet = read("components/visit-record.tsx");
const file = read("app/app/patients/[patient]/medical-file/client.tsx");

test("the two questions are asked in one place", () => {
  assert.ok(lib.includes("export const visitIsOpen"));
  assert.ok(lib.includes("export const visitHasStarted"));
});

test("the visit sheet asks them before it offers a write", () => {
  assert.ok(sheet.includes("const visitOpen = visit !== undefined && visitIsOpen(visit.status);"));
  assert.ok(sheet.includes("const visitStarted = visit !== undefined && visitHasStarted(visit.startsAt);"));
  assert.ok(sheet.includes("const mayWrite = ownVisit && visitOpen && visitStarted;"));
  assert.ok(sheet.includes("canAdd={mayWrite}"));
});

test("the medical file asks them too, and a doctor alone is not enough", () => {
  assert.ok(!file.includes('canAdd={profile?.id === "doctor"}'), "a doctor's past visit is still a past visit");
  assert.ok(file.includes("visitIsOpen(visit.status)"));
  assert.ok(file.includes("visitHasStarted(visit.starts_at)"));
});
