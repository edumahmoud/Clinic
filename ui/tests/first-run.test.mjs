import test from "node:test";
import assert from "node:assert/strict";

import { firstRunDestination, roleHome } from "../src/lib/first-run.js";

/**
 * The first-run doors close on the server.
 *
 * `/setup` makes the deployment's first account and `/start` makes its first centre.
 * Neither may be drawn once its work is done: the answer comes from the API's own facts
 * (setup status, session, active memberships), so a stale link, a reload or a bookmarked
 * wizard is a redirect rather than a second setup.
 */

const anonymous = { needsSetup: false, signedIn: false, membershipCount: 0, platformAdmin: false };
const withCentre = { needsSetup: false, signedIn: true, membershipCount: 1, platformAdmin: false };
const noCentre = { needsSetup: false, signedIn: true, membershipCount: 0, platformAdmin: false };
const platformOnly = { needsSetup: false, signedIn: true, membershipCount: 0, platformAdmin: true };

test("a deployment with no account draws the setup screen", () => {
  assert.equal(
    firstRunDestination("setup", { ...anonymous, needsSetup: true }),
    null,
  );
});

test("a deployment that is already set up sends a stranger to the sign-in door", () => {
  assert.equal(firstRunDestination("setup", anonymous), "/");
});

test("a deployment that is already set up sends a signed-in account to its home", () => {
  assert.equal(firstRunDestination("setup", withCentre), "/app");
  assert.equal(firstRunDestination("setup", platformOnly), "/platform");
  // An account that started the setup and stopped before its centre continues there,
  // never from the first step.
  assert.equal(firstRunDestination("setup", noCentre), "/start");
});

test("an unanswered setup status does not block the door whose write is still refused", () => {
  assert.equal(firstRunDestination("setup", { ...anonymous, needsSetup: null }), null);
});

test("the centre step needs a session", () => {
  assert.equal(firstRunDestination("start", anonymous), "/");
});

test("the centre step is closed once the account works in a centre", () => {
  assert.equal(firstRunDestination("start", withCentre), "/app");
});

test("the centre step is open for a signed-in account with no centre", () => {
  assert.equal(firstRunDestination("start", noCentre), null);
  assert.equal(firstRunDestination("start", platformOnly), null);
});

test("a reload after the setup finishes never draws the wizard again", () => {
  // The same facts on every request: setup done, one centre. Both doors redirect, so the
  // answer does not depend on anything the browser kept.
  const after = { ...withCentre };

  assert.equal(firstRunDestination("setup", after), "/app");
  assert.equal(firstRunDestination("start", after), "/app");
});

test("signing out and in again leaves the wizard closed", () => {
  // After a sign-out the stranger gets the door; after signing in the same account gets
  // its home. Neither request renders a wizard.
  assert.equal(firstRunDestination("setup", anonymous), "/");
  assert.equal(firstRunDestination("start", anonymous), "/");
  assert.equal(firstRunDestination("start", withCentre), "/app");
});

test("an account's home is its role, not the wizard", () => {
  assert.equal(roleHome(withCentre), "/app");
  assert.equal(roleHome(platformOnly), "/platform");
  assert.equal(roleHome(noCentre), "/start");
});
