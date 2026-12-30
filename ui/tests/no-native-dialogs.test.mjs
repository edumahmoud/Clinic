import test from "node:test";
import assert from "node:assert/strict";
import { readdirSync, readFileSync, statSync } from "node:fs";
import { join, relative, sep } from "node:path";
import { fileURLToPath } from "node:url";

/**
 * No browser-native popups anywhere in the console.
 *
 * A native alert, confirm or prompt cannot be styled, cannot be read in Arabic, and looks
 * like a page error rather than the centre's own decision. Every question the console
 * asks is asked in its own dialog.
 */

const root = fileURLToPath(new URL("../src", import.meta.url));

function sources(dir = root, found = {}) {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) {
      sources(path, found);
      continue;
    }
    if (!/\.(ts|tsx)$/.test(name)) continue;
    found[relative(root, path).split(sep).join("/")] = readFileSync(path, "utf8");
  }

  return found;
}

const NATIVE = /window\.(alert|confirm|prompt)\s*\(/;

test("no screen opens a browser-native dialog", () => {
  const offenders = Object.entries(sources())
    .filter(([, text]) => NATIVE.test(text))
    .map(([path]) => path);

  assert.deepEqual(offenders, []);
});

test("the week's withdrawal is asked in the console's own dialog", () => {
  const screen = readFileSync(fileURLToPath(new URL("../src/app/app/schedule/client.tsx", import.meta.url)), "utf8");

  assert.ok(screen.includes("<Modal"), "a dialog from the design system");
  assert.ok(screen.includes("سحب الأسبوع"), "with a title that names the act");
  assert.ok(screen.includes("اسحب الأسبوع"), "and a button that says what it does");
});
