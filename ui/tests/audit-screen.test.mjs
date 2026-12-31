import test from "node:test";
import assert from "node:assert/strict";

import { NAV_ITEMS, canScreen, visibleNav } from "../src/lib/nav.js";
import { AUDIT_RANGES, ENTITY_TYPE_LABEL, ENTITY_TYPE_ORDER, auditPath, auditWindow, localMidnightUtc } from "../src/lib/audit.js";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, resolve } from "node:path";

/**
 * The activity log is the supervisor's own screen, and its filters are the questions a
 * supervisor asks of it: what happened today, of this kind, by this person.
 *
 * The API keeps the log behind `provider.audit`, which no capability opens. The sidebar
 * has to answer the same way, or it offers an entry that refuses the person who pressed
 * it - the exact complaint the branches screen produced in #47.
 */

const profile = (roles, capabilities) => ({ roles, capabilities, patient: false, platform: false, readOnly: false });

test("the activity log is a screen in the sidebar, under management", () => {
  const item = NAV_ITEMS.find((one) => one.key === "audit");

  assert.ok(item);
  assert.equal(item.label, "سجل النشاط");
  assert.equal(item.href, "/app/audit");
  assert.equal(item.group, "admin");
});

test("the supervisor sees it and nobody else does", () => {
  const supervisor = profile(["provider_supervisor"], []);
  assert.equal(canScreen(supervisor, "audit"), true);
  assert.ok(visibleNav(supervisor).some((one) => one.key === "audit"));

  // Every capability the API knows, and none of them opens this screen.
  for (const capability of ["finance", "collection", "clinical", "staff", "reports", "operations", "booking", "calls"]) {
    const employee = profile(["booking_employee"], [capability]);

    assert.equal(canScreen(employee, "audit"), false, `${capability} must not open the activity log`);
    assert.equal(visibleNav(employee).some((one) => one.key === "audit"), false);
  }
});

test("a day filter starts at the Cairo midnight, not at the database's", () => {
  // Cairo is two hours ahead of UTC, so the local day starts at 22:00 the evening before.
  const midnight = localMidnightUtc("2026-12-31");

  assert.equal(midnight.toISOString(), "2026-12-30T22:00:00.000Z");
});

test("today covers exactly one local day, from its first second to its last", () => {
  const window = auditWindow("day", "2026-12-31");

  assert.equal(window.from, "2026-12-30 22:00:00");
  assert.equal(window.to, "2026-12-31 21:59:59");
});

test("a week back from the shown day starts seven days earlier", () => {
  const window = auditWindow("7", "2026-12-31");

  assert.equal(window.from, "2026-12-24 22:00:00");
  assert.equal(window.to, "2026-12-31 21:59:59");
});

test("all of it sends no bounds at all", () => {
  assert.deepEqual(auditWindow("all", "2026-12-31"), {});
});

test("the request carries the page, the type, the search and the window", () => {
  const path = auditPath({
    providerId: "provider-1",
    page: 3,
    perPage: 25,
    entityType: "appointment",
    search: "  سارة  ",
    rangeKey: "day",
    day: "2026-12-31",
  });

  const url = new URL(path, "https://console.test");

  assert.equal(url.pathname.endsWith("providers/provider-1/audit-log"), true);
  assert.equal(url.searchParams.get("page"), "3");
  assert.equal(url.searchParams.get("per_page"), "25");
  assert.equal(url.searchParams.get("entity_type"), "appointment");
  assert.equal(url.searchParams.get("q"), "سارة");
  assert.equal(url.searchParams.get("from"), "2026-12-30 22:00:00");
  assert.equal(url.searchParams.get("to"), "2026-12-31 21:59:59");
});

test("an empty filter is not sent as an empty question", () => {
  const url = new URL(auditPath({ providerId: "provider-1", rangeKey: "all", day: "2026-12-31", search: "   " }), "https://console.test");

  assert.equal(url.searchParams.has("q"), false);
  assert.equal(url.searchParams.has("entity_type"), false);
  assert.equal(url.searchParams.has("from"), false);
  assert.equal(url.searchParams.has("to"), false);
});

test("every type the filter offers has a word, and every word has a type", () => {
  for (const type of ENTITY_TYPE_ORDER) {
    assert.equal(typeof ENTITY_TYPE_LABEL[type], "string", `${type} needs a label`);
    assert.notEqual(ENTITY_TYPE_LABEL[type].trim(), "");
  }

  for (const type of Object.keys(ENTITY_TYPE_LABEL)) {
    assert.ok(ENTITY_TYPE_ORDER.includes(type), `${type} is labelled but never offered`);
  }
});

const here = dirname(fileURLToPath(import.meta.url));
// The label module is TypeScript and this runner loads plain JavaScript, so its keys are
// read as text: the keys are what is being checked, not behaviour.
const labels = readFileSync(resolve(here, "../src/lib/labels.ts"), "utf8");
const labelledActions = new Set([...labels.matchAll(/^ {2}"([a-z_]+(?:\.[a-z_]+)+)": "/gm)].map((match) => match[1]));

test("the log's own action keys read as sentences, never as keys", () => {
  // Every action the production log held before it was cleared. A key that reaches a
  // screen as `payment.voided` shows the clinic's staff the database's vocabulary.
  const recorded = [
    "slots.withdrawn",
    "provider.updated",
    "appointment.confirmation.confirmed",
    "appointment.confirmation.claimed",
    "appointment.confirmation.confirmed_in_person",
    "payment.voided",
    "payment.collected",
    "payment.refunded",
    "member.added",
    "member.updated",
    "member.suspended",
    "member.removed",
    "member.branches_changed",
    "offering.created",
    "offering.updated",
    "appointment.rescheduled",
    "specialty.photo_updated",
    "specialty.created",
    "specialty.deleted",
    "provider.logo_replaced",
    "provider.pattern_replaced",
    "provider.pattern_removed",
    "doctor.photo_updated",
    "service.photo_updated",
    "service.created",
    "service.updated",
    "display_token.issued",
    "display_token.revoked",
    "schedule.published",
    "schedule.retired",
    "slots.generated",
    "branch.created",
    "branch.updated",
    "service_category.created",
    "service_category.updated",
    "attachment.deleted",
    "medical_record.written",
  ];

  for (const action of recorded) {
    assert.ok(labelledActions.has(action), `${action} has no words on the activity screen`);
  }
});

test("the ranges are the four a person reads a log with", () => {
  assert.deepEqual(
    AUDIT_RANGES.map((one) => one.key),
    ["day", "7", "30", "all"],
  );
});
