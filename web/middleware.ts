import { NextResponse, type NextRequest } from 'next/server';
import { defaultLocale, isLocale, locales } from './lib/i18n';

/**
 * Locale routing. Arabic is the default: a bare path is redirected to /ar, and a
 * path whose first segment is not a known locale gets the default prefix rather
 * than a 404.
 */
export function middleware(request: NextRequest): NextResponse {
  const { pathname } = request.nextUrl;

  if (pathname === '/' || pathname === '') {
    return NextResponse.redirect(new URL(`/${defaultLocale}`, request.url));
  }

  const [, first] = pathname.split('/');

  if (first === undefined || first === '' || !isLocale(first)) {
    if (pathname.startsWith('/api')) {
      return NextResponse.next();
    }

    const url = new URL(`/${defaultLocale}${pathname}`, request.url);

    return NextResponse.redirect(url);
  }

  return NextResponse.next();
}

export const config = {
  matcher: ['/((?!_next|favicon.ico|.*\\..*).*)'],
};

export const supportedLocales = locales;
