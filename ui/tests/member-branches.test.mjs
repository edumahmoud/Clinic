import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * The manager sets which branches a member works on.
 *
 * The server has had the route since 28 December and the console had no screen, so the
 * branch a member was hired into was the only one they could ever work on. An empty list
 * is the whole centre, and the screen says that in words instead of leaving it implicit.
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const team = read("lib/team.ts");
const screen = read("app/app/team/client.tsx");
const reports = read("lib/reports.ts");

test("the console can write a member's branches", () => {
  assert.ok(team.includes('members/${membershipId}/branches`, "PUT", { branch_ids: branchIds }'));
});

test("the member row carries its branches", () => {
  assert.ok(reports.includes("branch_ids?: string[]"));
  assert.ok(reports.includes("branchIds: row.branch_ids ?? []"));
});

test("the screen says «كل الفروع» rather than leaving the default invisible", () => {
  assert.ok(screen.includes('"كل الفروع"'));
  assert.ok(screen.includes("editBranches.length === 0"), "the all-branches choice is a state of its own");
});

test("the branches are read from the API, not guessed", () => {
  assert.ok(screen.includes("setMemberBranches(providerId, editing.membershipId, editBranches)"));
});
