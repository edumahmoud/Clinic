import test from "node:test";
import assert from "node:assert/strict";

import { hasPatientDirectory, patientLookupIsPhoneOnly } from "../src/lib/patient-directory.js";

/**
 * Who reads the patient directory, and who gets one phone number.
 *
 * The API answers this by the member's post: reception gets a phone lookup and no list,
 * the manager, the call centre and a doctor read the directory, the accountant reads
 * neither. The console has to give the same answer, because the screen it draws decides
 * whether it asks for the list at all - a screen that asks with reception's grants gets
 * a 403 and shows a refusal where the lookup should have been.
 *
 * Reception holds `booking` and `operations`, so a capability-only test would pass here
 * and fail against the live API. That is the drift this test exists to stop.
 */

const profile = (post, roles, capabilities) => ({
  post,
  roles,
  capabilities,
  patient: false,
  platform: false,
  readOnly: false,
});

const reception = profile("reception", ["booking_employee"], ["booking", "collection", "operations"]);
const manager = profile(null, ["provider_supervisor"], ["finance", "collection", "clinical", "staff", "reports", "operations"]);
const callCentre = profile("call_centre", ["booking_employee"], ["booking", "collection", "operations"]);
const accountant = profile("accountant", ["accountant"], ["finance", "reports"]);
const doctor = profile("doctor", ["doctor"], ["clinical"]);

test("reception looks a patient up by phone and is never given the list", () => {
  assert.equal(patientLookupIsPhoneOnly(reception), true);
  assert.equal(hasPatientDirectory(reception), false);
});

test("the manager and the call centre read the directory", () => {
  assert.equal(patientLookupIsPhoneOnly(manager), false);
  assert.equal(hasPatientDirectory(manager), true);
  assert.equal(patientLookupIsPhoneOnly(callCentre), false);
  assert.equal(hasPatientDirectory(callCentre), true);
});

test("a doctor reads the directory, not the desk's phone lookup", () => {
  assert.equal(patientLookupIsPhoneOnly(doctor), false);
  assert.equal(hasPatientDirectory(doctor), true);
});

test("the accountant gets neither the list nor the lookup", () => {
  assert.equal(patientLookupIsPhoneOnly(accountant), false);
  assert.equal(hasPatientDirectory(accountant), false);
});

test("the two answers cannot drift apart", () => {
  for (const one of [reception, manager, callCentre, accountant, doctor]) {
    if (patientLookupIsPhoneOnly(one)) assert.equal(hasPatientDirectory(one), false);
  }
});
