import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * A doctor opens his own visit, whatever day it is on.
 *
 * The day list offered a button only for a visit he could start; every other row said
 * «—», so a visit checked in early - or written up afterwards - had no way in from the
 * one screen that lists it. «في الانتظار» stays the today view; this is the door.
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const day = read("app/app/appointments/doctor-day.tsx");

test("every row of the doctor's day opens the visit", () => {
  assert.ok(day.includes("فتح الزيارة"), "the action is named for what it does");
  assert.match(day, /router\.push\(`\/app\/records\?visit=\$\{encodeURIComponent\(row\.id\)\}`\)/, "it opens the visit's record");
});

test("starting stays its own button, offered when the visit can start", () => {
  assert.match(day, /\{row\.canStart \? \(/, "start is still gated by the API's own answer");
  assert.ok(day.includes("بدء الزيارة"));
});
