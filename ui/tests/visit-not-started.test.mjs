import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * A visit that has not started yet is a booking, not a visit.
 *
 * The note, the prescription and the files are written in the room, and the API refuses
 * them on a visit whose start is still ahead (`visit_not_started`, 409). The screen must
 * not offer a save that ends in that refusal: it says the visit has not started, and the
 * controls are not drawn at all (owner, 2026-12-30).
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const sheet = read("components/visit-record.tsx");
const lib = read("lib/visits.ts");

test("the sheet asks whether the visit has started", () => {
  assert.ok(sheet.includes("const visitStarted ="), "the start of the visit is a fact the sheet holds");
  // The rule moved into one place when the patient's medical file started asking the
  // same question; the sheet now reads it from there.
  assert.ok(sheet.includes("visitHasStarted(visit.startsAt)"));
  assert.ok(lib.includes('startsAt.replace(" ", "T")'), "the API writes UTC without a marker");
});

test("writing is closed until the visit starts", () => {
  assert.ok(
    sheet.includes("const mayWrite = ownVisit && visitOpen && visitStarted;"),
    "the note, the script and the files all hang off mayWrite",
  );
});

test("the screen says the visit has not started", () => {
  assert.ok(sheet.includes("الزيارة لسه مابدأتش"));
  assert.ok(sheet.includes("{!visitStarted ? ("), "the state stands where the form would be");
});
