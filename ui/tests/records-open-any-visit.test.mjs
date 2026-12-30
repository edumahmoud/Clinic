import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * The record reads the visit it was sent to, whatever day it is on.
 *
 * The page read today's visits only, so a visit checked in early - or written up
 * afterwards - fell back to whichever row today had. That is how the door «فتح الزيارة»
 * opened the wrong visit the first time it was tried.
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const records = read("app/app/records/client.tsx");
const day = read("app/app/appointments/doctor-day.tsx");

test("the screen reads the day it was sent to", () => {
  assert.ok(records.includes('params.get("date")'));
  assert.ok(records.includes("useDayVisits(providerId, day ?? todayInBranch(), branchId, day !== null)"));
});

test("the requested visit is looked for in that day's visits too", () => {
  assert.match(records, /const pool = day === null \? visits : \[\.\.\.visits, \.\.\.other\.visits\];/);
});

test("the doctor's row carries its day with the visit", () => {
  assert.ok(day.includes("فتح الزيارة"));
  assert.ok(day.includes("&date=${encodeURIComponent(row.date)}"));
});

test("starting a visit opens that visit, not today's first row", () => {
  assert.match(
    day,
    /router\.push\(`\/app\/records\?visit=\$\{encodeURIComponent\(row\.id\)\}&date=\$\{encodeURIComponent\(row\.date\)\}`\)/,
  );
});
