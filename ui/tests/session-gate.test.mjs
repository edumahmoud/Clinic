import test from "node:test";
import assert from "node:assert/strict";

import { sessionGate } from "../src/lib/gate.js";

/**
 * Waiting is not signed out.
 *
 * The app drew «يجب تسجيل الدخول أولًا» whenever it did not yet know who was signed in,
 * so every fresh mount flashed the door before the real screen. The three states are
 * decided here, once, and only one of them is the door.
 */

test("a session that has not answered yet is a placeholder, never the door", () => {
  assert.equal(sessionGate({ mounted: false, signedIn: false, hasProfile: false }), "waiting");
  assert.equal(sessionGate({ mounted: false, signedIn: true, hasProfile: true }), "waiting");
});

test("a signed-in account whose role is still being read waits too", () => {
  assert.equal(sessionGate({ mounted: true, signedIn: true, hasProfile: false }), "waiting");
});

test("only an answer of no session draws the door", () => {
  assert.equal(sessionGate({ mounted: true, signedIn: false, hasProfile: false }), "signed-out");
});

test("a signed-in account with its role ready draws the screen", () => {
  assert.equal(sessionGate({ mounted: true, signedIn: true, hasProfile: true }), "ready");
});

test("navigating with a session never reaches the door", () => {
  // Every moment of a client-side navigation: mounted, signed in, profile known.
  const states = [
    { mounted: true, signedIn: true, hasProfile: true },
    { mounted: true, signedIn: true, hasProfile: true },
    { mounted: true, signedIn: true, hasProfile: true },
  ];

  assert.deepEqual(
    states.map(sessionGate),
    ["ready", "ready", "ready"],
  );
});
