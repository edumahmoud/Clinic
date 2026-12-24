import test from "node:test";
import assert from "node:assert/strict";

import { APPOINTMENT_COUNT, SERVICE_COUNT, VISIT_COUNT, counted } from "../src/lib/count.js";

/**
 * A count and its noun.
 *
 * Arabic changes the noun five times on the way up from zero, and the console prints
 * these counts on the doctors, records and reports screens. Every band is walked, plus
 * the two edges that used to read «11 خدمة واحدة» and «0 موعد واحد».
 */

test("zero takes the plural after لا", () => {
  assert.equal(counted(0, APPOINTMENT_COUNT), "لا مواعيد");
  assert.equal(counted(0, VISIT_COUNT), "لا زيارات");
});

test("one and two stand without a digit", () => {
  assert.equal(counted(1, APPOINTMENT_COUNT), "موعد واحد");
  assert.equal(counted(2, APPOINTMENT_COUNT), "موعدان");
  assert.equal(counted(2, SERVICE_COUNT), "خدمتان");
});

test("three to ten take the plural", () => {
  assert.equal(counted(3, APPOINTMENT_COUNT), "3 مواعيد");
  assert.equal(counted(10, SERVICE_COUNT), "10 خدمات");
});

test("eleven to ninety-nine take the accusative singular", () => {
  assert.equal(counted(11, APPOINTMENT_COUNT), "11 موعدًا");
  assert.equal(counted(11, SERVICE_COUNT), "11 خدمة");
  assert.equal(counted(70, APPOINTMENT_COUNT), "70 موعدًا");
  assert.equal(counted(99, VISIT_COUNT), "99 زيارة");
});

test("a hundred and over take the bare singular", () => {
  assert.equal(counted(100, APPOINTMENT_COUNT), "100 موعد");
  assert.equal(counted(104, SERVICE_COUNT), "104 خدمة");
});
