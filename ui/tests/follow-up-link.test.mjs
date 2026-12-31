import test from "node:test";
import assert from "node:assert/strict";

import { bookingHref } from "../src/lib/follow-up-link.js";

/**
 * A booking made for a follow-up has to name the follow-up it answers.
 *
 * The queue's «تأكيد» opens the ordinary booking screen. That screen used to carry only
 * the patient and the service, so the visit was made and the row that asked for it stayed
 * in the queue reading «لم يُحجز بعد» - to the patient and to the centre. The row travels
 * in the link now, and the booking screen tells the API which follow-up the new visit
 * settled (`markBooked`).
 */

const followUp = (over) => ({
  id: "6bf6d9ff-9c0c-46e1-9069-b00e75d12689",
  patientId: "fb281fcd-af47-400c-8b8d-168f46a30786",
  offeringId: null,
  ...over,
});

test("the booking link names the follow-up as well as the patient", () => {
  const url = new URL(bookingHref(followUp({})), "https://console.test");

  assert.equal(url.pathname, "/app/book");
  assert.equal(url.searchParams.get("patient"), "fb281fcd-af47-400c-8b8d-168f46a30786");
  assert.equal(url.searchParams.get("follow_up"), "6bf6d9ff-9c0c-46e1-9069-b00e75d12689");
  assert.equal(url.searchParams.has("offering"), false);
});

test("the service the doctor asked for still rides along", () => {
  const url = new URL(bookingHref(followUp({ offeringId: "offering-1" })), "https://console.test");

  assert.equal(url.searchParams.get("offering"), "offering-1");
  assert.equal(url.searchParams.get("follow_up"), "6bf6d9ff-9c0c-46e1-9069-b00e75d12689");
});
