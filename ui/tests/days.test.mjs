import test from "node:test";
import assert from "node:assert/strict";

import { dayIn, shiftDay, todayInBranch, visitDay } from "../src/lib/days.js";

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

test("a visit belongs to the day the branch opens for it, not the UTC day", () => {
  // Half past midnight on the twenty-third in Cairo is half past ten the evening
  // before in UTC. The desk works the twenty-third, and so does the patient.
  assert.equal(visitDay("2026-12-22 22:30:00", "Africa/Cairo"), "2026-12-23");
  assert.equal(visitDay("2026-12-22 22:30:00", "UTC"), "2026-12-22");

  // The same moment written with the branch's own offset says the same thing.
  assert.equal(visitDay("2026-12-23T00:30:00+02:00", "Africa/Cairo"), "2026-12-23");

  // A morning visit is the same day everywhere that matters.
  assert.equal(visitDay("2026-12-23 07:30:00", "Africa/Cairo"), "2026-12-23");
  assert.equal(visitDay("2026-12-23 07:30:00", "Asia/Riyadh"), "2026-12-23");
});

test("a visit with no readable time belongs to no day", () => {
  assert.equal(visitDay("", "Africa/Cairo"), "");
  assert.equal(visitDay("not-a-time", "Africa/Cairo"), "");
});

test("a zone the browser cannot read is the clinic's own, not a thrown render", () => {
  // The waiting room asked a branch id for its timezone and got "": `Intl` throws a
  // RangeError on that, inside a render, and the screen died to "This page couldn't
  // load". A missing zone now reads as the centre's own day instead of taking the
  // page down with it.
  const at = new Date("2026-12-26T21:30:00Z");

  assert.equal(dayIn(at, ""), dayIn(at, "Africa/Cairo"));
  assert.equal(dayIn(at, "  "), dayIn(at, "Africa/Cairo"));
  assert.equal(dayIn(at, "not a zone"), dayIn(at, "Africa/Cairo"));
  assert.equal(dayIn(at, undefined), dayIn(at, "Africa/Cairo"));
  assert.equal(todayInBranch(""), todayInBranch("Africa/Cairo"));
  assert.equal(visitDay("2026-12-26 22:30:00", ""), "2026-12-27");
});
