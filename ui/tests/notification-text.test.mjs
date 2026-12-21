import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, resolve } from "node:path";

/**
 * No notification reaches a screen as its key.
 *
 * The API names an event by its key, and the screens turn it into a sentence. A new
 * event added on the server with no words on the client would appear in the bell as
 * `appointment.something` - so the two lists are read from their own sources here and
 * compared, and a gap fails the suite instead of reaching a person.
 *
 * The server's closed list is the check constraint on `outbox_events`, which is the one
 * place every event has to be declared before it can be recorded. The label module is
 * TypeScript and this runner loads plain JavaScript, so the file is read as text rather
 * than imported: the keys are what is being checked, not behaviour.
 */

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, "../..");

const labels = readFileSync(resolve(root, "ui/src/lib/labels.ts"), "utf8");
const constraint = readFileSync(
  resolve(root, "database/migrations/2026_12_20_000054_create_reminders_and_broadcasts.php"),
  "utf8",
);

/** The newest CHECK on outbox_events: every event type the API is allowed to record. */
const serverEvents = new Set(
  [...constraint.slice(constraint.indexOf("outbox_event_type_chk"), constraint.indexOf("Schema::table")).matchAll(/'([a-z_]+\.[a-z_]+)'/g)].map(
    (match) => match[1],
  ),
);

const clientEvents = new Set(
  [...labels.matchAll(/^\s{2}"([a-z_]+\.[a-z_]+)": \(payload\) =>/gm)].map((match) => match[1]),
);

test("the server's list of events is the one this check reads", () => {
  assert.ok(serverEvents.size >= 15, `only ${serverEvents.size} event types were found in the constraint`);
  assert.ok(serverEvents.has("appointment.rescheduled"));
  assert.ok(serverEvents.has("appointment.reminder"));
});

test("every event the server can emit has a sentence on the client", () => {
  const missing = [...serverEvents].filter((event) => !clientEvents.has(event));

  assert.deepEqual(missing, [], `no words for: ${missing.join(", ")}`);
});

test("an event the client knows is never shown as its own title", () => {
  assert.ok(clientEvents.size >= serverEvents.size);

  for (const event of clientEvents) {
    assert.ok(!labels.includes(`title: "${event}"`), `${event} is used as its own title`);
  }
});

test("an unknown event has one neutral sentence to fall back to", () => {
  assert.ok(labels.includes('title: "إشعار جديد"'));
  assert.ok(!/title: [^"]*eventType/.test(labels));
});
