import test from "node:test";
import assert from "node:assert/strict";
import { readdirSync, readFileSync, statSync, existsSync } from "node:fs";
import { join, relative, sep } from "node:path";
import { fileURLToPath } from "node:url";

/**
 * The same rule the PHP suite holds, kept runnable from the interface's own folder:
 * `npm test` fails the moment a sample person, a sample date or an assumed currency
 * glyph comes back to a screen.
 */

const root = fileURLToPath(new URL("../src", import.meta.url));

const DEMO_MARKERS = ["nileclinic", "حسام الدين", "سارة عبد الرحمن", "منى عبد العزيز", "كريم فؤاد", "TODAY_LABEL", "2026-12-21"];
const PLATFORM_NAME_FILES = ["app/client.tsx", "components/door.tsx", "app/api/session/route.ts", "app/c/[code]/page.tsx", "lib/sign-in-message.ts"];
const CURRENCY_GLYPHS = ["ج.م", "ر.س", "د.إ"];

function sources(dir = root) {
  const found = {};

  for (const name of readdirSync(dir)) {
    const path = join(dir, name);
    const stat = statSync(path);

    if (stat.isDirectory()) {
      Object.assign(found, sources(path));
      continue;
    }

    if (!/\.(ts|tsx|js)$/.test(name)) continue;

    found[relative(root, path).split(sep).join("/")] = readFileSync(path, "utf8");
  }

  return found;
}

test("the sample dataset is gone", () => {
  assert.equal(existsSync(join(root, "lib/data.ts")), false);
});

test("no screen carries a sample value", () => {
  const offences = [];

  for (const [file, body] of Object.entries(sources())) {
    for (const marker of DEMO_MARKERS) {
      if (body.includes(marker)) offences.push(`${file}: ${marker}`);
    }
  }

  assert.deepEqual(offences, []);
});

test("the deployment name stays on the doors", () => {
  const offences = Object.entries(sources())
    .filter(([file, body]) => !PLATFORM_NAME_FILES.includes(file) && body.includes("ClinicFlow"))
    .map(([file]) => file);

  assert.deepEqual(offences, []);
});

test("a currency glyph is written in one place only", () => {
  const offences = [];

  for (const [file, body] of Object.entries(sources())) {
    if (file === "lib/currency.js") continue;

    for (const glyph of CURRENCY_GLYPHS) {
      if (body.includes(glyph)) offences.push(`${file}: ${glyph}`);
    }
  }

  assert.deepEqual(offences, []);
});
