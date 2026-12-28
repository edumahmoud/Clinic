/**
 * Where an account goes once its number is proved.
 *
 * The step after the code depends on the centres the account belongs to *at that
 * moment*: the memberships read before the number was verified was refused, so a
 * member of a centre looked exactly like an account with none. The caller passes the
 * list it read after the code was accepted, and this says where that list belongs.
 *
 * A `null` list is a read that failed, not an account without a centre: the setup step
 * is where an account with no centre goes, and it must not be where a failed read
 * sends a member who has one.
 *
 * @param {Array<unknown>|null} centres the centres read after the number was verified
 * @returns {string} the route to open
 */
export function afterVerifyTarget(centres) {
  return Array.isArray(centres) && centres.length > 0 ? "/app" : "/start";
}
