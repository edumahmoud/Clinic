import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/**
 * A branch-scoped grant is answered for the branch the request names.
 *
 * Reception at this centre holds `booking`, `operations` and `collection` on one branch,
 * and not provider-wide. The console asked for a patient without naming a branch, the API
 * refused with `branch_scope_required`, and the booking screen drew the refusal as an
 * empty result list - so the desk could not find a patient it was allowed to see.
 */

const read = (path) => readFileSync(fileURLToPath(new URL(`../src/${path}`, import.meta.url)), "utf8");

const visits = read("lib/visits.ts");
const book = read("app/app/book/client.tsx");
const patientFile = read("app/app/patients/[patient]/client.tsx");

test("both patient reads name their branch", () => {
  assert.match(visits, /patients\/\$\{encodeURIComponent\(patientId\)\}\$\{where\}/, "the patient file");
  assert.match(visits, /patients\?per_page=100\$\{search\}\$\{only\}\$\{order\}\$\{where\}/, "the search");
  assert.ok(visits.includes("&branch_id=${encodeURIComponent(branchId)}"), "as a query parameter the API reads");
});

test("the screens pass the branch they are working in", () => {
  assert.ok(book.includes("sessionBranch === \"\" ? null : sessionBranch"), "the booking screen");
  assert.ok(patientFile.includes("useProviderPatient(providerId, patientId, sessionBranch"), "the patient file");
});

test("a refused search says so instead of looking empty", () => {
  assert.ok(book.includes('patientsState === "error"'), "the refusal is drawn");
  assert.ok(book.includes("تعذّر البحث"), "with a sentence, not a blank list");
});
