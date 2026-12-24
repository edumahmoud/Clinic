import test from "node:test";
import assert from "node:assert/strict";

import { NAV_ITEMS, canScreen, visibleNav } from "../src/lib/nav.js";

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

test("the calls queue opens for the phone line with or without the new grant", () => {
  // Before the API sends `calls`: the phone line is the member who books without taking
  // arrivals, and the queue must still open for them.
  const beforeTheGrant = profile(["booking_employee"], ["booking"]);
  assert.equal(canScreen(beforeTheGrant, "calls"), true);
  assert.equal(visibleNav(beforeTheGrant).some((one) => one.key === "calls"), true);

  // After it lands: the grant decides, and the door still does not get the queue.
  const withTheGrant = profile(["booking_employee"], ["booking", "calls"]);
  assert.equal(canScreen(withTheGrant, "calls"), true);

  const door = profile(["booking_employee"], ["booking", "operations", "collection"]);
  assert.equal(canScreen(door, "calls"), false);
});
