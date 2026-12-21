import { cookies } from 'next/headers';

/** The credential a finished sign-in leaves behind. */
export const SESSION_COOKIE = 'clinic_session';

/**
 * The credential the first sign-in leaves behind.
 *
 * An account still owing its first password gets a token that opens that flow and
 * nothing else, so it is kept in its own cookie: the app's screens send the session
 * cookie alone, and only the onboarding screens reach for this one.
 */
export const ONBOARDING_COOKIE = 'clinic_onboarding';

/** The token a finished sign-in minted, when there is one. */
export const sessionTokenFromCookies = async (): Promise<string | null> => {
  const jar = await cookies();
  const value = jar.get(SESSION_COOKIE)?.value;

  return value !== undefined && value !== '' ? value : null;
};

/** The token the first sign-in minted, while the account still owes a step. */
export const onboardingTokenFromCookies = async (): Promise<string | null> => {
  const jar = await cookies();
  const value = jar.get(ONBOARDING_COOKIE)?.value;

  return value !== undefined && value !== '' ? value : null;
};

/** The bearer the API accepts, whichever of the two doors minted it. */
export const tokenFromCookies = async (): Promise<string | null> =>
  (await sessionTokenFromCookies()) ?? (await onboardingTokenFromCookies());
