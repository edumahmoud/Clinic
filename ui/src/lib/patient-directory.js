import { canCapability } from "./nav.js";

/**
 * Who reads the centre's patients, and how.
 *
 * The API is the one that answers: a member hired into the desk post gets one phone
 * number and nothing else - no list, no name search - and everyone else with
 * `operations` or `booking`, and the supervisor, reads the directory. The accountant
 * reads neither.
 *
 * The post decides it, not the capabilities. Reception holds `booking` and `operations`
 * because the desk books and checks people in, so a capability test would hand the desk
 * the whole directory and the API would then refuse the list it asked for. Both answers
 * live here, one derived from the other, so a screen cannot offer a door that does not
 * open and the two can never drift apart.
 */
export function patientLookupIsPhoneOnly(profile) {
  return profile.post === "reception";
}

export function hasPatientDirectory(profile) {
  if (patientLookupIsPhoneOnly(profile)) return false;

  // A doctor reads the directory too: they open the record of the person they are
  // about to see, and the API answers them the list. Their grant is `clinical`, so a
  // test built only from operations and booking handed the doctor the desk's phone
  // lookup - a door the API would have opened.
  if (profile.post === "doctor") return true;

  return (
    (profile.roles ?? []).includes("provider_supervisor") ||
    canCapability(profile, "operations") ||
    canCapability(profile, "booking")
  );
}
