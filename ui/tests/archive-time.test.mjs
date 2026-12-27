import test from "node:test";
import assert from "node:assert/strict";

import { dateTimeLabel } from "../src/lib/archive-time.js";

/**
 * When the call was made and when the visit was closed.
 *
 * The API writes both in UTC with no zone marker, and the centre reads them in Cairo:
 * the value has to cross that line without drifting, or a call the desk made at two in
 * the afternoon reads as noon.
 */

test("a UTC moment is read as the centre's clock", () => {
  // 14:06 UTC is 16:06 in Cairo in winter.
  assert.equal(dateTimeLabel("2026-12-27 14:06:21"), "27 ديسمبر · 4:06 م");
});

test("a summer moment follows Cairo's own offset", () => {
  // Cairo is three hours ahead in summer, so 09:30 UTC is 12:30.
  assert.equal(dateTimeLabel("2027-07-01 09:30:00"), "1 يوليو · 12:30 م");
});

test("a value that already names its zone is left as it is", () => {
  assert.equal(dateTimeLabel("2026-12-27T14:06:21Z"), "27 ديسمبر · 4:06 م");
  assert.equal(dateTimeLabel("2026-12-27T16:06:21+02:00"), "27 ديسمبر · 4:06 م");
});

test("nothing to show is a dash, not an empty cell", () => {
  assert.equal(dateTimeLabel(null), "—");
  assert.equal(dateTimeLabel(""), "—");
});
