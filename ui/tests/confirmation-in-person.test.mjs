import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * A confirmation the centre can honestly record.
 *
 * The owner's decision (2026-12-30): the desk says the person is here, and the record
 * says exactly that - not that a call happened. «مؤكد هاتفيًا» keeps its own meaning for
 * the call centre, and this state is the desk's.
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");

const drawer = read("components/appointment-drawer.tsx");
const visits = read("lib/visits.ts");
const appointments = read("app/app/appointments/client.tsx");
const dayGrid = read("components/day-grid.tsx");

test("the sheet names the in-person state and says no call happened", () => {
  assert.match(drawer, /confirmed_in_person: \{[\s\S]*?label: "مؤكد في المركز"/);
  assert.match(drawer, /confirmed_in_person: \{[\s\S]*?لم تُجرَ مكالمة/);
});

test("the row keeps the state, who recorded it and when", () => {
  assert.ok(visits.includes('"confirmed_in_person"'), "the state reaches the row");
  assert.ok(visits.includes("confirmation_updated_by_name"), "who recorded it");
  assert.ok(visits.includes("confirmation_updated_at"), "and when");
});

test("the sheet offers the desk's own button, not the phone's", () => {
  assert.ok(drawer.includes('allow("confirm_in_person"'), "the API answers per row");
  assert.ok(drawer.includes("مؤكد في المركز"), "the button is named for what it records");
});

test("a visit confirmed at the door is still in the confirmed diary", () => {
  assert.match(
    appointments,
    /item\.confirmation === "confirmed" \|\| item\.confirmation === "confirmed_in_person"/,
    "the calendar shows both kinds of confirmed visit",
  );
  assert.ok(dayGrid.includes('"في المركز"'), "and the day's block says which one it was");
});
