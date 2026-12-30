import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * The records screen is a list, and a visit is read on its own page.
 *
 * The rows used to open in place. He has seen both now and wants the page: a list of
 * lines, and the visit on a screen of its own with a way back - the same shape the
 * patient app uses (owner, 2026-12-30).
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");
const list = read("app/app/records/client.tsx");
const page = read("app/app/records/[visit]/page.tsx");
const visit = read("app/app/records/[visit]/client.tsx");

test("a row is a link to the visit's own page", () => {
  assert.ok(list.includes("href={`/app/records/${encodeURIComponent(row.id)}`}"));
});

test("the list draws no sheet of its own", () => {
  assert.ok(!list.includes("<VisitRecord"), "the note belongs to the visit page, not the row");
  assert.ok(!list.includes('aria-expanded={row.id === current}'), "nothing expands in place");
});

test("the visit page reads the visit by id and carries a way back", () => {
  assert.ok(page.includes("params: Promise<{ visit: string }>"));
  assert.ok(visit.includes("useVisitById(providerId, visitId)"));
  assert.ok(visit.includes('href="/app/records"'));
  assert.ok(visit.includes("<VisitRecord"));
});
