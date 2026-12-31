import test from "node:test";
import assert from "node:assert/strict";

import { arabicDigits, clockWords, confirmationMessage, phoneToken } from "../src/lib/whatsapp.js";

/**
 * The message the owner approved, held to his own text.
 *
 * The desk sends this by hand from his WhatsApp, so it is not a draft: the greeting, the
 * centre in a sentence, one line for the day and the hour, one for the doctor and the
 * service, the branch on its own, then price, reference and phone, and the arrival line
 * last in his words. Anything that drifts from this is a patient reading something he did
 * not approve.
 */

const visit = {
  patientName: "فاطمة علي زكي",
  centreName: "مركز إتقان لطب الأسنان",
  day: "الخميس ٥ فبراير",
  clock: "٣",
  part: "مساءً",
  doctorName: "د. سارة عبد الرحمن",
  serviceName: "حشو ضرس",
  branchName: "طامية",
  priceMinor: 60000,
  currencyWord: "جنيه",
  reference: "CF-123456",
  branchPhone: "+20842610100",
};

const APPROVED = [
  "أهلاً فاطمة،",
  "موعدك في مركز إتقان لطب الأسنان اتأكد.",
  "",
  "الخميس ٥ فبراير — الساعة ٣ مساءً",
  "د. سارة عبد الرحمن · حشو ضرس",
  "فرع طامية",
  "",
  "سعر الخدمة: ٦٠٠ جنيه",
  "رقم الحجز: CF-123456",
  "للاستفسار: 0842610100",
  "",
  "يُرجى الحضور قبل الموعد بما بين ١٥ و٣٠ دقيقة.",
].join("\n");

test("the message is the approved text, character for character", () => {
  assert.equal(confirmationMessage(visit), APPROVED);
});

test("the greeting is the first name, and the centre is named in a sentence", () => {
  const said = confirmationMessage(visit);

  assert.ok(said.startsWith("أهلاً فاطمة،\n"));
  assert.ok(said.includes("موعدك في مركز إتقان لطب الأسنان اتأكد."));
});

test("the clock keeps its minutes when it has any, and loses :00 when it has none", () => {
  // `time12` prints Latin tabular digits; the message writes Arabic-Indic ones.
  assert.deepEqual(clockWords("9:00 ص"), { clock: "٩", part: "صباحاً" });
  assert.deepEqual(clockWords("12:30 م"), { clock: "١٢:٣٠", part: "مساءً" });
  assert.deepEqual(clockWords("3:00 م"), { clock: "٣", part: "مساءً" });
});

test("a half-past visit never prints as a whole hour", () => {
  const said = confirmationMessage({ ...visit, clock: "١٢:٣٠", part: "مساءً" });

  assert.ok(said.includes("الساعة ١٢:٣٠ مساءً"));
  assert.ok(!said.includes("الساعة ١٢ مساءً"));
});

test("numbers are Arabic-Indic except the one you dial", () => {
  assert.equal(arabicDigits(600), "٦٠٠");
  assert.equal(phoneToken("+20842610100"), "0842610100");
  assert.equal(phoneToken("+201012345678"), "01012345678");
});

test("the arrival line closes the message, in the written Arabic he asked for", () => {
  const said = confirmationMessage(visit);

  // The line was his own wording and he asked, on 31 December, for the written Arabic:
  // «وياريت تكون عندنا» became «يُرجى الحضور». It still closes the message.
  assert.ok(said.trimEnd().endsWith("يُرجى الحضور قبل الموعد بما بين ١٥ و٣٠ دقيقة."));
  assert.ok(!said.includes("15 إلى 30"));
});

test("no translator placeholder survives into the message", () => {
  const said = confirmationMessage(visit);

  assert.ok(!said.includes("{"));
  assert.ok(!said.includes("}"));
  assert.ok(!/:[a-z]/i.test(said));
});

test("a branch with no number drops the line instead of printing an empty one", () => {
  const said = confirmationMessage({ ...visit, branchPhone: "" });

  assert.ok(!said.includes("للاستفسار:"));
  assert.ok(said.includes("رقم الحجز: CF-123456"));
});
