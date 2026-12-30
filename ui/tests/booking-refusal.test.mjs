import test from "node:test";
import assert from "node:assert/strict";

import { bookingRefusal } from "../src/lib/booking-refusal.js";

/**
 * The refusal the desk reads.
 *
 * The server owns the wording: `app.booking.refusals.*` in the API's language files is
 * the sentence a person gets, and the refusal body carries it as `message`. The console
 * prints that sentence and invents nothing. Only a refusal with no words of its own
 * falls back to the console's two sentences, and a reason code is never shown as text.
 */

test("the server's sentence is printed as it is", () => {
  const said = "الموعد ده محجوز بالفعل. اختار وقت تاني.";

  assert.equal(bookingRefusal("slot_already_reserved", said), said);
});

test("a slot conflict without words gets the desk's sentence", () => {
  assert.equal(bookingRefusal("slot_taken", null), "الموعد اتاخد من حد تاني. اختر وقتًا غيره.");
  assert.equal(bookingRefusal("slot_not_open", undefined), "الموعد اتاخد من حد تاني. اختر وقتًا غيره.");
});

test("anything else says the booking did not happen, never the reason code", () => {
  const said = bookingRefusal("patient_not_known_here", null);

  assert.equal(said, "تعذّر الحجز. راجع الاختيارات والصلاحية.");
  assert.ok(!said.includes("patient_not_known_here"));
});

test("an empty message is no message", () => {
  assert.equal(bookingRefusal("doctor_busy", "   "), "تعذّر الحجز. راجع الاختيارات والصلاحية.");
});

test("a second visit on the same day says what it is", () => {
  // The desk cannot fix this by picking another time today, so a generic
  // "check the choices" sentence sent them round the same loop.
  assert.equal(bookingRefusal("already_booked_that_day", null), "له موعد آخر في اليوم نفسه. راجع مواعيده قبل الحجز.");
});
