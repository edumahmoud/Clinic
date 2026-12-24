import test from "node:test";
import assert from "node:assert/strict";

import { memberLabel, POST_LABEL } from "../src/lib/identity.js";

/**
 * Two members, one role, two jobs.
 *
 * The desk and the phone line are both `booking_employee`: the role is a permission shape
 * and the post is the job. A header that names the role calls a call-centre hire a
 * receptionist - the same fault reported twice - so the label is decided by the post, and
 * this test fails if two members who share a role and differ in post ever read the same.
 */

const ROLE_LABEL = { booking_employee: "استقبال وكول سنتر", doctor: "طبيب", accountant: "محاسب" };

const member = (post) => ({
  post,
  role: "booking_employee",
  label: memberLabel(post, ROLE_LABEL.booking_employee),
});

test("a call-centre member and a reception member do not read the same", () => {
  const call = member("call_center");
  const reception = member("reception");

  assert.notEqual(call.label, reception.label);
  assert.equal(call.label, "كول سنتر");
  assert.equal(reception.label, "استقبال");
});

test("the post wins over the role, for every post the API can send", () => {
  for (const [post, word] of Object.entries(POST_LABEL)) {
    assert.equal(memberLabel(post, "استقبال وكول سنتر"), word);
  }
});

test("a post this build does not know falls back to the role, not to a wrong job", () => {
  assert.equal(memberLabel("physio", ROLE_LABEL.booking_employee), ROLE_LABEL.booking_employee);
  assert.equal(memberLabel(null, ROLE_LABEL.doctor), "طبيب");
  assert.equal(memberLabel(undefined, undefined), "موظف");
});
