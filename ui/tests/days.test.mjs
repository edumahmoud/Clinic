import test from "node:test";
import assert from "node:assert/strict";

import { dayIn, shiftDay, todayInBranch } from "../src/lib/days.js";

/**
 * The day the call centre works.
 *
 * The screen opens on tomorrow and moves a day at a time, so the arithmetic is walked
 * across the places it breaks: the last day of a year, the last day of a month, and a
 * February that has twenty-nine days.
 */

test("a day moves forward and back by one", () => {
  assert.equal(shiftDay("2026-12-22", 1), "2026-12-23");
  assert.equal(shiftDay("2026-12-22", -1), "2026-12-21");
  assert.equal(shiftDay("2026-12-22", 0), "2026-12-22");
});

test("the end of a year is the first of the next one", () => {
  assert.equal(shiftDay("2026-12-31", 1), "2027-01-01");
  assert.equal(shiftDay("2027-01-01", -1), "2026-12-31");
});

test("the end of a month keeps the month's own length", () => {
  assert.equal(shiftDay("2026-12-01", -1), "2026-11-30");
  assert.equal(shiftDay("2026-01-31", 1), "2026-02-01");
  assert.equal(shiftDay("2026-03-01", -1), "2026-02-28");
});

test("a leap February has twenty-nine days", () => {
  assert.equal(shiftDay("2024-03-01", -1), "2024-02-29");
  assert.equal(shiftDay("2024-02-28", 1), "2024-02-29");
});

test("a day that is not a date is handed back untouched", () => {
  assert.equal(shiftDay("", 1), "");
  assert.equal(shiftDay("not-a-day", 1), "not-a-day");
});

test("the clinic's today is the branch's own day, not the browser's", () => {
  const today = todayInBranch("Africa/Cairo");

  assert.match(today, /^\d{4}-\d{2}-\d{2}$/);
  assert.equal(today, dayIn(new Date(), "Africa/Cairo"));

  // Two in the morning in Cairo is still the evening before in UTC: the day the clinic
  // reads must be the one it is living in.
  const lateNight = new Date("2026-12-21T22:30:00Z");
  assert.equal(dayIn(lateNight, "Africa/Cairo"), "2026-12-22");
  assert.equal(dayIn(lateNight, "UTC"), "2026-12-21");
});
