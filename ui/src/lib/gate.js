/**
 * What the app should show while it is not sure who is signed in.
 *
 * The shell used to treat "the session has not answered yet" as "nobody is signed in", so
 * every fresh mount - a hard reload, a link that left the app and came back, a page opened
 * in a new tab - drew «يجب تسجيل الدخول أولًا» for the moment the session took to load, and
 * then the real screen. The two states are different and are answered differently: waiting
 * is a quiet placeholder, and only an answer of "no session" is the door.
 */

/**
 * @param {{mounted: boolean, signedIn: boolean, hasProfile: boolean}} state
 * @returns {"waiting" | "signed-out" | "ready"}
 */
export function sessionGate(state) {
  const { mounted, signedIn, hasProfile } = state;

  // The session has not answered yet: nothing may be concluded, and the door is not shown.
  if (!mounted) return "waiting";

  if (!signedIn) return "signed-out";

  // Signed in, and the role is still being worked out from the memberships.
  return hasProfile ? "ready" : "waiting";
}
