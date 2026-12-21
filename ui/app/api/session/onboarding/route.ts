import { NextResponse } from 'next/server';
import { ONBOARDING_COOKIE, SESSION_COOKIE } from '@/lib/session';

/**
 * The moment the first sign-in ends.
 *
 * The password step answers with a working token. The browser cannot be trusted to keep
 * it, and the page should not hold it either, so the page posts it here: this route moves
 * it into the session cookie and throws the onboarding one away.
 */
export async function POST(request: Request): Promise<NextResponse> {
  const body = (await request.json().catch(() => null)) as { token?: unknown } | null;
  const token = typeof body?.token === 'string' ? body.token : '';

  if (token === '') {
    return NextResponse.json({ ok: false, reason: 'invalid' }, { status: 400 });
  }

  const response = NextResponse.json({ ok: true });

  response.cookies.set(SESSION_COOKIE, token, {
    httpOnly: true,
    sameSite: 'lax',
    path: '/',
    secure: process.env.NODE_ENV === 'production',
    maxAge: 60 * 60 * 8,
  });
  response.cookies.delete(ONBOARDING_COOKIE);

  return response;
}
