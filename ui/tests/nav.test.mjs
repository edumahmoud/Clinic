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
