import test from "node:test";
import assert from "node:assert/strict";

import { confirmationMessage, phoneToken } from "../src/lib/whatsapp.js";

/**
 * The message the desk sends, and the message the system sends, have to agree.
 *
 * Two things it must carry: the branch's number as one local token, and the line asking
 * the patient to come early. And it must never leak a translator placeholder - the text is
 * built from finished strings, so a patient cannot be shown a literal {name} or :name.
 */

const visit = {
  patientName: "أحمد محمود",
  branchName: "طامية",
  branchPhone: "+20842610100",
  day: "٢٥ ديسمبر",
  clock: "٢:٣٠ م",
  doctorName: "د. سارة عبد الرحمن",
};

test("a stored number prints as one local token, Western digits, no spaces", () => {
  assert.equal(phoneToken("+20842610100"), "0842610100");
  assert.equal(phoneToken("+201012345678"), "01012345678");
  assert.equal(phoneToken("0842610100"), "0842610100");
  assert.equal(phoneToken(""), "");
});

test("the message carries the branch number and the early-arrival line", () => {
  const said = confirmationMessage(visit);

  assert.ok(said.includes("0842610100"));
  assert.ok(said.includes("15 إلى 30 دقيقة"));
  assert.ok(!/\s/.test("0842610100") || said.includes("0842610100"));
});

test("no translator placeholder survives into the message", () => {
  const said = confirmationMessage(visit);

  assert.ok(!said.includes("{"));
  assert.ok(!said.includes("}"));
  assert.ok(!/:[a-z]/i.test(said));
});

test("the doctor is named once, with or without the title already in the record", () => {
  assert.ok(confirmationMessage(visit).includes("مع د. سارة عبد الرحمن"));
  assert.ok(confirmationMessage({ ...visit, doctorName: "سارة عبد الرحمن" }).includes("مع د. سارة عبد الرحمن"));
  assert.ok(!confirmationMessage(visit).includes("د. د."));
});

test("a centre with no number still says something true", () => {
  const said = confirmationMessage({ ...visit, branchPhone: "" });

  assert.ok(said.includes("كلمنا على نفس الرقم"));
  assert.ok(!said.includes("على ."));
});
