import { NextResponse, type NextRequest } from 'next/server';
import { defaultLocale, isLocale, locales } from './lib/i18n';

/**
 * Locale routing and the patient session guard.
 *
 * Arabic is the default: a bare path is redirected to /ar, and a path whose first
 * segment is not a known locale gets the default prefix rather than a 404.
 *
 * Every patient screen needs a session. The token lives in an httpOnly cookie the
 * browser cannot read, so its presence is all this edge check can see; the API still
 * verifies the token itself on every call. A visitor without the cookie is sent to
 * the sign-in screen carrying the page they asked for, and the form returns them
 * there once they are in.
 */
const SESSION_COOKIE = 'cf_session';

/** Screens a visitor may open without signing in. */
const OPEN_SECTIONS = new Set(['sign-in']);

export function middleware(request: NextRequest): NextResponse {
  const { pathname, search } = request.nextUrl;

  if (pathname === '/' || pathname === '') {
    return NextResponse.redirect(new URL(`/${defaultLocale}`, request.url));
  }

  const [, first, section] = pathname.split('/');

  if (first === undefined || first === '' || !isLocale(first)) {
    if (pathname.startsWith('/api')) {
      return NextResponse.next();
    }

    return NextResponse.redirect(new URL(`/${defaultLocale}${pathname}${search}`, request.url));
  }

  if (section === undefined || OPEN_SECTIONS.has(section)) {
    return NextResponse.next();
  }

  if (request.cookies.get(SESSION_COOKIE) === undefined) {
    const signIn = new URL(`/${first}/sign-in`, request.url);
    signIn.searchParams.set('returnTo', `${pathname}${search}`);

    return NextResponse.redirect(signIn);
  }

  return NextResponse.next();
}

export const config = {
  matcher: ['/((?!_next|favicon.ico|.*\\..*).*)'],
};

export const supportedLocales = locales;
