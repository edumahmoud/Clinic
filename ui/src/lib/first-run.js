/**
 * Whether a first-run screen may still be drawn, and where the person goes instead.
 *
 * Two doors belong to the first run only: `/setup` makes the deployment's first account,
 * and `/start` makes the installation's first centre. Both used to stay open after their
 * work was finished, so a ready clinic could be walked back through the wizard by a stale
 * link, a reload or a bookmark - and someone who already has a centre could open the
 * centre step again and make a second one by accident.
 *
 * The deployment's own answer decides it, not the browser: the facts arrive from the API
 * (`setup/status`, the session, the memberships) and the same rule is written here once,
 * so both screens agree.
 */

/**
 * Where a signed-in account belongs when it is not in the wizard.
 *
 * @param {{membershipCount: number, platformAdmin: boolean}} state
 * @returns {string}
 */
export function roleHome(state) {
  if (state.membershipCount > 0) return "/app";

  // No centre and the platform grant: the platform console is this account's home.
  if (state.platformAdmin === true) return "/platform";

  // No centre and no platform grant: the centre step is where this account belongs.
  return "/start";
}

/**
 * The screen's answer: the path to replace the page with, or null to draw it.
 *
 * @param {"setup" | "start"} kind
 * @param {{needsSetup: boolean | null, signedIn: boolean, membershipCount: number, platformAdmin: boolean}} state
 * @returns {string | null}
 */
export function firstRunDestination(kind, state) {
  if (kind === "setup") {
    // Nobody has an account here: the door is the only way in, and it is open.
    if (state.needsSetup === true) return null;

    // The API did not answer. The page may draw, and the write that finishes the setup
    // is still refused by the server when the deployment is already set up.
    if (state.needsSetup === null) return null;

    // The deployment is set up: signed-in, its own home; a stranger, the sign-in door.
    return state.signedIn ? roleHome(state) : "/";
  }

  // The centre step needs a session: without one there is no account to attach a centre
  // to, and the form could only fail.
  if (!state.signedIn) return "/";

  // The account already works in a centre: the wizard is finished, and its last step -
  // the centre itself - must not be offered a second time.
  if (state.membershipCount > 0) return "/app";

  return null;
}
