/**
 * Whose visits a clinical screen shows.
 *
 * A doctor's clinical screen is their own visits. The note is the visit's own doctor's
 * to write, the server refuses anyone else, and a screen that opens on a colleague's
 * visit shows the one person who could have written the note a read-only page.
 *
 * A member with no doctor profile - the manager, the desk, the phone line - is not a
 * doctor and keeps the centre's whole day, which is what those roles work from.
 *
 * @param {Array<{doctorId?: string}>} visits the day's visits, as the screen reads them
 * @param {string|null|undefined} doctorProfileId the signed-in member's own profile
 * @returns {Array<{doctorId?: string}>} the visits this member's screen may show
 */
export function recordsScope(visits, doctorProfileId) {
  if (doctorProfileId === null || doctorProfileId === undefined || doctorProfileId === '') {
    return visits;
  }

  return visits.filter((row) => row.doctorId === doctorProfileId);
}

/**
 * Whether this member may write the note on this visit.
 *
 * @param {{doctorId?: string}|undefined} visit the visit that is open
 * @param {string|null|undefined} doctorProfileId the signed-in member's own profile
 * @returns {boolean} true only for the visit's own doctor
 */
export function writesThisVisit(visit, doctorProfileId) {
  if (visit === undefined || doctorProfileId === null || doctorProfileId === undefined || doctorProfileId === '') {
    return false;
  }

  return visit.doctorId === doctorProfileId;
}

/**
 * The visit a screen opens when it was sent to one.
 *
 * Starting a visit is the doctor saying "this one, now": the note, the files and the
 * prescription are written on that visit and not on whichever row happened to be first.
 * A visit that is not in the list this member may see is not opened at all - the screen
 * falls back to its own first row rather than opening somebody else's visit.
 *
 * @param {Array<{id: string}>} visits the visits this member's screen may show
 * @param {string|null|undefined} wantedId the visit the caller asked for
 * @returns {string|null} the id to open, or null to let the screen choose
 */
export function recordTarget(visits, wantedId) {
  if (!Array.isArray(visits) || wantedId === null || wantedId === undefined || wantedId === '') {
    return null;
  }

  const match = visits.find((row) => row !== null && row !== undefined && row.id === wantedId);

  return match === undefined ? null : match.id;
}
