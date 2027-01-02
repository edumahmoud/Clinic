import test from "node:test";
import assert from "node:assert/strict";

import { startOfWeek } from "../src/lib/days.js";
import { axisWindow } from "../src/lib/axis.js";

/**
 * The week the desk reads and the hours the grid draws.
 *
 * Two rules, both of them his: the week is the centre's week, Saturday to Friday, and the
 * grid is the branch's working day - not the bookings in it. An empty week used to collapse
 * to a guessed morning, which is how a grid that stopped at three in the afternoon sat
 * above a clinic that works until eleven at night.
 */

const CENTRE_WEEK = {
  sat: { closed: false, windows: [{ from: "09:00", to: "23:00" }] },
  sun: { closed: false, windows: [{ from: "09:00", to: "23:00" }] },
  mon: { closed: false, windows: [{ from: "09:00", to: "23:00" }] },
  tue: { closed: false, windows: [{ from: "09:00", to: "23:00" }] },
  wed: { closed: false, windows: [{ from: "09:00", to: "23:00" }] },
  thu: { closed: false, windows: [{ from: "09:00", to: "23:00" }] },
  fri: { closed: false, windows: [{ from: "14:00", to: "23:00" }] },
};

const WEEK_OF_JAN_2 = ["2027-01-02", "2027-01-03", "2027-01-04", "2027-01-05", "2027-01-06", "2027-01-07", "2027-01-08"];

test("the week starts on the Saturday on or before the day", () => {
  assert.equal(startOfWeek("2027-01-02"), "2027-01-02", "a Saturday stays where it is");
  assert.equal(startOfWeek("2027-01-05"), "2027-01-02");
  assert.equal(startOfWeek("2027-01-08"), "2027-01-02", "Friday belongs to the week that began six days before");
  assert.equal(startOfWeek("2027-01-09"), "2027-01-09", "the next Saturday is its own week");
});

test("the week walks back across a month and a year", () => {
  assert.equal(startOfWeek("2027-02-02"), "2027-01-30");
  assert.equal(startOfWeek("2027-01-01"), "2026-12-26");
});

test("a day that is not a date is handed back untouched", () => {
  assert.equal(startOfWeek(""), "");
  assert.equal(startOfWeek("not-a-day"), "not-a-day");
});

test("an empty week is drawn from the branch's hours, not from a guess", () => {
  assert.deepEqual(axisWindow({ days: WEEK_OF_JAN_2, hours: CENTRE_WEEK, visits: [] }), {
    start: 9 * 60,
    end: 23 * 60,
  });
});

test("a week whose latest day opens late still draws the whole span of days", () => {
  // Friday opens at two; the widest window across the seven days is what the axis holds.
  assert.deepEqual(axisWindow({ days: ["2027-01-08"], hours: CENTRE_WEEK, visits: [] }), {
    start: 14 * 60,
    end: 23 * 60,
  });
});

test("a visit inside the hours does not move the axis", () => {
  assert.deepEqual(
    axisWindow({
      days: WEEK_OF_JAN_2,
      hours: CENTRE_WEEK,
      visits: [{ time: "17:30", duration: 30 }],
    }),
    { start: 9 * 60, end: 23 * 60 },
  );
});

test("a visit outside the hours is still drawn, because losing it is worse", () => {
  assert.deepEqual(
    axisWindow({
      days: WEEK_OF_JAN_2,
      hours: CENTRE_WEEK,
      visits: [{ time: "05:30", duration: 30 }],
    }),
    { start: 5 * 60, end: 23 * 60 },
  );
});

test("a centre with no hours keeps the shape it had: the visits, plus an hour either side", () => {
  assert.deepEqual(
    axisWindow({ days: WEEK_OF_JAN_2, hours: null, visits: [{ time: "13:30", duration: 30 }] }),
    { start: 12 * 60, end: 20 * 60 },
  );
});

test("a centre with no hours and nothing booked still draws eight hours", () => {
  assert.deepEqual(axisWindow({ days: WEEK_OF_JAN_2, hours: null, visits: [] }), {
    start: 8 * 60,
    end: 16 * 60,
  });
});

test("a closed day draws nothing but the clinic's own day", () => {
  const closed = { sat: { closed: true, windows: [] } };

  assert.deepEqual(axisWindow({ days: ["2027-01-02"], hours: closed, visits: [] }), {
    start: 8 * 60,
    end: 16 * 60,
  });
});

test("a closing time late in the night is drawn to where it closes", () => {
  const late = { sat: { closed: false, windows: [{ from: "09:00", to: "23:59" }] } };

  assert.deepEqual(axisWindow({ days: ["2027-01-02"], hours: late, visits: [] }), {
    start: 9 * 60,
    end: 24 * 60,
  });
});

test("a branch that opens at seven is drawn from seven, not from nine", () => {
  const early = { sat: { closed: false, windows: [{ from: "07:00", to: "15:00" }] } };

  assert.deepEqual(axisWindow({ days: ["2027-01-02"], hours: early, visits: [] }), {
    start: 7 * 60,
    end: 15 * 60,
  });

  // And a visit inside those hours does not lift the start either.
  assert.deepEqual(
    axisWindow({ days: ["2027-01-02"], hours: early, visits: [{ time: "07:30", duration: 30 }] }),
    { start: 7 * 60, end: 15 * 60 },
  );
});

test("a branch that opens before six in the morning is drawn from its own hour", () => {
  const dawn = { sat: { closed: false, windows: [{ from: "05:00", to: "09:00" }] } };

  assert.deepEqual(axisWindow({ days: ["2027-01-02"], hours: dawn, visits: [] }), {
    start: 5 * 60,
    end: 9 * 60,
  });
});

test("a branch with no hours at all says so: visits plus an hour, or eight hours", () => {
  // No week, no visits: the day the grid has always drawn.
  assert.deepEqual(axisWindow({ days: ["2027-01-02"], hours: null, visits: [] }), { start: 8 * 60, end: 16 * 60 });
  assert.deepEqual(axisWindow({ days: ["2027-01-02"], hours: {}, visits: [] }), { start: 8 * 60, end: 16 * 60 });

  // No week, one visit at seven: the visit with an hour either side, and a day's height.
  assert.deepEqual(
    axisWindow({ days: ["2027-01-02"], hours: null, visits: [{ time: "07:00", duration: 30 }] }),
    { start: 6 * 60, end: 14 * 60 },
  );
});
