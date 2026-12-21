#!/usr/bin/env node
/**
 * Every locale carries every key.
 *
 * A screen that ships in one language only is a screen half the clinic cannot read,
 * so this runs in CI and fails the build when ar.json and en.json disagree about a
 * key - either direction, at any depth.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const dir = join(here, '..', 'i18n');

const files = readdirSync(dir).filter((name) => name.endsWith('.json')).sort();

if (files.length < 2) {
  console.error(`expected at least two locale files in ${dir}, found ${files.length}`);
  process.exit(1);
}

const flatten = (value, prefix = '', out = new Set()) => {
  if (value !== null && typeof value === 'object' && !Array.isArray(value)) {
    for (const [key, child] of Object.entries(value)) {
      flatten(child, prefix === '' ? key : `${prefix}.${key}`, out);
    }
    return out;
  }
  out.add(prefix);
  return out;
};

const locales = new Map();
for (const file of files) {
  const parsed = JSON.parse(readFileSync(join(dir, file), 'utf8'));
  locales.set(file, flatten(parsed));
}

const [reference, ...others] = [...locales.keys()];
let failed = false;

for (const [file, keys] of locales) {
  if (file === reference) continue;
  const missing = [...locales.get(reference)].filter((key) => !keys.has(key));
  const extra = [...keys].filter((key) => !locales.get(reference).has(key));
  if (missing.length > 0) {
    failed = true;
    console.error(`${file} is missing ${missing.length} key(s) ${reference} has:`);
    for (const key of missing.sort()) console.error(`  - ${key}`);
  }
  if (extra.length > 0) {
    failed = true;
    console.error(`${file} has ${extra.length} key(s) ${reference} does not:`);
    for (const key of extra.sort()) console.error(`  + ${key}`);
  }
}

if (failed) process.exit(1);

console.log(`locales agree: ${files.join(', ')}`);
