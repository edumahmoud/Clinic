import test from "node:test";
import assert from "node:assert/strict";

import { NAV_ITEMS, canScreen, canTakePayment, homeFor, landingFor, visibleNav, worksCalls } from "../src/lib/nav.js";

/**
 * The sidebar offers the team section to whoever may manage the team.
 *
 * A manager adds an employee, gives them a job, and expects the section that manages the
 * rest of the team to be there for them. The rules are the same ones the screens ask
 * about, so this is the same answer the sidebar draws.
 */

const profile = (roles, capabilities) => ({ roles, capabilities, patient: false, platform: false, readOnly: false });

test("the team section is named the same everywhere and sits under management", () => {
  const item = NAV_ITEMS.find((one) => one.key === "team");

  assert.ok(item);
  assert.equal(item.label, "الموظفين");
  assert.equal(item.group, "admin");
  assert.equal(item.href, "/app/team");
});

test("a supervisor always sees it", () => {
  assert.ok(visibleNav(profile(["provider_supervisor"], [])).some((one) => one.key === "team"));
});

test("an employee holding the staff capability sees it too", () => {
  const employee = profile(["booking_employee"], ["staff", "operations"]);

  assert.equal(canScreen(employee, "team"), true);
  assert.ok(visibleNav(employee).some((one) => one.key === "team"));
});

test("an employee without it does not", () => {
  const desk = profile(["booking_employee"], ["operations"]);

  assert.equal(canScreen(desk, "team"), false);
  assert.equal(visibleNav(desk).some((one) => one.key === "team"), false);
});

test("a doctor never sees the team section", () => {
  assert.equal(canScreen(profile(["doctor"], ["clinical"]), "team"), false);
});

test("the calls queue is the grant and nothing else", () => {
  // The API sends `calls` to the phone line (confirmed live on /me/memberships), so the
  // queue follows the grant alone - the bridge that carried an old API is gone.
  const phone = profile(["booking_employee"], ["booking", "calls"]);
  assert.equal(canScreen(phone, "calls"), true);
  assert.equal(visibleNav(phone).some((one) => one.key === "calls"), true);

  // Booking without the grant is not the phone line any more, and the door never is.
  assert.equal(canScreen(profile(["booking_employee"], ["booking"]), "calls"), false);
  assert.equal(canScreen(profile(["booking_employee"], ["booking", "operations", "collection"]), "calls"), false);
});

test("the supervisor works the queue by role, as the API's gate already lets him", () => {
  // `EnsureProviderCapability` asks the `provider_capability` Gate, and that gate answers
  // yes to a supervisor for every capability. The console read the grant list alone, so
  // the owner opened the calls screen on the desk's timetable: a follow-up was counted in
  // the header and never drawn, and the claim buttons were not there at all.
  assert.equal(worksCalls(profile(["provider_supervisor"], ["booking"])), true);
  assert.equal(worksCalls(profile(["booking_employee"], ["booking", "calls"])), true);
  assert.equal(worksCalls(profile(["booking_employee"], ["booking"])), false);
});

/**
 * Where a member lands, and the post the console hires them into.
 *
 * A call-centre account made from the team screen was given `booking` alone, so it had
 * no front door: the root sent it to the dashboard and the dashboard refused it with
 * "your permissions open no screen" while its sidebar listed two. The queue is the
 * screen the phones work from, and it is theirs by post.
 */

test("the call centre lands on the calls queue it is hired to work", () => {
  const phoneLine = profile(["booking_employee"], ["booking", "calls"]);

  assert.equal(canScreen(phoneLine, "dashboard"), false);
  assert.equal(canScreen(phoneLine, "calls"), true);
  assert.equal(homeFor(phoneLine), "/app/calls");
});

test("a member whose grants stop at booking still has a front door", () => {
  const bookingOnly = profile(["booking_employee"], ["booking"]);

  assert.equal(homeFor(bookingOnly), "/app/book");
  assert.notEqual(landingFor(bookingOnly), "/app");
});

test("the desk is not offered the patients directory", () => {
  const desk = {
    post: "reception",
    roles: ["booking_employee"],
    capabilities: ["booking", "operations", "collection"],
    patient: false,
    platform: false,
    readOnly: false,
  };

  assert.equal(canScreen(desk, "patients"), false);
  assert.equal(visibleNav(desk).some((one) => one.key === "patients"), false);

  // The phone line reads the directory, and keeps it: hiding the section is the desk's
  // own requirement, not a new rule for everybody with a booking grant.
  const phones = {
    post: "call_center",
    roles: ["booking_employee"],
    capabilities: ["booking", "calls"],
    patient: false,
    platform: false,
    readOnly: false,
  };

  assert.equal(canScreen(phones, "patients"), true);
});

test("the desk takes the payment, and only finance refunds or sets the price", () => {
  const desk = {
    post: "reception",
    roles: ["booking_employee"],
    capabilities: ["booking", "operations", "collection"],
    patient: false,
    platform: false,
    readOnly: false,
  };
  const accountant = {
    post: "accountant",
    roles: ["accountant"],
    capabilities: ["finance", "collection", "reports"],
    patient: false,
    platform: false,
    readOnly: false,
  };
  const doctor = {
    post: "doctor",
    roles: ["doctor"],
    capabilities: ["clinical"],
    patient: false,
    platform: false,
    readOnly: false,
  };

  // The API's pay route answers `collection` as well as `finance`, so the desk is offered
  // the payment; the doctor holds neither and is not.
  assert.equal(canTakePayment(desk), true);
  assert.equal(canTakePayment(accountant), true);
  assert.equal(canTakePayment(doctor), false);
  assert.equal(canTakePayment({ ...desk, readOnly: true }), false);
});
