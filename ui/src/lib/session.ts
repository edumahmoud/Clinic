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

/** The bearer the API accepts, whichever of the two doors minted it. */
export const tokenFromCookies = async (): Promise<string | null> => {
  const jar = await cookies();
  const session = jar.get(SESSION_COOKIE)?.value;

  if (session !== undefined && session !== '') return session;

  const onboarding = jar.get(ONBOARDING_COOKIE)?.value;

  return onboarding !== undefined && onboarding !== '' ? onboarding : null;
};
