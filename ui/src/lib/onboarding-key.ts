/**
 * Where the door leaves the number it was given, so the first-sign-in flow opens on the
 * step the server named instead of asking for the same number twice. Kept in the tab's
 * own storage: the number never rides in a URL.
 */
export const PHONE_KEY = 'clinicflow.onboarding.phone';
