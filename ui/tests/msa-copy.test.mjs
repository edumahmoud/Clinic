import test from "node:test";
import assert from "node:assert/strict";
import { readdirSync, readFileSync, statSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, resolve, join } from "node:path";

/**
 * The console and the API speak one Arabic: the written one.
 *
 * The owner read «تقدر تلغي حتى ٦ ساعات» and «اليوم مفتوح من غير فترات — مش هيظهر
 * مواعيد» and asked for فصحى. Words like «فيه» and «يبقى» are not the fault - they are
 * correct فصحى - so this list holds only the structures that are unmistakably Egyptian:
 * the negating «مش», the colloquial future «هيـ/هتـ», the passive «اتـ» on a past verb,
 * «لسه», «عشان», «زي», «دي/ده», «إيه», «اللي», «مفيش», «دلوقتي», «ياريت».
 *
 * A screen's name is not copy and does not move: «تأكيد الحجز» and «في الانتظار» stay
 * exactly as the owner named them, so the file that holds the sidebar is read for
 * sentences only.
 */

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, "../..");

const ARABIC = /[\u0600-\u06FF]/;
const WORD = /[\u0600-\u06FF]+/g;

const COLLOQUIAL = new Set([
  "مش", "مفيش", "دي", "ده", "دا", "إيه", "ايه", "اللي", "لسه", "عشان", "علشان",
  "بتاع", "بتاعة", "بتاعت", "زي", "ليه", "دلوقتي", "حاجة", "حاجات", "ياريت",
  "اتعمل", "اتعملت", "اتعطل", "اتعطّل", "اتبعت", "اتبعتت", "اتحجز", "اتنقلت",
  "اتفعّل", "اتفعّلش", "مابدأتش", "اتحركتش", "هيتعمل", "هيتحسب", "هيتفعّل",
  "هيظهر", "هتظهر", "هتبقى", "هيبقى", "هيوصله", "هيشوفه", "هتدخل",
]);

const flags = (text) => {
  const out = new Set();
  for (const word of text.match(WORD) ?? []) if (COLLOQUIAL.has(word)) out.add(word);
  return [...out];
};

const walk = (dir) =>
  readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) return name === "node_modules" || name === ".next" ? [] : walk(path);
    return [path];
  });

test("the API's Arabic is written Arabic, not Egyptian", () => {
  const offenders = [];
  for (const file of readdirSync(resolve(root, "lang/ar")).filter((one) => one.endsWith(".php"))) {
    const text = readFileSync(resolve(root, "lang/ar", file), "utf8");
    for (const line of text.split("\n")) {
      if (!ARABIC.test(line)) continue;
      const found = flags(line);
      if (found.length > 0) offenders.push(`${file}: ${found.join(", ")} — ${line.trim().slice(0, 90)}`);
    }
  }

  assert.deepEqual(offenders, [], `Egyptian Arabic in lang/ar:\n${offenders.join("\n")}`);
});

test("the console's Arabic is written Arabic, not Egyptian", () => {
  const offenders = [];
  for (const file of walk(resolve(root, "ui/src"))) {
    if (!/\.(tsx|ts|js|jsx|mjs)$/.test(file)) continue;
    const text = readFileSync(file, "utf8");
    text.split("\n").forEach((line, index) => {
      if (!ARABIC.test(line)) return;
      // A comment is the code talking to itself, not to a person on the screen.
      const trimmed = line.trim();
      if (trimmed.startsWith("//") || trimmed.startsWith("*") || trimmed.startsWith("/*") || trimmed.startsWith("{/*")) return;
      const found = flags(line);
      if (found.length > 0) offenders.push(`${file.replace(root + "/", "")}:${index + 1}: ${found.join(", ")}`);
    });
  }

  assert.deepEqual(offenders, [], `Egyptian Arabic in the console:\n${offenders.join("\n")}`);
});
