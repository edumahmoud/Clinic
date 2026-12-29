import test from "node:test";
import assert from "node:assert/strict";

import { normalisePhone } from "../src/lib/phone.js";

/**
 * The number a person types, said the way the API reads it.
 *
 * No field asks for a country code: staff type the number they have in front of them, and
 * the guess happens once, here, so every screen behaves the same way.
 */

test("a local mobile becomes E.164", () => {
  assert.equal(normalisePhone("01012345678").value, "+201012345678");
  assert.equal(normalisePhone("0101 234 5678").value, "+201012345678");
  assert.equal(normalisePhone("0101-234-5678").value, "+201012345678");
  assert.equal(normalisePhone("0101.234.5678").value, "+201012345678");
});

test("a landline becomes E.164 too", () => {
  assert.equal(normalisePhone("0222345678").value, "+20222345678");
  assert.equal(normalisePhone("022234567").value, "+2022234567");
});

test("a number typed without its trunk zero still reads", () => {
  assert.equal(normalisePhone("1012345678").value, "+201012345678");
  assert.equal(normalisePhone("22234567").value, "+2022234567");
});

test("an international number is kept, never double-prefixed", () => {
  assert.equal(normalisePhone("+201012345678").value, "+201012345678");
  assert.equal(normalisePhone("+44 7700 900123").value, "+447700900123");
  assert.equal(normalisePhone("00201012345678").value, "+201012345678");
});

test("an empty field is empty, not a mistake", () => {
  assert.equal(normalisePhone("").value, "");
  assert.equal(normalisePhone("   ").value, "");
  assert.equal(normalisePhone(null).value, "");
});

test("what cannot be read says how to write it, without asking for a country code", () => {
  const short = normalisePhone("1234");
  const letters = normalisePhone("0101abc5678");

  assert.ok("error" in short);
  assert.ok("error" in letters);
  assert.match(short.error, /01012345678/);
  assert.doesNotMatch(short.error, /كود الدولة|\+20/);
  assert.doesNotMatch(letters.error, /كود الدولة|\+20/);
});

test("a phone typed the way people type it is searched as the record stores it", async () => {
  const { patientSearchQuery } = await import("../src/lib/phone.js");

  assert.equal(patientSearchQuery("0101 234 5678"), "01012345678");
  assert.equal(patientSearchQuery("+20 101 234 5678"), "01012345678");
  assert.equal(patientSearchQuery("201012345678"), "01012345678");
  assert.equal(patientSearchQuery("  01012345678 "), "01012345678");
});

test("a name is searched exactly as written", async () => {
  const { patientSearchQuery } = await import("../src/lib/phone.js");

  assert.equal(patientSearchQuery("فاطمة علي"), "فاطمة علي");
  assert.equal(patientSearchQuery("Ahmed"), "Ahmed");
});

test("Arabic-Indic digits are the same number", async () => {
  const { normalisePhone, patientSearchQuery } = await import("../src/lib/phone.js");

  // An Arabic keyboard answers in these digits; the API reads Latin ones.
  assert.deepEqual(normalisePhone("٠١٠١٢٣٤٥٦٧٨"), { value: "+201012345678" });
  assert.equal(patientSearchQuery("٠١٠١٢٣٤٥٦٧٨"), "01012345678");
});
